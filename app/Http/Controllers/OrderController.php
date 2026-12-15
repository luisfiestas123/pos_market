<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\OrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['quotes', 'receivable', 'closed'], true) ? $request->query('tab') : 'active';
        $term = trim($request->string('q')->toString());

        $base = fn () => Order::query()->where('branch_id', $request->user()->branch_id);
        $query = $this->tab($base(), $tab)
            ->with('customer', 'items')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('phone', 'like', '%'.addcslashes($term, '%_\\').'%'))
                ->orWhere('id', (int) preg_replace('/\D/', '', $term))));

        if ($tab === 'receivable') {
            // Quién debe y cuánto, primero lo más antiguo
            $debts = $query->orderByRaw('payment_due_date IS NULL, payment_due_date')->limit(500)->get();

            return view('orders.index', [
                'tab' => $tab, 'orders' => null, 'counts' => $this->counts($base),
                'debtors' => $debts->groupBy('customer_id')->sortByDesc(fn ($g) => $g->sum(fn (Order $o) => $o->balance())),
                'debtTotal' => $debts->sum(fn (Order $o) => $o->balance()),
            ]);
        }

        $tab === 'active' ? $query->orderByRaw('promised_date IS NULL, promised_date')->orderBy('id') : $query->latest('id');

        return view('orders.index', ['tab' => $tab, 'orders' => $query->paginate(25)->withQueryString(), 'counts' => $this->counts($base)]);
    }

    private function tab($query, string $tab)
    {
        return match ($tab) {
            'quotes' => $query->where('status', 'quote'),
            'closed' => $query->whereIn('status', ['delivered', 'cancelled'])->whereColumn('owed_total', '<=', 'paid_amount'),
            // Debe algo que ya recibió, o canceló y se le sigue cobrando
            'receivable' => $query->whereColumn('owed_total', '>', 'paid_amount')->where(fn ($w) => $w
                ->whereIn('status', ['delivered', 'cancelled'])
                ->orWhereRaw('(SELECT COALESCE(SUM(ROUND(oi.delivered_quantity * oi.unit_price, 2)), 0) FROM order_items oi WHERE oi.order_id = orders.id) > orders.paid_amount')),
            default => $query->whereIn('status', Order::ACTIVE),
        };
    }

    private function counts(callable $base): array
    {
        return collect(['active', 'quotes', 'receivable'])->mapWithKeys(fn ($t) => [$t => $this->tab($base(), $t)->count()])->all();
    }

    /** Qué hay que fabricar: lo pendiente de los pedidos confirmados menos lo que ya hay en stock. */
    public function toMake(Request $request): View
    {
        $branchId = $request->user()->branch_id;

        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('product_stocks as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $branchId))
            ->where('o.branch_id', $branchId)->whereIn('o.status', Order::ACTIVE)
            ->groupBy('p.id', 'p.name', 'p.code', 's.quantity')
            ->havingRaw('SUM(oi.quantity - oi.delivered_quantity) > 0')
            ->selectRaw('p.id, p.name, p.code, COALESCE(s.quantity, 0) as stock, SUM(oi.quantity - oi.delivered_quantity) as pending, MIN(o.promised_date) as first_date, COUNT(DISTINCT o.id) as orders_count')
            ->get()
            ->map(function ($r) {
                $r->missing = max(0, round((float) $r->pending - max(0, (float) $r->stock), 3));

                return $r;
            })
            ->sortBy([fn ($a, $b) => ($b->missing > 0) <=> ($a->missing > 0), fn ($a, $b) => ($a->first_date ?? '9999') <=> ($b->first_date ?? '9999')])->values();

        return view('orders.to-make', ['rows' => $rows]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Order(['status' => 'quote']));
    }

    public function store(OrderRequest $request): RedirectResponse
    {
        return $this->once($request, function () use ($request) {
            $order = $this->orders->create($request->validated(), $request->user());

            return redirect()->route('orders.show', $order)->with('status', $order->status === 'quote' ? 'Cotización guardada.' : 'Pedido confirmado.');
        });
    }

    public function show(Request $request, Order $order): View
    {
        $this->authorizeOrder($request, $order);
        $order->load(['customer', 'user', 'items.product.stocks' => fn ($q) => $q->where('branch_id', $order->branch_id), 'payments.user', 'sales.user']);

        return view('orders.show', [
            'order' => $order,
            'token' => (string) Str::uuid(),
            'canManage' => $request->user()->role->value !== 'cashier',
        ]);
    }

    public function edit(Request $request, Order $order): View|RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $order->load('items');
        if (($order->status !== 'quote' && ! $order->isActive()) || $order->items->contains(fn ($i) => (float) $i->delivered_quantity > 0)) {
            return redirect()->route('orders.show', $order)->withErrors('Este pedido ya no se puede cambiar.');
        }

        return $this->form($request, $order);
    }

    public function update(OrderRequest $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        return $this->run(function () use ($request, $order) {
            $this->orders->update($order, $request->validated(), $request->user());

            return redirect()->route('orders.show', $order)->with('status', 'Cambios guardados.');
        });
    }

    public function confirm(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        return $this->run(function () use ($order) {
            $this->orders->confirm($order);

            return back()->with('status', 'Pedido confirmado. Ya puedes registrar el adelanto.');
        });
    }

    public function status(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['status' => ['required', Rule::in(Order::ACTIVE)]]);

        return $this->run(function () use ($order, $data) {
            $this->orders->moveTo($order, $data['status']);

            return back()->with('status', 'Estado: '.Order::STATUSES[$data['status']].'.');
        });
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->once($request, function () use ($request, $order, $data) {
            $this->orders->pay($order, $data['method'], (float) $data['amount'], $data['reference'] ?? null, $request->user());

            return back()->with('status', sprintf('Pago de S/ %.2f registrado.', $data['amount']));
        });
    }

    public function voidPayment(Request $request, Order $order, OrderPayment $payment): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($payment->order_id === $order->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->run(function () use ($request, $payment, $data) {
            $this->orders->voidPayment($payment, $data['reason'], $request->user());

            return back()->with('status', 'Pago anulado.');
        });
    }

    public function deliver(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'payment_due_date' => ['nullable', 'date'],
        ]);

        return $this->once($request, function () use ($request, $order, $data) {
            $payment = (float) ($data['amount'] ?? 0) > 0 ? ['method' => $data['method'] ?? 'cash', 'amount' => (float) $data['amount'], 'reference' => null] : null;
            $sale = $this->orders->deliver($order, $data['quantities'], $payment, $data['payment_due_date'] ?? null, $request->user());

            return back()->with('status', "Entrega registrada con el ticket {$sale->full_number}.");
        });
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'charge_balance' => ['required', 'boolean']]);

        return $this->run(function () use ($order, $data) {
            $this->orders->cancel($order, (bool) $data['charge_balance'], $data['reason']);

            return back()->with('status', 'Pedido cancelado.');
        });
    }

    public function pdf(Request $request, Order $order): Response
    {
        $this->authorizeOrder($request, $order);
        $order->load('customer', 'items', 'branch.company', 'payments');

        return Pdf::loadView('orders.pdf', ['order' => $order, 'company' => $order->branch->company])->setPaper('a4')
            ->stream("{$order->number}.pdf");
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        abort_unless($order->branch_id === $request->user()->branch_id, 404);
    }

    /** Muestra en pantalla los avisos del negocio (saldo, stock, caja cerrada…). */
    private function run(callable $action): RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException $e) { // SaleException e InsufficientStockException
            return back()->withInput()->withErrors($e->getMessage());
        }
    }

    /** Doble toque o reenvío del formulario: la misma operación no se registra dos veces. */
    private function once(Request $request, callable $action): RedirectResponse
    {
        $key = "order-form:{$request->user()->id}:{$request->input('token')}";
        if (! Cache::add($key, true, now()->addHours(12))) {
            return redirect()->route('orders.index')->with('status', 'Esa operación ya estaba registrada.');
        }

        try {
            return $action();
        } catch (\Throwable $e) {
            Cache::forget($key);
            if ($e instanceof DomainException) {
                return back()->withInput()->withErrors($e->getMessage());
            }
            throw $e;
        }
    }

    private function form(Request $request, Order $order): View
    {
        $old = $request->session()->hasOldInput();
        $source = $old
            ? collect((array) $request->old('items'))->filter(fn ($i) => is_array($i) && ! empty($i['product_id']))
                ->map(fn ($i) => ['product_id' => (int) $i['product_id'], 'qty' => $i['quantity'] ?? 1, 'price' => $i['unit_price'] ?? null])
            : $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'qty' => $i->quantity + 0, 'price' => (float) $i->unit_price]);

        $products = Product::with(['stocks' => fn ($q) => $q->where('branch_id', $request->user()->branch_id)])
            ->whereIn('id', $source->pluck('product_id'))->get()->keyBy('id');

        $customerId = $old ? $request->old('customer_id') : $order->customer_id;
        $customer = $customerId ? Customer::find($customerId) : null;

        $rows = $source->filter(fn ($i) => isset($products[$i['product_id']]))->map(function ($i) use ($products, $customer) {
            $p = $products[$i['product_id']];
            $auto = round((float) ($customer?->is_wholesale && $p->hasWholesalePrice() ? $p->wholesale_price : $p->sale_price), 2);
            $price = $i['price'] !== null ? round((float) $i['price'], 2) : null;

            return [
                'id' => $p->id, 'name' => $p->name, 'qty' => $i['qty'], 'normal' => round((float) $p->sale_price, 2),
                'wholesale' => $p->hasWholesalePrice() ? round((float) $p->wholesale_price, 2) : null,
                'special' => $price !== null && abs($price - $auto) >= 0.005 ? $price : null, // respeta el precio ya acordado
                'stock' => (float) ($p->stocks->first()->quantity ?? 0),
            ];
        })->values();

        return view('orders.form', [
            'order' => $order,
            'token' => (string) Str::uuid(),
            'rows' => $rows,
            'customer' => $customer?->only(['id', 'name', 'phone', 'is_wholesale']),
            'canPrice' => $request->user()->role->value !== 'cashier',
        ]);
    }
}
