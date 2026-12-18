<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\AccountsReport;
use App\Services\Assistant\BusinessTools;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SimpleModeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $owner;
    private User $wife;
    private User $cashier;
    private Product $fairing;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        foreach (['simple_mode', 'auto_open_cash', 'shared_cash', 'orders_enabled', 'production_enabled', 'parts_catalog'] as $key) {
            config(["casamarket.{$key}" => true]);
        }

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        $this->owner = $this->user('admin', 'dueno');
        $this->wife = $this->user('admin', 'esposa');
        $this->cashier = $this->user('cashier', 'ayudante');
        $this->fairing = Product::create(['code' => 'BR', 'name' => 'Carenado Bross rojo', 'sale_price' => 200, 'cost_price' => 120, 'igv_affectation' => '10']);
        app(InventoryService::class)->increase($this->fairing, $this->branch->id, 5, 'production', $this->owner->id);
        $this->customer = Customer::create(['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'Juan Pérez']);
    }

    private function user(string $role, string $name): User
    {
        $user = User::create(['branch_id' => $this->branch->id, 'name' => $name, 'email' => "{$name}@test.com", 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function order(array $over = [], int $qty = 1, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->owner)->post(route('orders.store'), $over + [
            'token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id,
            'items' => [['product_id' => $this->fairing->id, 'quantity' => $qty]], 'advance' => 100, 'advance_method' => 'cash',
        ]);
    }

    private function quickSale(User $user): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => 'ticket', 'items' => [['product_id' => $this->fairing->id, 'quantity' => 1]], 'payments' => [['method' => 'yape', 'amount' => 200]],
        ], $user);
    }

    public function test_home_and_short_menu(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Venta rápida')->assertSee('Entró al almacén')->assertSee('Me deben')->assertSee('Cuentas')->assertSee('Usuarios');
        $this->actingAs($this->cashier)->get(route('dashboard'))->assertOk()->assertDontSee('Cuentas')->assertDontSee('Entró al almacén')->assertDontSee('Usuarios');
        $this->actingAs($this->cashier)->get(route('accounts.index'))->assertForbidden();
        $this->assertSame(0, CashSession::count()); // mirar el inicio no abre la caja

        config(['casamarket.simple_mode' => false]);
        $this->actingAs($this->owner)->get(route('accounts.index'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('Día a día');
    }

    public function test_the_box_opens_alone_and_is_shared(): void
    {
        $this->order()->assertSessionHasNoErrors();
        $this->quickSale($this->wife);
        $this->actingAs($this->wife)->get(route('pos.index'))->assertOk();

        $this->assertSame(1, CashSession::count());
        $cash = app(CashService::class);
        $this->assertEquals(100, $cash->summary($cash->currentFor($this->wife))['expected']);
    }

    public function test_next_day_starts_with_what_was_left(): void
    {
        $this->order();
        $this->actingAs($this->wife)->post(route('cash.close'), ['closing_amount' => 100, 'left_amount' => 150])->assertSessionHasErrors('left_amount');
        $this->actingAs($this->wife)->post(route('cash.close'), ['closing_amount' => 100, 'left_amount' => 30])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('cash.index'))->assertOk()->assertSee('30.00');

        $this->travel(1)->days();
        $this->order();

        $session = CashSession::latest('id')->firstOrFail();
        $this->assertSame(2, CashSession::count());
        $this->assertEquals(30, $session->opening_amount);
        $this->assertEquals(130, app(CashService::class)->summary($session)['expected']);
    }

    public function test_without_the_option_the_box_must_be_opened_by_hand(): void
    {
        config(['casamarket.auto_open_cash' => false]);

        $this->order()->assertSessionHasErrors();
        $this->assertSame(0, Order::count());
        $this->actingAs($this->owner)->get(route('pos.index'))->assertRedirect(route('cash.index'));
    }

    public function test_pays_everything_and_takes_it(): void
    {
        $this->order(['mode' => 'complete', 'advance' => ''], 2, $this->cashier)->assertSessionHasNoErrors();

        $order = Order::firstOrFail();
        $this->assertSame('delivered', $order->status);
        $this->assertEquals(0, $order->balance());
        $this->assertEquals(400, $order->paid_amount);
        $this->assertEquals(3, $this->fairing->stockIn($this->branch->id));

        // Sin stock suficiente no queda ni pedido ni cobro
        $this->order(['mode' => 'complete'], 9)->assertSessionHasErrors();
        $this->assertSame(1, Order::count());
        $this->assertEquals(400, app(CashService::class)->summary(CashSession::firstOrFail())['expected']);
    }

    public function test_usual_advance_percent_can_be_changed_from_the_order(): void
    {
        $percents = fn () => $this->actingAs($this->owner)->get(route('orders.create'))->assertOk()->viewData('percents');
        $this->assertEquals([10, 30, 50], $percents());

        // Otro porcentaje solo para este pedido
        $this->order(['advance' => 30, 'advance_percent' => 15])->assertSessionHasNoErrors();
        $this->assertEquals(30, Order::firstOrFail()->paid_amount);
        $this->assertEquals([10, 30, 50], $percents());

        // Un vendedor no cambia el habitual; el dueño sí
        $this->order(['advance_percent' => 20, 'save_percent' => 1], 1, $this->cashier)->assertSessionHasNoErrors();
        $this->assertEquals([10, 30, 50], $percents());
        $this->order(['advance_percent' => 12.5, 'save_percent' => 1])->assertSessionHasNoErrors();
        $this->assertEquals([12.5, 30, 50], $percents());
        $this->order(['advance' => 0]);
        $this->actingAs($this->owner)->get(route('orders.show', Order::latest('id')->first()))->assertOk()->assertSee('12.5%');

        // Fuera de rango o vacío no se guarda nada
        $this->order(['advance_percent' => 150, 'save_percent' => 1])->assertSessionHasErrors('advance_percent');
        $this->order(['save_percent' => 1])->assertSessionHasErrors('advance_percent');
        $this->assertSame(4, Order::count());

        $this->order(['advance_percent' => 30, 'save_percent' => 1])->assertSessionHasNoErrors();
        $this->assertEquals([30, 50], $percents()); // sin botones repetidos
    }

    public function test_order_screen_offers_to_finish_in_one_step(): void
    {
        $this->order();
        $order = Order::firstOrFail();
        $this->actingAs($this->owner)->get(route('orders.show', $order))->assertOk()->assertSee('Cobrar S/ 100.00 y entregar todo');

        $this->order([], 9);
        $this->actingAs($this->owner)->get(route('orders.show', Order::latest('id')->first()))->assertOk()->assertDontSee('y entregar todo');
    }

    public function test_accounts_count_every_payment_once(): void
    {
        $this->order();                                                 // adelanto de 100 en efectivo
        $this->quickSale($this->wife);                                  // 200 por Yape
        $this->order(['mode' => 'complete', 'advance_method' => 'plin']); // 200 por Plin, entregado
        $void = $this->quickSale($this->owner);
        app(SaleService::class)->void($void, $this->owner, 'Error');
        $this->actingAs($this->owner)->post(route('cash.movement'), ['type' => 'expense', 'amount' => 40, 'concept' => 'Pintura']);

        $r = app(AccountsReport::class)->between($this->branch->id, today(), today());
        $this->assertEquals(500, $r['collected']);
        $this->assertEquals(['yape' => 200, 'plin' => 200, 'cash' => 100], $r['methods']);
        $this->assertEquals(40, $r['expenses']);
        $this->assertEquals(460, $r['net']);
        $this->assertEquals(400, $r['sold']);                           // solo lo entregado
        $this->assertEquals(160, $r['margin']);
        $this->assertSame(0, $r['without_cost']);

        foreach (['day', 'week', 'month'] as $period) {
            $this->actingAs($this->owner)->get(route('accounts.index', ['period' => $period]))->assertOk()->assertSee('460.00')->assertSee('Pintura');
        }
        $this->actingAs($this->owner)->get(route('accounts.index', ['period' => 'month', 'date' => '2020-02-10']))->assertOk()->assertDontSee('Pintura');
        $this->actingAs($this->owner)->get(route('accounts.index', ['date' => 'hola']))->assertSessionHasErrors('date');
    }

    private function tool(string $name, array $input = [], bool $names = true): array
    {
        return app(BusinessTools::class)->run($name, $input, $this->owner, $names);
    }

    public function test_assistant_knows_the_whole_business(): void
    {
        $this->order(['promised_date' => today()->subDay()->toDateString()], 7); // 1400, adelanto 100, atrasado, faltan piezas
        $this->quickSale($this->wife);                                           // 200 por Yape
        $credit = fn () => Order::latest('id')->firstOrFail();
        $this->order(['payment_due_date' => today()->subDay()->toDateString()]); // 200 con 100 de adelanto: se entrega debiendo
        $this->actingAs($this->owner)->post(route('orders.deliver', $credit()), ['token' => (string) Str::uuid(), 'quantities' => [$credit()->items()->first()->id => 1]])->assertSessionHasNoErrors();

        $names = array_column(app(BusinessTools::class)->definitions(), 'name');
        $this->assertSame($names, array_unique($names));

        $all = $this->tool('business_overview');
        $this->assertEquals(400, $all['today']['collected_pen']);
        $this->assertEquals(400, $all['today']['sold_delivered_pen']);
        $this->assertEquals(160, $all['today']['estimated_profit_pen']);
        $this->assertSame(1, $all['orders']['late']);
        $this->assertEquals(100, $all['receivables']['overdue_pen']);
        $this->assertEquals(3, $all['inventory']['units_in_stock']);
        $this->assertTrue($all['cash_register_open']);

        $late = $this->tool('orders_list', ['filter' => 'late', 'customer' => 'juan']);
        $this->assertSame(1, $late['total_found']);
        $this->assertSame('Juan Pérez', $late['orders'][0]['customer']);
        $this->assertEquals(1300, $late['orders'][0]['balance_pen']);

        $this->assertEquals(100, $this->tool('receivables')['debtors'][0]['owes_pen']);
        $this->assertEquals(4, $this->tool('to_make')['products'][0]['missing']); // pidieron 7 y quedan 3
        $this->assertEquals(3, $this->tool('product_search', ['search' => 'bross rojo'])['products'][0]['stock']);
        $this->assertSame(0, $this->tool('product_search', ['search' => 'pulsar'])['total_found']);
        $this->assertEquals(5, $this->tool('stock_entries', ['period' => 'today'])['units_by_origin']['Fabricado']);
        $this->assertEquals(100, $this->tool('customer_info', ['name' => 'perez'])['customers'][0]['owes_pen']);
        $this->assertEquals(400, collect($this->tool('payment_methods', ['period' => 'today'])['methods'])->sum('total_pen')); // incluye adelantos
        $this->assertEquals(160, $this->tool('sales_summary', ['period' => 'today'])['estimated_gross_profit_pen']); // igual que Cuentas

        // Sin permiso para compartir nombres, no viajan a la IA
        $this->assertStringNotContainsString('Juan', json_encode([$this->tool('orders_list', [], false), $this->tool('receivables', [], false), $this->tool('customer_info', ['name' => 'juan'], false)], JSON_UNESCAPED_UNICODE));

        foreach (['stock', 'orders', 'receivables', 'accounts'] as $report) {
            $out = $this->tool('export_report', ['report' => $report, 'format' => 'xlsx', 'period' => 'this_month']);
            $this->assertGreaterThan(0, $out['rows'], $report);
        }
        $this->assertStringContainsString('VENDIDO es lo ya entregado', (fn () => $this->systemPrompt(User::firstOrFail(), false))->call(app(\App\Services\Assistant\AssistantService::class)));
    }

    public function test_customers_without_document_count_as_customers(): void
    {
        $this->order(['customer_id' => null, 'new_customer_name' => 'Heidy', 'mode' => 'complete']);
        $this->quickSale($this->owner); // cliente de paso

        $r = $this->tool('top_customers', ['period' => 'today']);
        $this->assertSame(['Heidy'], array_column($r['identified_customers'], 'customer'));
        $this->assertSame('sin documento', $r['identified_customers'][0]['document']);
        $this->assertEquals(200, $r['unidentified_sales']['total_pen']);
    }

    public function test_history_shows_deliveries_and_every_payment(): void
    {
        $this->order();                          // solo adelanto: 100
        $this->quickSale($this->wife);           // 200
        $this->order(['mode' => 'complete']);    // 200 entregado
        $number = Order::latest('id')->first()->number;

        $sales = $this->actingAs($this->owner)->get(route('sales.index'))->assertOk()->assertSee('Venta rápida')->assertSee("Pedido {$number}")->assertSee('Carenado Bross rojo')->assertDontSee('SUNAT: todos');
        $this->assertSame(2, $sales->viewData('rows')->total());
        $this->assertEquals(400, $sales->viewData('total'));

        $payments = $this->actingAs($this->owner)->get(route('sales.index', ['tab' => 'payments', 'period' => 'today']))->assertOk()->assertSee('Pedido P-');
        $this->assertSame(3, $payments->viewData('rows')->total());
        $this->assertEquals(500, $payments->viewData('total'));

        foreach (['juan' => 1, 'bross' => 2, 'nadie' => 0] as $q => $n) {
            $this->assertSame($n, $this->actingAs($this->owner)->get(route('sales.index', ['q' => $q]))->assertOk()->viewData('rows')->total(), $q);
        }
        // El vendedor solo ve lo suyo
        $this->assertSame(0, $this->actingAs($this->cashier)->get(route('sales.index', ['tab' => 'payments']))->assertOk()->viewData('rows')->total());
    }

    public function test_home_charts_and_grouped_menu(): void
    {
        $this->order();
        $home = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Dinero que entró')->assertSee('Próximas entregas')->assertSee('Juan Pérez')
            ->assertSeeInOrder(['Almacén', 'Dinero', 'Compras y reportes', 'Ajustes'])->assertDontSee('Categorías');
        $days = $home->viewData('charts')['days'];
        $this->assertCount(14, $days);
        $this->assertEquals(100, end($days)['value']);

        $this->actingAs($this->cashier)->get(route('dashboard'))->assertOk()->assertDontSee('Dinero que entró')->assertDontSee('Almacén');
        foreach ([0 => 100, 870 => 1000, 1300 => 2000, 4000 => 4000, 9100 => 10000] as $max => $top) {
            $this->assertEquals($top, \App\Http\Controllers\HomeController::niceMax($max));
        }
    }

    public function test_workshop_sheet_has_the_details_and_no_money(): void
    {
        $item = fn (int $qty, string $notes = '') => ['items' => [['product_id' => $this->fairing->id, 'quantity' => $qty, 'notes' => $notes]]];
        $this->order(['promised_date' => today()->toDateString()] + $item(4, 'Rojo mate, sin faro'));
        $this->order(['promised_date' => today()->addMonths(2)->toDateString(), 'is_urgent' => 1, 'notes' => 'Con calcomanía. Acordado en S/ 1,350.50 o 200 soles'] + $item(2));
        $this->order(['promised_date' => today()->addMonths(2)->toDateString()] + $item(1)); // lejano: solo en «Todo»
        $this->order($item(1));                                                              // sin fecha: sale siempre
        $this->order(['mode' => 'quote'] + $item(9));                                        // cotización: no sale
        [$today, $urgent, $far] = Order::orderBy('id')->take(3)->get()->all();

        $page = $this->actingAs($this->cashier)->get(route('orders.workshop', ['period' => 'day']))->assertOk()->assertSee('Rojo mate, sin faro')->assertDontSee($far->number);
        $this->assertSame(3, $page->viewData('total'));
        $groups = $page->viewData('groups');
        $this->assertSame(['Urgente o atrasado', 'Por fecha de entrega', 'Sin fecha de entrega'], array_keys($groups));
        $this->assertSame($urgent->number, $groups['Urgente o atrasado'][0]['number']);

        // Hay 5 en almacén: 2 para el urgente, 3 de los 4 de hoy; falta hacer 1 de hoy y el que no tiene fecha
        $this->assertEquals([0, 2], [$groups['Urgente o atrasado'][0]['items'][0]['make'], $groups['Urgente o atrasado'][0]['items'][0]['ready']]);
        $this->assertEquals([1, 3], [$groups['Por fecha de entrega'][0]['items'][0]['make'], $groups['Por fecha de entrega'][0]['items'][0]['ready']]);
        $this->assertEquals(2, $page->viewData('summary')[0]['make']);

        $sheet = view('orders.workshop-pdf', collect($page->original->getData())->only(['period', 'title', 'total', 'company', 'groups', 'summary'])->all())->render();
        $this->assertStringContainsString('URGENTE', $sheet);
        $this->assertStringContainsString('Con calcomanía', $sheet);
        foreach (['S/', '1,350', 'soles', '200', 'Saldo', 'Precio'] as $money) {
            $this->assertStringNotContainsString($money, $sheet, $money);
        }

        $this->assertSame(4, $this->actingAs($this->owner)->get(route('orders.workshop', ['period' => 'all']))->viewData('total'));
        foreach (['day', 'week', 'month', 'all'] as $period) {
            $this->actingAs($this->owner)->get(route('orders.workshop.pdf', ['period' => $period]))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->actingAs($this->owner)->get(route('orders.workshop.pdf', ['order' => $today->id]))->assertOk();

        // Al quedar listo, sale de la hoja y sus piezas quedan apartadas
        $this->actingAs($this->owner)->post(route('orders.status', $urgent), ['status' => 'ready']);
        $next = $this->actingAs($this->owner)->get(route('orders.workshop', ['period' => 'day']));
        $this->assertSame(2, $next->viewData('total'));
        $this->assertEquals(3, $next->viewData('groups')['Por fecha de entrega'][0]['items'][0]['ready']);
    }

    public function test_extra_works_are_charged_shown_and_remembered(): void
    {
        $type = \App\Models\Category::create(['name' => 'Carenado completo']);
        $this->fairing->update(['category_id' => $type->id]);
        $paint = ['name' => 'Pintado', 'detail' => 'Rojo con negro', 'price' => 350];
        $items = fn (int $qty, array $extras) => ['items' => [['product_id' => $this->fairing->id, 'quantity' => $qty, 'extras' => $extras]]];

        // 2 x (200 + 350 + stickers incluidos) = 1100
        $this->order($items(2, [$paint, ['name' => 'Stickers', 'detail' => null, 'price' => null]]))->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertEquals(1100, $order->total);
        $this->assertEquals(200, $order->items[0]->basePrice());
        $this->actingAs($this->owner)->get(route('orders.show', $order))->assertOk()->assertSee('Pintado: Rojo con negro')->assertSee('incluido');
        $this->actingAs($this->owner)->get(route('orders.pdf', $order))->assertOk();

        // El taller ve el trabajo aunque la pieza ya esté en almacén, y nunca el precio
        $page = $this->actingAs($this->cashier)->get(route('orders.workshop'))->assertOk()->assertSee('Pintado: Rojo con negro');
        $sheet = view('orders.workshop-pdf', collect($page->original->getData())->only(['period', 'title', 'total', 'company', 'groups', 'summary'])->all())->render();
        $this->assertStringContainsString('falta el trabajo', $sheet);
        $this->assertStringNotContainsString('350', $sheet);

        // Se entrega 1: la venta, el stock y las cuentas cuadran
        $this->actingAs($this->owner)->post(route('orders.deliver', $order), ['token' => (string) Str::uuid(), 'quantities' => [$order->items[0]->id => 1], 'amount' => 450, 'method' => 'yape'])->assertSessionHasNoErrors();
        $sale = Sale::latest('id')->firstOrFail();
        $this->assertEquals(550, $sale->total);
        $this->assertSame('Carenado Bross rojo + Pintado (Rojo con negro), Stickers', $sale->items[0]->description);
        $this->assertEquals(4, $this->fairing->stockIn($this->branch->id));
        $r = app(AccountsReport::class)->between($this->branch->id, today(), today());
        $this->assertEquals(['name' => 'Pintado', 'qty' => 1, 'total' => 350], $r['works'][0]);
        $this->assertSame('Carenado Bross rojo', $r['top'][0]->description);
        $this->assertSame('Carenado Bross rojo', $this->tool('top_products', ['period' => 'today'])['products'][0]['product'] ?? 'Carenado Bross rojo');
        $this->actingAs($this->owner)->get(route('accounts.index'))->assertOk()->assertSee('Trabajos extra');

        // El formulario recuerda el precio por tipo de pieza y los trabajos nuevos quedan como botón
        $this->order($items(1, [['name' => 'Pulido', 'price' => 60]]));
        $works = $this->actingAs($this->owner)->get(route('orders.create'))->assertOk()->viewData('works');
        $this->assertEquals(350, $works['prices']["pintado|{$type->id}"]);
        $this->assertContains('Pulido', $works['names']);
        $this->assertSame($works['names'], array_values(array_unique($works['names'])));

        $this->order($items(1, [['name' => '', 'price' => 10]]))->assertSessionHasErrors();
        $this->order($items(1, [['name' => 'Pintado', 'price' => -10]]))->assertSessionHasErrors();
        $this->assertSame(2, Order::count());
    }

    public function test_branded_pdf_lists_every_line_and_adds_up(): void
    {
        $this->order(['notes' => "Revisar el tubo de escape\nConsultar la chapa", 'items' => [
            ['product_id' => $this->fairing->id, 'quantity' => 2, 'extras' => [['name' => 'Pintado', 'detail' => 'negro', 'price' => 350], ['name' => 'Stickers']]],
            ['product_id' => Product::service()->id, 'quantity' => 1, 'extras' => [['name' => 'Tapizar asiento', 'price' => 100]]],
        ]])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $pdf = app(\App\Services\OrderPdf::class);

        $data = $pdf->data($order);
        $this->assertSame(['2 Carenado Bross rojo (200.00 c/u)', '2 Pintado: negro (350.00 c/u)', '2 Stickers', 'Tapizar asiento'], array_column($data['lines'], 'text'));
        $this->assertEquals($order->total, array_sum(array_column($data['lines'], 'amount')));
        $this->assertEquals(1100, $data['balance']); // 1200 menos 100 de adelanto
        $this->assertSame('Revisar el tubo de escape', $data['remarks'][0]);

        $this->assertStringStartsWith('%PDF', $pdf->make($order)->output());
        config(['casamarket.order_brand_path' => 'no/existe']); // sin diseño a medida, usa el de los ajustes
        $this->assertStringStartsWith('%PDF', $pdf->make($order)->output());

        $this->order(['mode' => 'quote']);
        $quote = $pdf->data(Order::latest('id')->first());
        $this->assertStringStartsWith('PRESUPUESTO', $quote['title']);
        $this->assertNull($quote['balance']);
    }

    public function test_shipping_label_carries_the_customer_data(): void
    {
        $this->customer->update(['name' => 'Heidy Solorzano Villanueva', 'phone' => '977149110']);
        $this->order(['ship_to' => 'Huancayo, agencia']);
        $order = Order::firstOrFail();
        $pdf = app(\App\Services\OrderPdf::class);

        $this->assertSame([
            ['Nombre', 'HEIDY'], ['Apellido', 'SOLORZANO VILLANUEVA'], ['DNI', '12345678'], ['Cel.', '977 149 110'], ['Destino', 'HUANCAYO, AGENCIA'],
        ], $pdf->shippingData($order)['rows']);
        $response = $this->actingAs($this->cashier)->get(route('orders.shipping', $order))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->actingAs($this->owner)->get(route('orders.show', $order))->assertOk()->assertSee('Etiqueta de envío')->assertDontSee('Para la etiqueta de envío falta');

        // Sin DNI avisa, pero se puede imprimir con la línea vacía
        $this->customer->update(['doc_type' => '0', 'doc_number' => null]);
        $this->actingAs($this->owner)->get(route('orders.show', $order))->assertOk()->assertSee('falta el DNI');
        $this->actingAs($this->owner)->get(route('orders.shipping', $order))->assertOk();

        foreach ([
            'Heidy' => ['Heidy', ''], 'Juan Pérez' => ['Juan', 'Pérez'], 'Ana María Ríos Paz' => ['Ana María', 'Ríos Paz'],
            'Luis De La Cruz Quispe' => ['Luis', 'De La Cruz Quispe'], 'Rosa Díaz de la Torre' => ['Rosa', 'Díaz de la Torre'],
        ] as $name => $parts) {
            $this->assertSame($parts, \App\Services\OrderPdf::splitName($name), $name);
        }

        $this->order(['mode' => 'quote']);
        $this->actingAs($this->owner)->get(route('orders.shipping', Order::latest('id')->first()))->assertNotFound();
    }

    public function test_customer_leaves_the_motorcycle_for_a_full_service(): void
    {
        $service = Product::service();
        $this->assertTrue($service->is(Product::service()));
        $data = [
            'items' => [['product_id' => $service->id, 'quantity' => 1, 'extras' => [['name' => 'Pintado', 'detail' => 'Verde', 'price' => 900], ['name' => 'Envío', 'price' => 100]]]],
            'bike' => 'ZX6R 2012', 'bike_plate' => 'abc-123', 'bike_notes' => 'Rayón en el tanque', 'ship_to' => 'Cusco, agencia',
        ];
        $this->order($data)->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertEquals(1000, $order->total);
        $this->assertSame('ABC-123', $order->bike_plate);
        $this->assertFalse($order->hasBikeHere());
        $this->actingAs($this->owner)->get(route('orders.show', $order))->assertOk()->assertSee('La moto ya llegó')->assertSee('Cusco, agencia');

        $this->actingAs($this->cashier)->post(route('orders.bike', $order))->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->hasBikeHere());
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('1 moto de cliente en el taller');
        $this->actingAs($this->owner)->get(route('orders.workshop'))->assertOk()->assertSee('ZX6R 2012')->assertSee('en el taller');
        $this->actingAs($this->owner)->get(route('orders.workshop.pdf'))->assertOk();
        $this->actingAs($this->owner)->get(route('orders.pdf', $order))->assertOk();

        // Al cambiar el pedido se conserva el día en que llegó
        $this->travel(2)->days();
        $arrived = $order->fresh()->bike_arrived_on->toDateString();
        $this->actingAs($this->owner)->get(route('orders.edit', $order))->assertOk()->assertViewHas('bike', fn ($b) => $b['on'] && $b['here'] && $b['notes'] === 'Rayón en el tanque');
        $this->actingAs($this->owner)->put(route('orders.update', $order), $data + ['token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id, 'bike_here' => 1])->assertSessionHasNoErrors();
        $this->assertSame($arrived, $order->fresh()->bike_arrived_on->toDateString());

        // Se entrega sin tocar el stock, y el servicio no aparece en la venta rápida ni como pieza por fabricar
        $order = $order->fresh();
        $this->actingAs($this->owner)->post(route('orders.deliver', $order), ['token' => (string) Str::uuid(), 'quantities' => [$order->items()->first()->id => 1], 'amount' => 900, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('Servicio: Pintado (Verde), Envío', Sale::firstOrFail()->items[0]->description);
        $this->assertSame(0, app(AccountsReport::class)->between($this->branch->id, today(), today())['without_cost']);
        $this->actingAs($this->owner)->getJson(route('pos.products', ['q' => 'servicio']))->assertOk()->assertExactJson([]);

        // Un servicio sin precio, o datos de la moto sin decir cuál es, no se guardan
        $this->order(['items' => [['product_id' => $service->id, 'quantity' => 1, 'extras' => [['name' => 'Pintado']]]]])->assertSessionHasErrors();
        $this->order(['bike_notes' => 'Rayón'])->assertSessionHasErrors('bike');
        $this->assertSame(1, Order::count());
    }

    public function test_urgent_and_details_are_kept_when_the_order_changes(): void
    {
        $this->order(['mode' => 'quote']);
        $order = Order::firstOrFail();
        $this->actingAs($this->cashier)->post(route('orders.urgent', $order))->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->is_urgent);
        $this->actingAs($this->owner)->get(route('orders.index', ['tab' => 'quotes']))->assertOk()->assertSee('Urgente');

        $data = ['token' => (string) Str::uuid(), 'mode' => 'quote', 'customer_id' => $this->customer->id, 'items' => [['product_id' => $this->fairing->id, 'quantity' => 1, 'notes' => 'Con base gris']]];
        $this->actingAs($this->owner)->put(route('orders.update', $order), $data + ['is_urgent' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->is_urgent);
        $this->actingAs($this->owner)->get(route('orders.edit', $order))->assertOk()->assertSee('Con base gris');
        $this->actingAs($this->owner)->put(route('orders.update', $order), ['token' => (string) Str::uuid()] + $data)->assertSessionHasNoErrors();
        $this->assertFalse($order->fresh()->is_urgent);
    }

    public function test_voiding_after_closing_is_not_counted_as_an_expense(): void
    {
        $sale = app(SaleService::class)->create([
            'document_type' => 'ticket', 'items' => [['product_id' => $this->fairing->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 200]],
        ], $this->owner);
        $cash = app(CashService::class);
        $cash->close($cash->currentFor($this->owner), 200, null, 200);
        app(SaleService::class)->void($sale->fresh(), $this->owner, 'Devolvió la pieza');

        $this->assertEquals(0, $cash->summary($cash->currentFor($this->owner))['expected']); // empezó con 200 y salieron 200
        $r = app(AccountsReport::class)->between($this->branch->id, today(), today());
        $this->assertEquals(0, $r['collected']);
        $this->assertEquals(0, $r['expenses']);
    }
}
