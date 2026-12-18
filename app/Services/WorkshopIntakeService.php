<?php

namespace App\Services;

use App\Exceptions\SaleException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\WorkshopIntake;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Lo que entra al taller se anota una vez y no se borra; al salir se revisa pieza por pieza. */
class WorkshopIntakeService
{
    private const PHOTO_SIDE = 1600;

    /** @param array<string,mixed> $data ya validados @param array<int,UploadedFile> $photos */
    public function create(array $data, array $photos, User $user): WorkshopIntake
    {
        $intake = DB::transaction(function () use ($data, $user) {
            $order = empty($data['order_id']) ? null : Order::where('branch_id', $user->branch_id)->lockForUpdate()->findOrFail($data['order_id']);
            if ($order && ! $order->isActive() && $order->status !== 'quote') {
                throw new SaleException('Ese pedido ya está cerrado.');
            }
            $customerId = $order?->customer_id ?? ($data['customer_id'] ?? null)
                ?: Customer::create(['doc_type' => '0', 'name' => trim($data['new_customer_name']), 'phone' => $data['new_customer_phone'] ?? null, 'is_active' => true])->id;

            $intake = WorkshopIntake::create([
                'branch_id' => $user->branch_id, 'customer_id' => $customerId, 'order_id' => $order?->id, 'user_id' => $user->id, 'kind' => $data['kind'],
                'bike' => filled($data['bike'] ?? null) ? trim($data['bike']) : null, 'plate' => filled($data['plate'] ?? null) ? mb_strtoupper(trim($data['plate'])) : null,
                'notes' => $data['notes'] ?? null,
            ]);
            foreach ($data['items'] as $row) {
                $this->storeItem($intake, $row, $user);
            }
            $this->syncOrder($intake, $order);

            return $intake;
        });
        $this->addPhotos($intake, $photos);

        return $intake;
    }

    /** Algo que se vio después de registrar el ingreso. */
    public function addItem(WorkshopIntake $intake, array $row, User $user): void
    {
        DB::transaction(function () use ($intake, $row, $user) {
            $intake = $this->lockInside($intake);
            if ($intake->items->contains(fn ($i) => $i->brought() && mb_strtolower($i->name) === mb_strtolower(trim($row['name'])))) {
                throw new SaleException('Eso ya está anotado en este ingreso.');
            }
            $this->storeItem($intake, ['state' => 'yes'] + $row, $user);
        });
    }

    public function linkOrder(WorkshopIntake $intake, int $orderId): void
    {
        DB::transaction(function () use ($intake, $orderId) {
            $order = Order::where('branch_id', $intake->branch_id)->where('customer_id', $intake->customer_id)
                ->whereIn('status', [...Order::ACTIVE, 'quote'])->lockForUpdate()->findOrFail($orderId);
            $intake = $this->lockInside($intake);
            $intake->update(['order_id' => $order->id]);
            $this->syncOrder($intake, $order);
        });
    }

    /**
     * Revisión de salida. Se puede guardar por partes; para cerrar, todo debe estar revisado.
     *
     * @param array<int|string,array{state?:?string,found?:mixed,note?:?string}> $answers id del accesorio => respuesta
     */
    public function review(WorkshopIntake $intake, array $answers, bool $close, ?string $notes, User $user): WorkshopIntake
    {
        return DB::transaction(function () use ($intake, $answers, $close, $notes, $user) {
            $intake = $this->lockInside($intake);
            foreach ($intake->brought() as $item) {
                $answer = $answers[$item->id] ?? [];
                $state = $answer['state'] ?? null;
                if (! in_array($state, ['ok', 'missing'], true)) {
                    continue;
                }
                $found = $state === 'ok' ? $item->quantity : (int) ($answer['found'] ?? 0);
                $note = filled($answer['note'] ?? null) ? trim($answer['note']) : null;
                if ($state === 'missing' && $found >= $item->quantity) {
                    throw new SaleException("«{$item->name}»: ingresaron {$item->quantity}. Si están todas, marca «Está».");
                }
                if ($state === 'missing' && $note === null) {
                    throw new SaleException("«{$item->name}»: escribe qué pasó con lo que falta.");
                }
                $note = $state === 'ok' ? null : $note;
                // Se conserva quién revisó primero si la respuesta no cambió
                if ($item->out_quantity !== $found || $item->out_notes !== $note) {
                    $item->update(['out_quantity' => $found, 'out_notes' => $note, 'out_user_id' => $user->id, 'out_at' => now()]);
                }
            }

            if ($close) {
                if ($left = $intake->pendingCount()) {
                    throw new SaleException($left === 1 ? 'Falta revisar 1 accesorio antes de cerrar la salida.' : "Faltan revisar {$left} accesorios antes de cerrar la salida.");
                }
                if ($intake->missingItems()->isNotEmpty() && $user->role->value === 'cashier') {
                    throw new SaleException('Hay accesorios que faltan: solo un encargado o administrador puede cerrar la salida así.');
                }
                $intake->update(['status' => 'out', 'out_at' => now(), 'out_user_id' => $user->id, 'out_notes' => $notes]);
            }

            return $intake;
        });
    }

    /** No se borra: queda anulado, con el motivo y quién lo hizo. */
    public function void(WorkshopIntake $intake, string $reason, User $user): void
    {
        DB::transaction(fn () => $this->lockInside($intake)->update(['status' => 'voided', 'out_at' => now(), 'out_user_id' => $user->id, 'out_notes' => $reason]));
    }

    /** @param array<int,UploadedFile> $photos */
    public function addPhotos(WorkshopIntake $intake, array $photos): void
    {
        $paths = [];
        foreach ($photos as $photo) {
            $jpg = $this->shrink($photo);
            $path = "intakes/{$intake->id}/".Str::lower(Str::random(16)).'.'.($jpg === null ? ($photo->guessExtension() ?: 'jpg') : 'jpg');
            if (Storage::disk('local')->put($path, $jpg ?? (string) $photo->get())) {
                $paths[] = $path;
            }
        }
        if ($paths) {
            DB::transaction(function () use ($intake, $paths) {
                $row = WorkshopIntake::whereKey($intake->id)->lockForUpdate()->firstOrFail();
                $row->update(['photos' => array_slice([...($row->photos ?? []), ...$paths], 0, WorkshopIntake::MAX_PHOTOS)]);
            });
        }
    }

    /** Nombres para los botones: lo que más se anotó antes y después las sugerencias. @return array<int,string> */
    public function suggestions(int $branchId): array
    {
        $fixed = array_map('mb_strtolower', array_column(self::checklist(), 'name'));
        $used = DB::table('workshop_intake_items as i')->join('workshop_intakes as w', 'w.id', '=', 'i.workshop_intake_id')->where('w.branch_id', $branchId)
            ->selectRaw('i.name, COUNT(*) as n')->groupBy('i.name')->orderByDesc('n')->limit(60)->pluck('name');

        return $used->concat(config('casamarket.part_types'))->unique(fn ($n) => mb_strtolower($n))
            ->reject(fn ($n) => in_array(mb_strtolower($n), $fixed, true))->take(14)->values()->all();
    }

    /** Lo que se pregunta siempre al recibir una moto. @return array<int,array{name:string,quantity:int}> */
    public static function checklist(): array
    {
        return array_values(array_map(function (string $line) {
            [$name, $quantity] = array_pad(explode('|', $line, 2), 2, 1);

            return ['name' => trim($name), 'quantity' => max(1, (int) $quantity)];
        }, config('casamarket.bike_checklist')));
    }

    private function storeItem(WorkshopIntake $intake, array $row, User $user): void
    {
        $brought = ($row['state'] ?? 'yes') === 'yes';
        $intake->items()->create([
            'user_id' => $user->id, 'name' => trim($row['name']), 'quantity' => $brought ? (int) ($row['quantity'] ?? 1) : 0,
            'condition' => $brought ? ($row['condition'] ?? 'ok') : null, 'notes' => filled($row['notes'] ?? null) ? trim($row['notes']) : null,
        ]);
    }

    /** El pedido queda con la moto y el día en que llegó. */
    private function syncOrder(WorkshopIntake $intake, ?Order $order): void
    {
        if ($order && $intake->kind === 'bike') {
            $order->update([
                'bike' => $order->bike ?: $intake->bike, 'bike_plate' => $order->bike_plate ?: $intake->plate,
                'bike_arrived_on' => $order->bike_arrived_on ?? $intake->created_at->toDateString(),
            ]);
        }
    }

    private function lockInside(WorkshopIntake $intake): WorkshopIntake
    {
        $row = WorkshopIntake::whereKey($intake->getKey())->lockForUpdate()->firstOrFail()->load('items');
        if (! $row->isInside()) {
            throw new SaleException('Este ingreso ya está cerrado.');
        }

        return $row;
    }

    /** Reduce la foto y la endereza. Null si PHP no puede leerla: se guarda el original. */
    private function shrink(UploadedFile $file): ?string
    {
        $image = extension_loaded('gd') ? OrderArt::read((string) $file->get()) : null;
        if (! $image) {
            return null;
        }
        if (function_exists('exif_read_data') && in_array($file->guessExtension(), ['jpg', 'jpeg'], true)) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file->getRealPath())['Orientation'] ?? 1] ?? 0;
            $image = $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
        }
        $scale = min(1, self::PHOTO_SIDE / max(imagesx($image), imagesy($image)));
        if ($scale < 1) {
            $image = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale)) ?: $image;
        }
        ob_start();
        imagejpeg($image, null, 78);

        return ob_get_clean() ?: null;
    }
}
