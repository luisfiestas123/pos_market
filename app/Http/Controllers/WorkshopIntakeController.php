<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\WorkshopIntake;
use App\Models\WorkshopIntakeItem;
use App\Services\OrderMessages;
use App\Services\OrderService;
use App\Services\WorkshopIntakeService;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkshopIntakeController extends Controller
{
    private const PHOTO = ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=8000,max_height=8000'];

    public function __construct(private WorkshopIntakeService $intakes) {}

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'out' ? 'out' : 'inside';
        $term = trim($request->string('q')->toString());
        $like = '%'.addcslashes($term, '%_\\').'%';
        $base = fn () => WorkshopIntake::where('branch_id', $request->user()->branch_id);

        return view('intakes.index', [
            'tab' => $tab, 'inside' => $base()->where('status', 'inside')->count(),
            'intakes' => $base()->with('customer', 'items', 'order')
                ->when($tab === 'inside', fn ($q) => $q->where('status', 'inside')->oldest('id'), fn ($q) => $q->where('status', '!=', 'inside')->latest('out_at')->latest('id'))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('bike', 'like', $like)->orWhere('plate', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->withTrashed()->where('name', 'like', $like))->orWhere('id', (int) preg_replace('/\D/', '', $term))))
                ->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $order = $request->filled('order') || $request->old('order_id')
            ? Order::with('customer')->where('branch_id', $request->user()->branch_id)->whereIn('status', [...Order::ACTIVE, 'quote'])->findOrFail((int) ($request->old('order_id') ?: $request->query('order')))
            : null;
        $old = $request->session()->hasOldInput();
        $customer = $order?->customer ?? Customer::find((int) $request->old('customer_id'));
        $rows = $old ? collect((array) $request->old('items'))->filter(fn ($r) => is_array($r))->values()->map(fn ($r) => [
            'name' => (string) ($r['name'] ?? ''), 'state' => (string) ($r['state'] ?? ''), 'qty' => (string) ($r['quantity'] ?? 1), 'condition' => (string) ($r['condition'] ?? 'ok'), 'notes' => (string) ($r['notes'] ?? ''),
        ])->all() : null;

        return view('intakes.create', [
            'order' => $order, 'token' => (string) Str::uuid(), 'customer' => $customer?->only(['id', 'name', 'phone']), 'rows' => $rows,
            'kind' => $request->old('kind', $order && ! $order->bike ? 'parts' : 'bike'),
            'checklist' => WorkshopIntakeService::checklist(), 'suggestions' => $this->intakes->suggestions($request->user()->branch_id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(array_keys(WorkshopIntake::KINDS))],
            'order_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', Rule::requiredIf(! $request->filled('order_id') && ! $request->filled('new_customer_name')), Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'new_customer_name' => ['nullable', 'string', 'max:255'], 'new_customer_phone' => ['nullable', 'string', 'max:20'],
            'bike' => ['nullable', 'required_if:kind,bike', 'string', 'max:100'], 'plate' => ['nullable', 'string', 'max:15'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:80'],
            'items.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'items.*.state' => ['required', Rule::in(['yes', 'no'])],
            'photos' => ['nullable', 'array', 'max:'.WorkshopIntake::MAX_PHOTOS], 'photos.*' => self::PHOTO,
        ] + $this->itemRules('items.*.'), [
            'customer_id.required' => 'Elige el cliente o escribe el nombre de uno nuevo.', 'bike.required_if' => 'Escribe qué moto es.',
            'items.required' => 'Anota al menos una pieza o accesorio.', 'items.*.name.required' => 'Escribe el nombre de cada pieza.',
            'items.*.name.distinct' => 'Hay un accesorio repetido: suma la cantidad en una sola fila.', 'items.*.state.*' => 'Marca «Sí» o «No trae» en cada accesorio.',
        ] + $this->messages('items.*.'));

        $key = "intake-form:{$request->user()->id}:{$data['token']}";
        if (! Cache::add($key, true, now()->addHours(12))) {
            return redirect()->route('intakes.index')->with('status', 'Ese ingreso ya estaba registrado.');
        }
        try {
            $intake = $this->intakes->create($data, $request->file('photos') ?? [], $request->user());
        } catch (\Throwable $e) {
            Cache::forget($key);
            if ($e instanceof DomainException) {
                return back()->withInput()->withErrors($e->getMessage());
            }
            throw $e;
        }

        return redirect()->route('intakes.show', $intake)->with('status', "Ingreso {$intake->number} registrado. Imprime la hoja para el taller.");
    }

    public function show(Request $request, WorkshopIntake $intake, OrderMessages $messages): View
    {
        $this->authorizeIntake($request, $intake);
        $intake->load('items.outUser', 'customer', 'order', 'user', 'outUser');

        return view('intakes.show', [
            'intake' => $intake, 'canManage' => $request->user()->role->value !== 'cashier',
            'whatsapp' => $messages->link($intake->customer->phone, $intake->message()),
            'orders' => $intake->isInside() && ! $intake->order_id
                ? Order::with('items')->where('branch_id', $intake->branch_id)->where('customer_id', $intake->customer_id)->whereIn('status', [...Order::ACTIVE, 'quote'])->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function review(Request $request, WorkshopIntake $intake): RedirectResponse
    {
        $this->authorizeIntake($request, $intake);
        $data = $request->validate([
            'items' => ['nullable', 'array'], 'items.*' => ['array'],
            'items.*.state' => ['nullable', Rule::in(['ok', 'missing'])], 'items.*.found' => ['nullable', 'integer', 'min:0', 'max:999'], 'items.*.note' => ['nullable', 'string', 'max:150'],
            'action' => ['required', Rule::in(['save', 'close'])], 'out_notes' => ['nullable', 'string', 'max:300'],
        ], ['items.*.found.*' => 'Escribe cuántas hay, con un número entero.']);

        return $this->run(function () use ($request, $intake, $data) {
            $intake = $this->intakes->review($intake, $data['items'] ?? [], $data['action'] === 'close', $data['out_notes'] ?? null, $request->user());

            return $intake->isInside()
                ? ($intake->pendingCount() > 0 ? "Revisión guardada. Faltan {$intake->pendingCount()}." : 'Todo revisado. Ya puedes cerrar la salida.')
                : 'Salida cerrada: '.mb_strtolower($intake->status_label).'.';
        });
    }

    public function addItem(Request $request, WorkshopIntake $intake): RedirectResponse
    {
        $this->authorizeIntake($request, $intake);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->itemRules(), ['name.required' => 'Escribe qué es.'] + $this->messages());

        return $this->run(function () use ($request, $intake, $data) {
            $this->intakes->addItem($intake, $data, $request->user());

            return "Agregado: {$data['name']}.";
        });
    }

    public function addPhotos(Request $request, WorkshopIntake $intake): RedirectResponse
    {
        $this->authorizeIntake($request, $intake);
        abort_if($intake->status === 'voided', 404);
        $free = WorkshopIntake::MAX_PHOTOS - count($intake->photos ?? []);
        $request->validate(['photos' => ['required', 'array', 'max:'.max(0, $free)], 'photos.*' => self::PHOTO], [
            'photos.required' => 'Elige al menos una foto.', 'photos.max' => 'Cada ingreso guarda hasta '.WorkshopIntake::MAX_PHOTOS.' fotos.',
        ] + $this->messages());
        $this->intakes->addPhotos($intake, $request->file('photos'));

        return back()->with('status', 'Fotos guardadas.');
    }

    /** Las fotos son privadas: solo las ve quien entra al sistema. */
    public function photo(Request $request, WorkshopIntake $intake, int $n): StreamedResponse
    {
        $this->authorizeIntake($request, $intake);
        $path = $intake->photos[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function link(Request $request, WorkshopIntake $intake): RedirectResponse
    {
        $this->authorizeIntake($request, $intake);
        $data = $request->validate(['order_id' => ['required', 'integer']]);

        return $this->run(function () use ($intake, $data) {
            $this->intakes->linkOrder($intake, (int) $data['order_id']);

            return 'Ingreso unido al pedido.';
        });
    }

    public function void(Request $request, WorkshopIntake $intake): RedirectResponse
    {
        $this->authorizeIntake($request, $intake);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.*' => 'Escribe por qué lo anulas.']);

        return $this->run(function () use ($request, $intake, $data) {
            $this->intakes->void($intake, $data['reason'], $request->user());

            return 'Ingreso anulado.';
        });
    }

    /** Hoja para los trabajadores: lo que ingresó, casillas para marcar y firmas. Sin precios ni teléfonos. */
    public function pdf(Request $request, WorkshopIntake $intake): Response
    {
        $this->authorizeIntake($request, $intake);
        $intake->load('items', 'customer', 'user', 'order.items.product', 'branch.company');
        $company = $intake->branch->company;
        $photos = $request->boolean('photos', true) ? collect($intake->photos)->map(fn ($p) => Storage::disk('local')->exists($p) ? 'data:'.Storage::disk('local')->mimeType($p).';base64,'.base64_encode((string) Storage::disk('local')->get($p)) : null)->filter()->values()->all() : [];
        $works = $intake->order?->items->map(fn ($i) => [
            'name' => $i->product?->isService() ? null : ($i->quantity + 0).' × '.$i->description, 'notes' => OrderService::withoutAmounts($i->notes),
            'works' => array_map(fn ($x) => $x['name'].(filled($x['detail'] ?? null) ? ': '.OrderService::withoutAmounts($x['detail']) : ''), $i->extras ?? []),
        ])->all() ?? [];

        return Pdf::loadView('intakes.pdf', [
            'intake' => $intake, 'company' => $company->trade_name ?: $company->legal_name, 'works' => $works, 'photos' => $photos, 'notes' => OrderService::withoutAmounts($intake->notes),
        ])->setPaper('a4')->stream("ingreso-{$intake->number}.pdf");
    }

    private function itemRules(string $at = ''): array
    {
        return [
            $at.'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            $at.'condition' => ['nullable', Rule::in(array_keys(WorkshopIntakeItem::CONDITIONS))],
            $at.'notes' => ['nullable', 'string', 'max:150'],
        ];
    }

    private function messages(string $at = ''): array
    {
        return [
            $at.'quantity.*' => 'La cantidad debe ser un número entero, desde 1.',
            'photos.*.*' => 'Cada foto debe ser JPG, PNG o WebP, de hasta 10 MB.',
        ];
    }

    private function authorizeIntake(Request $request, WorkshopIntake $intake): void
    {
        abort_unless($intake->branch_id === $request->user()->branch_id, 404);
    }

    /** @param callable():string $action devuelve el aviso para la pantalla */
    private function run(callable $action): RedirectResponse
    {
        try {
            return back()->with('status', $action());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }
    }
}
