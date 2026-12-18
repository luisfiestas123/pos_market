<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\SaleException;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cotizaciones, pedidos, abonos y entregas.
 * Orden de los bloqueos en todas las operaciones: caja → pedido → serie → stock (evita bloqueos cruzados).
 */
class OrderService
{
    public function __construct(private CashService $cash, private SaleService $sales) {}

    /** @param array<string,mixed> $data datos validados por OrderRequest */
    public function create(array $data, User $user): Order
    {
        return DB::transaction(function () use ($data, $user) {
            $confirm = $data['mode'] === 'confirm';
            // El adelanto se acuerda primero; solo entra a la caja si el cliente ya lo pagó
            $agreed = round((float) ($data['advance'] ?? 0), 2);
            $advance = $confirm && empty($data['advance_pending']) ? $agreed : 0.0;
            $session = $advance > 0 ? $this->requireSession($user) : null;

            $customer = $this->resolveCustomer($data);
            $items = $this->priceItems($data['items'], $customer, $user);
            $total = $this->total($items);
            if ($agreed > $total) {
                throw new SaleException('El adelanto no puede ser mayor que el total.');
            }

            $order = Order::create([
                'branch_id' => $user->branch_id, 'user_id' => $user->id, 'customer_id' => $customer->id,
                'status' => $confirm ? 'confirmed' : 'quote', 'confirmed_at' => $confirm ? now() : null,
                'total' => $total, 'owed_total' => $confirm ? $total : 0,
                'promised_date' => $data['promised_date'] ?? null, 'payment_due_date' => $data['payment_due_date'] ?? null,
                'notes' => $data['notes'] ?? null, 'is_urgent' => (bool) ($data['is_urgent'] ?? false),
            ] + $this->agreedData($agreed, $total, $data) + $this->bikeData($data));
            $order->items()->createMany($items);

            if ($session) {
                $this->storePayment($order, $session, $data['advance_method'] ?? 'cash', $advance, $data['advance_reference'] ?? null, $user, $data['advance_account_id'] ?? null);
            }

            return $order;
        });
    }

    /** Qué hay que fabricar: lo pendiente de los pedidos confirmados menos lo que ya hay en stock. */
    public function toMake(int $branchId): Collection
    {
        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('product_stocks as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $branchId))
            ->where('o.branch_id', $branchId)->whereIn('o.status', Order::ACTIVE)->where('p.track_stock', true)
            ->groupBy('p.id', 'p.name', 'p.code', 's.quantity')
            ->havingRaw('SUM(oi.quantity - oi.delivered_quantity) > 0')
            ->selectRaw('p.id, p.name, p.code, COALESCE(s.quantity, 0) as stock, SUM(oi.quantity - oi.delivered_quantity) as pending, MIN(o.promised_date) as first_date, COUNT(DISTINCT o.id) as orders_count')
            ->get()
            ->map(function ($r) {
                $r->missing = max(0, round((float) $r->pending - max(0, (float) $r->stock), 3));

                return $r;
            })
            ->sortBy([fn ($a, $b) => ($b->missing > 0) <=> ($a->missing > 0), fn ($a, $b) => ($a->first_date ?? '9999') <=> ($b->first_date ?? '9999')])->values();
    }

    /**
     * Hoja del taller: lo que falta hacer, sin ningún dato de dinero ni teléfono.
     * Lo urgente, lo atrasado y lo que no tiene fecha sale siempre, para que nada se pierda.
     *
     * @return Collection<int,array<string,mixed>>
     */
    public function workshop(int $branchId, ?Carbon $until = null): Collection
    {
        $orders = Order::where('branch_id', $branchId)->whereIn('status', Order::ACTIVE)
            ->with(['customer', 'items.product.fitments', 'items.product.stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->orderByRaw('promised_date IS NULL, promised_date')->orderBy('id')->get()
            ->sortByDesc(fn (Order $o) => $o->is_urgent || $o->isLate() ? 1 : 0)->values();

        // El stock se reparte en orden de entrega. Lo de los pedidos ya listos está apartado
        $free = [];
        foreach ($orders->flatMap->items as $i) {
            $free[$i->product_id] ??= max(0.0, (float) ($i->product?->stocks->first()->quantity ?? 0));
        }
        foreach ($orders->where('status', 'ready')->flatMap->items as $i) {
            $free[$i->product_id] = max(0.0, $free[$i->product_id] - $i->pending());
        }

        return $orders->where('status', '!=', 'ready')
            ->filter(fn (Order $o) => $until === null || $o->is_urgent || $o->promised_date === null || $o->promised_date->lte($until))
            ->map(function (Order $o) use (&$free) {
                $items = $o->items->filter(fn ($i) => $i->pending() > 0)->map(function ($i) use (&$free) {
                    $pending = $i->pending();
                    $ready = $i->product?->track_stock ? min($pending, $free[$i->product_id]) : 0.0;
                    $free[$i->product_id] -= $ready;

                    return [
                        'name' => $i->description, 'pending' => $pending, 'ready' => $ready, 'make' => round($pending - $ready, 3),
                        'color' => $i->product?->color, 'motorcycles' => $i->product?->fitmentLabel() ?: null, 'notes' => self::withoutAmounts($i->notes),
                        'service' => (bool) $i->product?->isService(),
                        'works' => array_map(fn ($x) => ['name' => $x['name'], 'detail' => self::withoutAmounts($x['detail'] ?? null)], $i->extras ?? []), // sin precio
                    ];
                })->values()->all();

                return [
                    'id' => $o->id, 'number' => $o->number, 'customer' => $o->customer->name, 'status' => $o->status_label, 'date' => $o->promised_date,
                    'urgent' => $o->is_urgent, 'late' => $o->isLate(), 'notes' => self::withoutAmounts($o->notes), 'items' => $items,
                    'bike' => $o->bike, 'bike_plate' => $o->bike_plate, 'bike_notes' => self::withoutAmounts($o->bike_notes), 'bike_arrived_on' => $o->bike_arrived_on, 'ship_to' => $o->ship_to,
                ];
            })->filter(fn ($o) => $o['items'] !== [])->values();
    }

    /** Quita montos escritos en las notas («S/ 150», «150 soles»): el taller no debe ver precios. */
    public static function withoutAmounts(?string $text): ?string
    {
        if (blank($text)) {
            return null;
        }
        $number = '\d+(?:[.,]\d+)*';

        return trim(preg_replace("~(?:\bS\s?/\.?|\\$)\s*{$number}|\b{$number}\s*(?:nuevos\s+)?soles\b~iu", '[monto]', $text) ?? '') ?: null;
    }

    /** Paga todo y se lo lleva: crea el pedido, cobra y entrega en un solo paso. Si falta stock, no se guarda nada. */
    public function createAndDeliver(array $data, User $user): Order
    {
        return DB::transaction(function () use ($data, $user) {
            $this->requireSession($user);
            $order = $this->create(['mode' => 'confirm', 'advance' => 0] + $data, $user)->load('items');
            $this->deliver(
                $order, $order->items->pluck('quantity', 'id')->all(),
                ['method' => $data['advance_method'] ?? 'cash', 'amount' => (float) $order->total, 'reference' => $data['advance_reference'] ?? null, 'account' => $data['advance_account_id'] ?? null],
                null, $user,
            );

            return $order->refresh();
        });
    }

    /** Cambia productos, precios o fechas mientras no se haya entregado nada. */
    public function update(Order $order, array $data, User $user): Order
    {
        return DB::transaction(function () use ($order, $data, $user) {
            $order = $this->lock($order);
            if ($order->status !== 'quote' && ! $order->isActive()) {
                throw new SaleException('Este pedido ya está cerrado: no se puede cambiar.');
            }
            if ($order->items->contains(fn ($i) => (float) $i->delivered_quantity > 0)) {
                throw new SaleException('Ya se entregó una parte: no se pueden cambiar los productos.');
            }

            $customer = $this->resolveCustomer($data);
            $items = $this->priceItems($data['items'], $customer, $user);
            $total = $this->total($items);
            if ($order->status !== 'quote' && $total < (float) $order->paid_amount) {
                throw new SaleException(sprintf('El cliente ya pagó S/ %.2f: el nuevo total no puede ser menor.', $order->paid_amount));
            }

            $order->items()->delete();
            $order->items()->createMany($items);
            $order->update([
                'customer_id' => $customer->id, 'total' => $total, 'owed_total' => $order->status === 'quote' ? 0 : $total,
                'promised_date' => $data['promised_date'] ?? null, 'payment_due_date' => $data['payment_due_date'] ?? null,
                'notes' => $data['notes'] ?? null, 'is_urgent' => (bool) ($data['is_urgent'] ?? false),
            ] + $this->bikeData($data, $order)
                // Mientras no haya pagado nada, el adelanto acordado se puede cambiar
                + (array_key_exists('advance', $data) && (float) $order->paid_amount <= 0 ? $this->agreedData(min($total, round((float) $data['advance'], 2)), $total, $data) : []));

            return $order;
        });
    }

    /** Confirma la cotización y, si el cliente ya pagó, registra ese pago en el mismo paso. */
    public function confirm(Order $order, ?array $payment = null, ?User $user = null): void
    {
        DB::transaction(function () use ($order, $payment, $user) {
            $session = $payment ? $this->requireSession($user) : null;
            $order = $this->lock($order);
            if ($order->status !== 'quote') {
                throw new SaleException('Este pedido ya estaba confirmado.');
            }
            $order->update(['status' => 'confirmed', 'confirmed_at' => now(), 'owed_total' => $order->total]);
            if ($session) {
                $this->storePayment($order, $session, $payment['method'], (float) $payment['amount'], $payment['reference'] ?? null, $user, $payment['account'] ?? null);
            }
        });
    }

    /** Avance del trabajo: confirmado, en taller o listo. */
    public function moveTo(Order $order, string $status): void
    {
        DB::transaction(function () use ($order, $status) {
            $order = $this->lock($order);
            if (! $order->isActive() || ! in_array($status, Order::ACTIVE, true)) {
                throw new SaleException('El pedido no puede pasar a ese estado.');
            }
            $order->update(['status' => $status]);
        });
    }

    public function pay(Order $order, string $method, float $amount, ?string $reference, User $user, ?int $account = null): void
    {
        DB::transaction(function () use ($order, $method, $amount, $reference, $user, $account) {
            $session = $this->requireSession($user);
            $this->storePayment($this->lock($order), $session, $method, $amount, $reference, $user, $account);
        });
    }

    /** Anula un abono mal registrado. Si fue en efectivo en una caja ya cerrada, se anota como egreso en la actual. */
    public function voidPayment(OrderPayment $payment, string $reason, User $user): void
    {
        DB::transaction(function () use ($payment, $reason, $user) {
            $order = Order::findOrFail($payment->order_id);
            $done = $payment->method->value !== 'cash' || $this->cash->refundCash(
                (float) $payment->amount, $payment->cash_session_id, $order->branch_id, $user->id, $payment->user_id,
                "Anulación de un abono del pedido {$order->number} (de una caja ya cerrada)",
            );
            if (! $done) {
                throw new SaleException('Ese abono entró en efectivo en una caja que ya se cerró. Abre tu caja para registrar la devolución.');
            }

            $order = $this->lock($order);
            $row = OrderPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($row->voided_at) {
                throw new SaleException('Ese abono ya estaba anulado.');
            }
            $row->update(['voided_at' => now(), 'void_reason' => $reason]);
            $this->refreshPaid($order);
        });
    }

    /**
     * Entrega todo o una parte. Opcionalmente cobra en el mismo paso.
     *
     * @param  array<int|string,float|int|string|null>  $quantities  id de la línea => cantidad que se entrega
     * @param  array{method:string,amount:float,reference:?string}|null  $payment
     */
    public function deliver(Order $order, array $quantities, ?array $payment, ?string $dueDate, User $user): Sale
    {
        return DB::transaction(function () use ($order, $quantities, $payment, $dueDate, $user) {
            $session = $payment ? $this->requireSession($user) : $this->cash->lockCurrentFor($user);
            $order = $this->lock($order);
            if (! $order->isActive()) {
                throw new SaleException('Solo se puede entregar un pedido confirmado.');
            }

            $lines = [];
            foreach ($order->items as $item) {
                $qty = round((float) ($quantities[$item->id] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > $item->pending()) {
                    throw new SaleException("De «{$item->description}» solo faltan entregar ".($item->pending() + 0).'.');
                }
                $lines[] = ['item' => $item, 'quantity' => $qty];
            }
            if (! $lines) {
                throw new SaleException('Indica qué cantidad se entrega.');
            }

            if ($payment) {
                $this->storePayment($order, $session, $payment['method'], (float) $payment['amount'], $payment['reference'] ?? null, $user, $payment['account'] ?? null);
            }

            $sale = $this->sales->createFromOrder($order, $lines, $user, $session);
            foreach ($lines as $l) {
                $l['item']->update(['delivered_quantity' => round((float) $l['item']->delivered_quantity + $l['quantity'], 3)]);
            }

            // Se lleva más de lo que pagó: es un crédito
            if ($order->balance() > 0 && $order->deliveredValue() > (float) $order->paid_amount) {
                if ($user->role === UserRole::Cashier) {
                    throw new SaleException('El cliente aún debe parte de lo que se lleva. Solo un encargado o administrador puede entregar al crédito.');
                }
                $dueDate = $dueDate ?: $order->payment_due_date?->toDateString();
                if (! $dueDate) {
                    throw new SaleException(sprintf('Queda un saldo de S/ %.2f: indica la fecha límite de pago.', $order->balance()));
                }
            }

            $complete = $order->items->every(fn ($i) => $i->pending() <= 0);
            $order->update([
                'payment_due_date' => $dueDate ?: $order->payment_due_date,
                'status' => $complete ? 'delivered' : $order->status,
                'delivered_at' => $complete ? now() : null,
            ]);

            return $sale;
        });
    }

    /** El adelanto no se devuelve. $chargeBalance decide si el saldo se sigue cobrando. */
    public function cancel(Order $order, bool $chargeBalance, string $reason): void
    {
        DB::transaction(function () use ($order, $chargeBalance, $reason) {
            $order = $this->lock($order);
            if ($order->status !== 'quote' && ! $order->isActive()) {
                throw new SaleException('Este pedido ya está cerrado.');
            }
            $owed = match (true) {
                $order->status === 'quote' => 0,
                $chargeBalance => $order->total,
                default => max((float) $order->paid_amount, $order->deliveredValue()), // lo ya entregado siempre se cobra
            };
            $order->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason, 'owed_total' => $owed]);
        });
    }

    private function lock(Order $order): Order
    {
        return Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail()->load('items');
    }

    private function requireSession(User $user): CashSession
    {
        return $this->cash->lockCurrentFor($user, true) ?? throw new SaleException('Abre tu caja para registrar el pago.');
    }

    private function storePayment(Order $order, CashSession $session, string $method, float $amount, ?string $reference, User $user, ?int $account = null): void
    {
        $amount = round($amount, 2);
        if ($order->status === 'quote') {
            throw new SaleException('Confirma el pedido antes de registrar un pago.');
        }
        if ($amount <= 0) {
            throw new SaleException('El pago debe ser mayor que cero.');
        }
        if ($amount > $order->balance()) {
            throw new SaleException(sprintf('El pago no puede ser mayor que el saldo (S/ %.2f).', $order->balance()));
        }

        $order->payments()->create([
            'cash_session_id' => $session->id, 'user_id' => $user->id, 'method' => $method, 'payment_account_id' => $account, 'amount' => $amount, 'reference' => $reference,
        ]);
        $this->refreshPaid($order);
    }

    private function refreshPaid(Order $order): void
    {
        $order->update(['paid_amount' => round((float) OrderPayment::valid()->where('order_id', $order->id)->sum('amount'), 2)]);
    }

    /** El porcentaje se guarda solo si de verdad corresponde al monto, para no decirle otra cosa al cliente. */
    private function agreedData(float $agreed, float $total, array $data): array
    {
        $percent = round((float) ($data['advance_percent'] ?? 0), 2);

        return [
            'advance_agreed' => $agreed > 0 ? $agreed : null,
            'advance_percent' => $agreed > 0 && $percent > 0 && abs($total * $percent / 100 - $agreed) < 0.02 ? $percent : null,
        ];
    }

    private function bikeData(array $data, ?Order $order = null): array
    {
        $bike = filled($data['bike'] ?? null) ? trim($data['bike']) : null;

        return [
            'bike' => $bike, 'bike_plate' => $bike && filled($data['bike_plate'] ?? null) ? mb_strtoupper(trim($data['bike_plate'])) : null,
            'bike_notes' => $bike ? ($data['bike_notes'] ?? null) : null,
            // Se conserva la fecha en que llegó aunque el pedido se cambie después
            'bike_arrived_on' => $bike && ! empty($data['bike_here']) ? ($order?->bike_arrived_on ?? today()) : null,
            'ship_to' => $data['ship_to'] ?? null,
        ];
    }

    private function resolveCustomer(array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::findOrFail($data['customer_id']);
        }

        return Customer::create(['doc_type' => '0', 'name' => trim($data['new_customer_name']), 'phone' => $data['new_customer_phone'] ?? null, 'is_active' => true]);
    }

    /** Precio normal, por mayor o especial, con las mismas reglas que en ventas. */
    private function priceItems(array $rows, Customer $customer, User $user): array
    {
        $products = Product::active()->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        return array_map(function ($row) use ($products, $customer, $user) {
            $product = $products[$row['product_id']] ?? throw new SaleException('Un producto del pedido ya no está disponible.');
            $qty = round((float) $row['quantity'], 3);
            if ($qty <= 0 || (! $product->allowsDecimalQuantity() && abs($qty - round($qty)) > 0.0001)) {
                throw new SaleException("La cantidad de {$product->name} no es válida.");
            }

            $wholesale = $customer->is_wholesale && $product->hasWholesalePrice();
            $price = round((float) ($wholesale ? $product->wholesale_price : $product->sale_price), 2);
            $type = $wholesale ? 'wholesale' : 'normal';
            $list = null;

            $special = isset($row['unit_price']) ? round((float) $row['unit_price'], 2) : null;
            if ($special !== null && abs($special - $price) >= 0.005) {
                if ($user->role === UserRole::Cashier) {
                    throw new SaleException('Solo un encargado o administrador puede cambiar el precio de un producto.');
                }
                [$list, $price, $type] = [$price, $special, 'special'];
            }
            if ($price <= 0 && ! $product->isService()) {
                throw new SaleException("{$product->name} no tiene precio de venta.");
            }

            // Los trabajos (pintado, stickers…) se suman al precio de la pieza: así total, entregas, saldo y venta cuadran solos
            $extras = array_map(fn ($x) => [
                'name' => trim($x['name']), 'detail' => filled($x['detail'] ?? null) ? trim($x['detail']) : null, 'price' => round((float) ($x['price'] ?? 0), 2),
            ], array_values($row['extras'] ?? []));
            $price = round($price + array_sum(array_column($extras, 'price')), 2);
            if ($price <= 0) {
                throw new SaleException('Escribe el precio del servicio.');
            }

            return ['product_id' => $product->id, 'description' => $product->name, 'quantity' => $qty, 'unit_price' => $price, 'price_type' => $type, 'list_price' => $list, 'notes' => filled($row['notes'] ?? null) ? trim($row['notes']) : null, 'extras' => $extras ?: null];
        }, array_values($rows));
    }

    private function total(array $items): float
    {
        return round(array_sum(array_map(fn ($i) => round($i['quantity'] * $i['unit_price'], 2), $items)), 2);
    }
}
