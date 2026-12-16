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
            $advance = $confirm ? round((float) ($data['advance'] ?? 0), 2) : 0.0;
            $session = $advance > 0 ? $this->requireSession($user) : null;

            $customer = $this->resolveCustomer($data);
            $items = $this->priceItems($data['items'], $customer, $user);
            $total = $this->total($items);

            $order = Order::create([
                'branch_id' => $user->branch_id, 'user_id' => $user->id, 'customer_id' => $customer->id,
                'status' => $confirm ? 'confirmed' : 'quote', 'confirmed_at' => $confirm ? now() : null,
                'total' => $total, 'owed_total' => $confirm ? $total : 0,
                'promised_date' => $data['promised_date'] ?? null, 'payment_due_date' => $data['payment_due_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $order->items()->createMany($items);

            if ($session) {
                $this->storePayment($order, $session, $data['advance_method'] ?? 'cash', $advance, $data['advance_reference'] ?? null, $user);
            }

            return $order;
        });
    }

    /** Paga todo y se lo lleva: crea el pedido, cobra y entrega en un solo paso. Si falta stock, no se guarda nada. */
    public function createAndDeliver(array $data, User $user): Order
    {
        return DB::transaction(function () use ($data, $user) {
            $this->requireSession($user);
            $order = $this->create(['mode' => 'confirm', 'advance' => 0] + $data, $user)->load('items');
            $this->deliver(
                $order, $order->items->pluck('quantity', 'id')->all(),
                ['method' => $data['advance_method'] ?? 'cash', 'amount' => (float) $order->total, 'reference' => $data['advance_reference'] ?? null],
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
                'notes' => $data['notes'] ?? null,
            ]);

            return $order;
        });
    }

    public function confirm(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            if ($order->status !== 'quote') {
                throw new SaleException('Este pedido ya estaba confirmado.');
            }
            $order->update(['status' => 'confirmed', 'confirmed_at' => now(), 'owed_total' => $order->total]);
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

    public function pay(Order $order, string $method, float $amount, ?string $reference, User $user): void
    {
        DB::transaction(function () use ($order, $method, $amount, $reference, $user) {
            $session = $this->requireSession($user);
            $this->storePayment($this->lock($order), $session, $method, $amount, $reference, $user);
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
                $this->storePayment($order, $session, $payment['method'], (float) $payment['amount'], $payment['reference'] ?? null, $user);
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

    private function storePayment(Order $order, CashSession $session, string $method, float $amount, ?string $reference, User $user): void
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
            'cash_session_id' => $session->id, 'user_id' => $user->id, 'method' => $method, 'amount' => $amount, 'reference' => $reference,
        ]);
        $this->refreshPaid($order);
    }

    private function refreshPaid(Order $order): void
    {
        $order->update(['paid_amount' => round((float) OrderPayment::valid()->where('order_id', $order->id)->sum('amount'), 2)]);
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
            if ($price <= 0) {
                throw new SaleException("{$product->name} no tiene precio de venta.");
            }

            return ['product_id' => $product->id, 'description' => $product->name, 'quantity' => $qty, 'unit_price' => $price, 'price_type' => $type, 'list_price' => $list];
        }, array_values($rows));
    }

    private function total(array $items): float
    {
        return round(array_sum(array_map(fn ($i) => round($i['quantity'] * $i['unit_price'], 2), $items)), 2);
    }
}
