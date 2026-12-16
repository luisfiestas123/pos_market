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
