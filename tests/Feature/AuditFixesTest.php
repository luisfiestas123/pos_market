<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\CashService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Correcciones de la auditoría: clientes eliminados y compras entre sucursales. */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $other;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->other = Branch::create(['company_id' => $company->id, 'code' => '0001', 'name' => 'Otra']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'boleta', 'series' => 'B001']);
        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7, 'igv_affectation' => '10',
        ]);
    }

    private function user(string $role, ?Branch $branch = null): User
    {
        $user = User::create([
            'branch_id' => ($branch ?? $this->branch)->id, 'name' => ucfirst($role), 'email' => uniqid().'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function customer(): Customer
    {
        return Customer::create(['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'ANA PEREZ']);
    }

    private function purchase(User $user): Purchase
    {
        return app(PurchaseService::class)->register([
            'purchase_date' => today()->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 5, 'unit_cost' => 7]],
        ], $user);
    }

    public function test_cashier_cannot_delete_customers_but_manager_can(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->user('cashier'))->delete(route('customers.destroy', $customer))->assertForbidden();
        $this->assertNotSoftDeleted($customer);

        $this->actingAs($this->user('manager'))->delete(route('customers.destroy', $customer))->assertRedirect();
        $this->assertSoftDeleted($customer);
    }

    public function test_generic_customer_cannot_be_deleted(): void
    {
        $generic = Customer::create(['doc_type' => '0', 'doc_number' => null, 'name' => 'CLIENTES VARIOS']);

        $this->actingAs($this->user('admin'))->delete(route('customers.destroy', $generic));

        $this->assertNotSoftDeleted($generic);
    }

    public function test_receipt_still_works_after_deleting_the_customer(): void
    {
        $admin = $this->user('admin');
        app(CashService::class)->open($admin, 0);
        $this->purchase($admin);
        $customer = $this->customer();
        $sale = app(SaleService::class)->create([
            'document_type' => 'boleta', 'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ], $admin);

        $customer->delete();

        $this->assertSame('ANA PEREZ', $sale->fresh()->customer->name);
        $this->actingAs($admin)->get(route('sales.pdf', $sale))->assertOk();
    }

    public function test_registering_a_deleted_customer_again_restores_it(): void
    {
        $customer = $this->customer();
        $customer->delete();

        $this->actingAs($this->user('cashier'))->post(route('customers.store'), [
            'doc_type' => '1', 'doc_number' => '12345678', 'name' => 'ANA PEREZ RUIZ', 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Customer::withTrashed()->count());
        $this->assertSame('ANA PEREZ RUIZ', $customer->fresh()->name);
        $this->assertNotSoftDeleted($customer);
    }

    public function test_purchases_of_another_branch_are_not_accessible(): void
    {
        $purchase = $this->purchase($this->user('manager'));
        $outsider = $this->user('manager', $this->other);

        $this->actingAs($outsider)->get(route('purchases.show', $purchase))->assertNotFound();
        $this->actingAs($outsider)->post(route('purchases.void', $purchase))->assertNotFound();
        $this->assertNotSame('voided', $purchase->fresh()->status);
    }

    public function test_purchase_voided_twice_with_stale_data_reverts_stock_once(): void
    {
        $manager = $this->user('manager');
        $this->purchase($manager);
        $purchase = $this->purchase($manager); // quedan 10 en stock
        $first = $purchase->fresh();
        $second = $purchase->fresh();

        app(PurchaseService::class)->void($first, $manager);
        try {
            app(PurchaseService::class)->void($second, $manager);
            $this->fail('Se esperaba que la segunda anulación fuera rechazada.');
        } catch (RuntimeException) {
            $this->assertEquals(5.0, $this->product->stockIn($this->branch->id));
        }
    }

    public function test_confusing_series_are_refused(): void
    {
        $admin = $this->user('admin');
        $create = fn (string $type, string $series) => $this->actingAs($admin)
            ->post(route('series.store'), ['document_type' => $type, 'series' => $series]);

        $create('factura', 'FC01')->assertSessionHasErrors('series');
        $create('boleta', 'BC01')->assertSessionHasErrors('series');
        $create('nota_credito', 'BCO1')->assertSessionHasErrors('series'); // letra O

        $create('factura', 'F002')->assertSessionHasNoErrors();
        $create('nota_credito', 'BC01')->assertSessionHasNoErrors();
    }

    public function test_only_admin_or_user_with_history_cannot_delete_their_account(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertNotNull($admin->fresh());

        $cashier = $this->user('cashier');
        app(CashService::class)->open($cashier, 0);
        $this->actingAs($cashier)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertNotNull($cashier->fresh());
    }

    public function test_product_without_price_cannot_be_sold_or_activated(): void
    {
        $admin = $this->user('admin');
        app(CashService::class)->open($admin, 0);
        $this->product->update(['sale_price' => 0, 'track_stock' => false]);

        $this->actingAs($admin)->postJson(route('sales.store'), [
            'document_type' => 'boleta', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1]],
        ])->assertStatus(422);

        $data = ['code' => 'P2', 'name' => 'Nuevo', 'unit_code' => 'NIU', 'igv_affectation' => '10', 'cost_price' => 0, 'sale_price' => 0];
        $this->actingAs($admin)->post(route('products.store'), $data + ['is_active' => 1])->assertSessionHasErrors('sale_price');
        $this->actingAs($admin)->post(route('products.store'), $data)->assertSessionHasNoErrors();
    }
}
