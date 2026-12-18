<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Exceptions\AssistantUnavailableException;
use App\Http\Requests\OrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AiProviderException;
use App\Services\Assistant\OrderDraftService;
use App\Services\OrderMessages;
use App\Services\OrderPdf;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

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

        $tab === 'active' ? $query->orderByDesc('is_urgent')->orderByRaw('promised_date IS NULL, promised_date')->orderBy('id') : $query->latest('id');

        return view('orders.index', ['tab' => $tab, 'orders' => $query->paginate(25)->withQueryString(), 'counts' => $this->counts($base)]);
    }

    private function tab($query, string $tab)
    {
        return match ($tab) {
            'quotes' => $query->where('status', 'quote'),
            'closed' => $query->whereIn('status', ['delivered', 'cancelled'])->whereColumn('owed_total', '<=', 'paid_amount'),
            'receivable' => $query->receivable(),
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
        $rows = $this->orders->toMake($request->user()->branch_id);

        return view('orders.to-make', ['rows' => $rows]);
    }

    /** Hoja del taller en pantalla y en PDF: pedidos por hacer, sin precios. */
    public function workshop(Request $request): View
    {
        return view('orders.workshop', $this->workshopData($request));
    }

    public function workshopPdf(Request $request): Response
    {
        return Pdf::loadView('orders.workshop-pdf', $this->workshopData($request))->setPaper('a4')->stream('hoja-taller-'.now()->format('Ymd').'.pdf');
    }

    private function workshopData(Request $request): array
    {
        $data = $request->validate(['period' => ['nullable', 'in:day,week,month,all'], 'order' => ['nullable', 'integer']]);
        $period = $data['period'] ?? 'week';
        [$until, $title] = match ($period) {
            'day' => [today(), 'Hoy '.today()->format('d/m/Y')],
            'week' => [today()->endOfWeek(Carbon::SUNDAY), 'Semana, hasta el '.today()->endOfWeek(Carbon::SUNDAY)->format('d/m/Y')],
            'month' => [today()->endOfMonth(), 'Mes, hasta el '.today()->endOfMonth()->format('d/m/Y')],
            default => [null, 'Todos los pedidos pendientes'],
        };
        $only = $data['order'] ?? null;
        $list = $this->orders->workshop($request->user()->branch_id, $only ? null : $until);
        if ($only) {
            $list = $list->where('id', (int) $only)->values();
            $title = 'Un solo pedido';
        }
        $company = $request->user()->branch->company;

        return [
            'period' => $period, 'title' => $title, 'total' => $list->count(), 'company' => $company->trade_name ?: $company->legal_name,
            'groups' => array_filter([
                'Urgente o atrasado' => $list->filter(fn ($o) => $o['urgent'] || $o['late'])->values()->all(),
                'Por fecha de entrega' => $list->filter(fn ($o) => ! $o['urgent'] && ! $o['late'] && $o['date'])->values()->all(),
                'Sin fecha de entrega' => $list->filter(fn ($o) => ! $o['urgent'] && ! $o['date'])->values()->all(),
            ]),
            // Cuántas piezas de cada una, sumando todos los pedidos de la hoja
            'summary' => $list->flatMap(fn ($o) => $o['items'])->reject(fn ($i) => $i['service'])->groupBy('name')
                ->map(fn ($g, $name) => ['name' => $name, 'make' => $g->sum('make'), 'ready' => $g->sum('ready')])->sortByDesc('make')->values()->all(),
        ];
    }

    public function urgent(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->isActive() || $order->status === 'quote', 404);
        $order->update(['is_urgent' => ! $order->is_urgent]);

        return back()->with('status', $order->is_urgent ? 'Marcado como urgente: sale primero en la hoja del taller.' : 'Ya no es urgente.');
    }

    public function bikeArrived(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->isActive() && $order->bike !== null, 404);
        $order->update(['bike_arrived_on' => $order->bike_arrived_on ?? today()]);

        return back()->with('status', 'Anotado: la moto ya está en el taller.');
    }

    /** Trabajos para los botones y el último precio cobrado por cada uno según el tipo de pieza. */
    private function works(Request $request): array
    {
        $names = collect(config('casamarket.order_extras'));
        $prices = [];
        $used = \App\Models\OrderItem::query()->whereNotNull('extras')->whereHas('order', fn ($q) => $q->where('branch_id', $request->user()->branch_id))
            ->with('product')->latest('id')->limit(300)->get();
        foreach ($used as $item) {
            foreach ($item->extras as $x) {
                $names->push($x['name']);
                if ((float) $x['price'] > 0) {
                    $prices[mb_strtolower($x['name']).'|'.($item->product?->category_id ?? 0)] ??= (float) $x['price'];
                }
            }
        }

        return ['names' => $names->unique(fn ($n) => mb_strtolower($n))->take(12)->values()->all(), 'prices' => $prices];
    }

    /** Interpreta lo dictado o pegado y devuelve datos para llenar el formulario. No guarda nada. */
    public function draft(Request $request, OrderDraftService $drafts): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:5', 'max:4000']], ['text.*' => 'Escribe o dicta el pedido (hasta 4000 letras).']);
        @set_time_limit(150);

        try {
            $draft = $drafts->draft($request->user(), $data['text'], $this->works($request)['names']);
        } catch (AssistantUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (Throwable $e) {
            report($e);
            $why = match (true) {
                $e instanceof AiProviderException => $e->friendly(),
                $e instanceof ConnectionException => 'La IA tardó demasiado o no hay internet.',
                default => 'No se pudo interpretar el pedido.',
            };

            return response()->json(['message' => Str::limit($why, 200).' Puedes llenar el pedido a mano o intentarlo otra vez.'], 502);
        }

        return $draft['empty']
            ? response()->json(['message' => 'No encontré datos de un pedido en ese texto. Prueba, por ejemplo: «Heidy quiere un carenado de ZX6R pintado rojo para el viernes».'], 422)
            : response()->json($draft);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Order(['status' => 'quote']));
    }

    public function store(OrderRequest $request): RedirectResponse
    {
        return $this->once($request, function () use ($request) {
            $complete = $request->validated('mode') === 'complete';
            $order = $complete
                ? $this->orders->createAndDeliver($request->validated(), $request->user())
                : $this->orders->create($request->validated(), $request->user());

            // «Usar siempre este porcentaje»: queda como el adelanto habitual del negocio
            if ($request->boolean('save_percent') && $request->user()->role->value !== 'cashier') {
                $request->user()->branch->company->update(['order_advance_percent' => $request->validated('advance_percent')]);
            }

            return redirect()->route('orders.show', $order)
                ->with('status', $complete ? 'Cobrado y entregado. El stock ya está actualizado.' : ($order->status === 'quote' ? 'Cotización guardada.' : 'Pedido confirmado.'));
        });
    }

    public function show(Request $request, Order $order): View
    {
        $this->authorizeOrder($request, $order);
        $order->load(['customer', 'user', 'items.product.stocks' => fn ($q) => $q->where('branch_id', $order->branch_id), 'payments.user', 'payments.account', 'sales.user', 'branch.company', 'intakes.items']);
        $company = $order->branch->company_id;

        return view('orders.show', [
            'order' => $order,
            'token' => (string) Str::uuid(),
            'percents' => $this->percents($request),
            'messages' => app(OrderMessages::class)->menu($order),
            'payOptions' => PaymentAccount::options($company),
            'payDefault' => ['advance' => PaymentAccount::defaultOption($company, 'advance'), 'balance' => PaymentAccount::defaultOption($company, 'balance')],
            'hasAccounts' => PaymentAccount::where('company_id', $company)->where('is_active', true)->exists(),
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

        $account = $this->splitAccount($request);
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999'], 'method' => ['nullable', 'required_with:amount', Rule::enum(PaymentMethod::class)],
            'token' => ['nullable', 'required_with:amount', 'uuid'], 'reference' => ['nullable', 'string', 'max:100'],
        ]);
        if (! empty($data['amount'])) {
            return $this->once($request, function () use ($request, $order, $data, $account) {
                $this->orders->confirm($order, ['method' => $data['method'], 'amount' => (float) $data['amount'], 'reference' => $data['reference'] ?? null, 'account' => $account], $request->user());

                return back()->with('status', sprintf('Pedido confirmado y adelanto de S/ %.2f registrado.', $data['amount']));
            });
        }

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
        $account = $this->splitAccount($request);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->once($request, function () use ($request, $order, $data, $account) {
            $this->orders->pay($order, $data['method'], (float) $data['amount'], $data['reference'] ?? null, $request->user(), $account);

            return back()->with('status', sprintf('Pago de S/ %.2f registrado.', $data['amount']));
        });
    }

    /** Datos que el cliente mandó por WhatsApp para el envío: completan al cliente y al pedido. */
    public function shippingData(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_if($order->status === 'cancelled', 404);
        $data = $request->validate([
            'ship_name' => ['required', 'string', 'max:255'], 'ship_document' => ['nullable', 'digits:8'], 'ship_phone' => ['nullable', 'string', 'max:20'],
            'ship_to' => ['nullable', 'string', 'max:200'], 'ship_code' => ['nullable', 'string', 'max:100'],
        ], ['ship_name.required' => 'Escribe el nombre del cliente.', 'ship_document.digits' => 'El DNI debe tener 8 números.']);

        $customer = $order->customer;
        $changes = ['name' => trim($data['ship_name']), 'phone' => $data['ship_phone'] ?? $customer->phone];
        // El RUC, carné o pasaporte ya registrado no se reemplaza por un DNI
        if (filled($data['ship_document'] ?? null) && in_array($customer->doc_type, ['0', '1'], true)) {
            $other = Customer::withTrashed()->where('doc_type', '1')->where('doc_number', $data['ship_document'])->whereKeyNot($customer->id)->first();
            if ($other) {
                return back()->withInput()->withErrors("Ese DNI ya está registrado a nombre de {$other->name}. Revisa si es el mismo cliente.");
            }
            $changes += ['doc_type' => '1', 'doc_number' => $data['ship_document']];
        }
        $customer->update($changes);
        $order->update(['ship_to' => $data['ship_to'] ?? null, 'ship_code' => $data['ship_code'] ?? null]);

        return back()->with('status', 'Datos de envío guardados.');
    }

    /** Cambia «acc:3» por su medio de pago y devuelve la cuenta elegida. */
    private function splitAccount(Request $request): ?int
    {
        [$method, $account] = PaymentAccount::split($request->input('method'), $request->user()->branch->company_id);
        $request->merge(['method' => $method, 'account_id' => $account]);

        return $account;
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
        $inside = $order->intakes()->where('status', 'inside')->first();
        if ($inside && ! ($request->boolean('skip_intake') && $request->user()->role->value !== 'cashier')) {
            return back()->withInput()->withErrors("Antes de entregar, revisa la salida de lo que dejó el cliente (ingreso {$inside->number}).");
        }
        $account = $this->splitAccount($request);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'payment_due_date' => ['nullable', 'date'],
        ]);

        return $this->once($request, function () use ($request, $order, $data, $account) {
            $payment = (float) ($data['amount'] ?? 0) > 0 ? ['method' => $data['method'] ?? 'cash', 'amount' => (float) $data['amount'], 'reference' => null, 'account' => $account] : null;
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

    public function pdf(Request $request, Order $order, OrderPdf $pdf): Response
    {
        $this->authorizeOrder($request, $order);

        return $pdf->make($order)->stream("{$order->number}.pdf");
    }

    /** Etiqueta con los datos del cliente para pegar en la caja del envío. */
    public function shipping(Request $request, Order $order, OrderPdf $pdf): Response
    {
        $this->authorizeOrder($request, $order);
        abort_if(in_array($order->status, ['quote', 'cancelled'], true), 404);

        return $pdf->shipping($order)->stream("envio-{$order->number}.pdf");
    }

    /** Porcentajes de adelanto: primero el habitual del negocio. @return array<int,int|float> */
    private function percents(Request $request): array
    {
        $usual = (float) $request->user()->branch->company->order_advance_percent;

        return collect([$usual, 30, 50])->filter()->map(fn ($p) => $p + 0)->unique(fn ($p) => (float) $p)->values()->all();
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
                ->map(fn ($i) => ['product_id' => (int) $i['product_id'], 'qty' => $i['quantity'] ?? 1, 'price' => $i['unit_price'] ?? null, 'note' => is_string($i['notes'] ?? null) ? $i['notes'] : '', 'extras' => is_array($i['extras'] ?? null) ? $i['extras'] : []])
            : $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'qty' => $i->quantity + 0, 'price' => $i->basePrice(), 'note' => (string) $i->notes, 'extras' => $i->extras ?? []]);

        $products = Product::with(['stocks' => fn ($q) => $q->where('branch_id', $request->user()->branch_id)])
            ->whereIn('id', $source->pluck('product_id'))->get()->keyBy('id');

        $customerId = $old ? $request->old('customer_id') : $order->customer_id;
        $customer = $customerId ? Customer::find($customerId) : null;

        $rows = $source->filter(fn ($i) => isset($products[$i['product_id']]))->values()->map(function ($i, $index) use ($products, $customer) {
            $p = $products[$i['product_id']];
            $auto = round((float) ($customer?->is_wholesale && $p->hasWholesalePrice() ? $p->wholesale_price : $p->sale_price), 2);
            $price = $i['price'] !== null ? round((float) $i['price'], 2) : null;

            return [
                'uid' => $index, 'service' => $p->isService(), 'category' => (int) $p->category_id,
                'extras' => collect($i['extras'])->filter(fn ($x) => is_array($x))->values()->map(fn ($x, $n) => [
                    'uid' => $n, 'custom' => false, 'name' => (string) ($x['name'] ?? ''), 'detail' => (string) ($x['detail'] ?? ''), 'price' => (string) ($x['price'] ?? ''),
                ])->all(),
                'id' => $p->id, 'track' => (bool) $p->track_stock, 'name' => $p->name, 'note' => $i['note'], 'qty' => $i['qty'], 'normal' => round((float) $p->sale_price, 2),
                'wholesale' => $p->hasWholesalePrice() ? round((float) $p->wholesale_price, 2) : null,
                'special' => $price !== null && abs($price - $auto) >= 0.005 ? $price : null, // respeta el precio ya acordado
                'stock' => (float) ($p->stocks->first()->quantity ?? 0),
            ];
        })->values();

        return view('orders.form', [
            'order' => $order,
            'token' => (string) Str::uuid(),
            'percents' => $this->percents($request),
            'payOptions' => PaymentAccount::options($request->user()->branch->company_id),
            'payDefault' => PaymentAccount::defaultOption($request->user()->branch->company_id, 'advance'),
            'rows' => $rows,
            'works' => $this->works($request),
            'aiEnabled' => ! $order->exists && app(OrderDraftService::class)->enabled(),
            'serviceId' => Product::service()->id,
            'bike' => $old
                ? ['on' => filled($request->old('bike')) || filled($request->old('bike_notes')) || filled($request->old('bike_plate')), 'name' => (string) $request->old('bike'), 'plate' => (string) $request->old('bike_plate'), 'notes' => (string) $request->old('bike_notes'), 'here' => (bool) $request->old('bike_here')]
                : ['on' => filled($order->bike), 'name' => (string) $order->bike, 'plate' => (string) $order->bike_plate, 'notes' => (string) $order->bike_notes, 'here' => $order->bike_arrived_on !== null],
            'customer' => $customer?->only(['id', 'name', 'phone', 'is_wholesale']),
            'canPrice' => $request->user()->role->value !== 'cashier',
        ]);
    }
}
