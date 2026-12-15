<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private User $cashier;
    private Product $fairing;  // S/ 260, por mayor S/ 220, stock 2
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['casamarket.orders_enabled' => true, 'casamarket.production_enabled' => true]);

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');
        $this->fairing = Product::create([
            'code' => 'BROSS-ROJ', 'name' => 'Carenado Bross rojo', 'sale_price' => 260, 'wholesale_price' => 220, 'cost_price' => 120, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->fairing, $this->branch->id, 2, 'production', $this->admin->id);
        $this->customer = Customer::create(['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'Juan Pérez', 'phone' => '987654321']);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com", 'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();
        app(CashService::class)->open($user, 0);

        return $user;
    }

    private function submit(string $route, $params, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->admin)->post(route($route, $params), $data + ['token' => (string) Str::uuid()]);
    }

    private function order(array $over = [], int $qty = 3, ?User $user = null): Order
    {
        $this->submit('orders.store', [], $over + [
            'mode' => 'confirm', 'customer_id' => $this->customer->id, 'items' => [['product_id' => $this->fairing->id, 'quantity' => $qty]],
            'advance' => 300, 'advance_method' => 'cash',
        ], $user)->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    private function cash(?User $user = null): array
    {
        $service = app(CashService::class);

        return $service->summary($service->currentFor($user ?? $this->admin));
    }

    private function deliver(Order $order, float $qty, array $data = [], ?User $user = null): TestResponse
    {
        return $this->submit('orders.deliver', $order, $data + ['quantities' => [$order->items()->first()->id => $qty]], $user);
    }

    public function test_quote_does_not_owe_anything_until_confirmed(): void
    {
        $order = $this->order(['mode' => 'quote', 'customer_id' => null, 'new_customer_name' => 'Cliente WhatsApp', 'new_customer_phone' => '999888777']);

        $this->assertSame('quote', $order->status);
        $this->assertEquals(0, $order->balance());
        $this->assertSame(0, OrderPayment::count());   // una cotización no recibe adelanto
        $this->assertStringContainsString('wa.me/51999888777', $order->whatsappUrl());
        $this->submit('orders.pay', $order, ['amount' => 10, 'method' => 'cash'])->assertSessionHasErrors();

        $this->submit('orders.confirm', $order)->assertSessionHasNoErrors();
        $this->assertEquals(780, $order->fresh()->balance());
    }

    public function test_advance_enters_the_cash_box_and_does_not_move_stock(): void
    {
        $order = $this->order();

        $this->assertEquals(780, $order->total);
        $this->assertEquals(480, $order->balance());
        $this->assertEquals(300, $this->cash()['order_cash']);
        $this->assertEquals(300, $this->cash()['expected']);
        $this->assertEquals(2, $this->fairing->stockIn($this->branch->id));
        $this->assertSame(0, Sale::count());

        $this->submit('orders.pay', $order, ['amount' => 100, 'method' => 'yape'])->assertSessionHasNoErrors();
        $this->submit('orders.pay', $order, ['amount' => 381, 'method' => 'yape'])->assertSessionHasErrors(); // más que el saldo
        $this->assertEquals(380, $order->fresh()->balance());
        $this->assertEquals(300, $this->cash()['expected']);       // Yape no suma al efectivo
        $this->actingAs($this->admin)->get(route('cash.index'))->assertOk()->assertSee('Adelantos y abonos en efectivo');
    }

    public function test_double_tap_registers_a_payment_once(): void
    {
        $order = $this->order();
        $data = ['amount' => 50, 'method' => 'cash', 'token' => (string) Str::uuid()];
        $this->submit('orders.pay', $order, $data);
        $this->submit('orders.pay', $order, $data);

        $this->assertEquals(350, $order->fresh()->paid_amount);
    }

    public function test_partial_delivery_then_the_rest(): void
    {
        $order = $this->order();

        $this->deliver($order, 1)->assertSessionHasNoErrors();      // S/ 260 entregado, S/ 300 pagado: no es crédito
        $order->refresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertEquals(1, $this->fairing->stockIn($this->branch->id));

        $this->deliver($order, 2, ['amount' => 480, 'method' => 'cash'])->assertSessionHasErrors(); // solo queda 1 en stock
        $this->assertEquals(300, $order->fresh()->paid_amount);      // y tampoco se cobró
        app(InventoryService::class)->increase($this->fairing, $this->branch->id, 1, 'production', $this->admin->id);
        $this->deliver($order, 2, ['amount' => 480, 'method' => 'cash'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertEquals(0, $order->balance());
        $this->assertEquals(0, $this->fairing->stockIn($this->branch->id));
        $this->assertEquals(780, Sale::sum('total'));
        $this->assertEquals(780, $this->cash()['expected']);         // cada sol entra una sola vez
        $this->deliver($order, 1)->assertSessionHasErrors();
        $this->actingAs($this->admin)->get(route('sales.show', Sale::first()))->assertOk()->assertSee($order->number);
        $this->actingAs($this->admin)->get(route('sales.pdf', Sale::first()))->assertOk();
    }

    public function test_credit_needs_a_due_date_and_a_manager(): void
    {
        $order = $this->order([], 2);                                // S/ 520, pagó 300

        $this->deliver($order, 2)->assertSessionHasErrors();
        $this->deliver($order, 2, ['payment_due_date' => '2030-01-31'], $this->cashier)->assertSessionHasErrors();
        $this->assertEquals(2, $this->fairing->stockIn($this->branch->id));

        $this->deliver($order, 2, ['payment_due_date' => '2020-01-31'])->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->isOverdue());
        $this->actingAs($this->admin)->get(route('orders.index', ['tab' => 'receivable']))->assertOk()
            ->assertSee('Juan Pérez')->assertSee('220.00')->assertSee('Venció el 31/01/2020');

        $this->submit('orders.pay', $order, ['amount' => 220, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('orders.index', ['tab' => 'receivable']))->assertSee('Nadie te debe');
    }

    public function test_cancelling_keeps_the_advance_and_can_charge_the_rest(): void
    {
        $charged = $this->order();
        $this->submit('orders.cancel', $charged, ['reason' => 'Ya no lo quiere', 'charge_balance' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(480, $charged->fresh()->balance());
        $this->actingAs($this->admin)->get(route('orders.index', ['tab' => 'receivable']))->assertSee('Juan Pérez');

        $forgiven = $this->order();
        $this->submit('orders.cancel', $forgiven, ['reason' => 'Acuerdo', 'charge_balance' => 0])->assertSessionHasNoErrors();
        $this->assertEquals(0, $forgiven->fresh()->balance());
        $this->assertEquals(300, $forgiven->fresh()->paid_amount);
        $this->assertEquals(600, $this->cash()['expected']);         // los dos adelantos siguen en caja

        $this->submit('orders.cancel', $this->order(), ['reason' => 'x', 'charge_balance' => 0], $this->cashier)->assertForbidden();
    }

    public function test_voiding_a_payment_returns_the_cash(): void
    {
        $order = $this->order();
        $payment = $order->payments()->firstOrFail();

        // La caja donde entró ya se cerró: sale como egreso de la actual
        $cash = app(CashService::class);
        $cash->close($cash->currentFor($this->admin), 300);
        $cash->close($cash->currentFor($this->cashier), 0);
        $this->submit('orders.payments.void', [$order, $payment], ['reason' => 'Error'])->assertSessionHasErrors();
        $cash->open($this->admin, 500);
        $this->submit('orders.payments.void', [$order, $payment], ['reason' => 'Error'])->assertSessionHasNoErrors();
        $this->submit('orders.payments.void', [$order, $payment], ['reason' => 'Otra vez'])->assertSessionHasErrors();

        $this->assertEquals(200, $this->cash()['expected']);
        $this->assertEquals(780, $order->fresh()->balance());
    }

    public function test_voiding_a_delivery_puts_it_back_in_the_order(): void
    {
        $order = $this->order(['advance' => 520], 2);
        $this->deliver($order, 2)->assertSessionHasNoErrors();
        $this->assertSame('delivered', $order->fresh()->status);

        app(SaleService::class)->void(Sale::firstOrFail(), $this->admin, 'Se entregó por error');

        $order->refresh();
        $this->assertSame('ready', $order->status);
        $this->assertEquals(2, $order->items()->first()->pending());
        $this->assertEquals(2, $this->fairing->stockIn($this->branch->id));
        $this->assertEquals(520, $order->paid_amount);               // el dinero sigue a favor del cliente
    }

    public function test_agreed_price_survives_product_changes(): void
    {
        $this->customer->update(['is_wholesale' => true]);
        $order = $this->order(['advance' => 0], 2);
        $this->assertEquals(440, $order->total);                     // por mayor

        $this->fairing->update(['sale_price' => 400, 'wholesale_price' => 350, 'name' => 'Otro nombre']);
        $this->deliver($order, 2, ['amount' => 440, 'method' => 'cash'])->assertSessionHasNoErrors();

        $item = Sale::firstOrFail()->items->first();
        $this->assertEquals(220, $item->unit_price);
        $this->assertSame('wholesale', $item->price_type);
        $this->assertSame('Carenado Bross rojo', $item->description);
    }

    public function test_edit_rules(): void
    {
        $order = $this->order();
        $data = fn (int $qty, ?float $price = null) => [
            'token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id,
            'items' => [array_filter(['product_id' => $this->fairing->id, 'quantity' => $qty, 'unit_price' => $price])],
        ];
        $put = fn (array $d, ?User $u = null) => $this->actingAs($u ?? $this->admin)->put(route('orders.update', $order), $d);

        $put($data(1))->assertSessionHasErrors();                    // S/ 260 es menos que lo pagado (300)
        $put($data(2, 250))->assertSessionHasNoErrors();
        $this->assertEquals(500, $order->fresh()->total);
        $this->assertEquals(200, $order->fresh()->balance());
        $put($data(2), $this->cashier)->assertForbidden();

        $this->submit('orders.store', [], ['items' => [['product_id' => $this->fairing->id, 'quantity' => 1, 'unit_price' => 1]]] + $data(1), $this->cashier)->assertSessionHasErrors();
        $this->deliver($order->fresh(), 1);
        $put($data(3))->assertSessionHasErrors();                    // ya se entregó una parte
    }

    public function test_to_make_list_subtracts_stock(): void
    {
        $this->order();                                              // 3 pedidos, 2 en stock
        $rows = $this->actingAs($this->admin)->get(route('orders.to-make'))->assertOk()->viewData('rows');

        $this->assertCount(1, $rows);
        $this->assertEquals(1, $rows[0]->missing);
    }

    public function test_screens_open_and_respect_branch_role_and_setting(): void
    {
        $order = $this->order([], 3, $this->cashier);
        foreach ([['orders.index', []], ['orders.create', []], ['orders.show', $order], ['orders.pdf', $order]] as [$route, $p]) {
            $this->actingAs($this->cashier)->get(route($route, $p))->assertOk();
        }
        foreach (['quotes', 'receivable', 'closed'] as $tab) {
            $this->actingAs($this->admin)->get(route('orders.index', ['tab' => $tab, 'q' => 'Juan']))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('orders.edit', $order))->assertOk();
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee('Pedidos');

        $order->update(['branch_id' => Branch::create(['company_id' => $this->branch->company_id, 'code' => '0001', 'name' => 'Otra'])->id]);
        $this->actingAs($this->admin)->get(route('orders.show', $order))->assertNotFound();

        config(['casamarket.orders_enabled' => false]);
        $this->actingAs($this->admin)->get(route('orders.index'))->assertNotFound();
    }
}
