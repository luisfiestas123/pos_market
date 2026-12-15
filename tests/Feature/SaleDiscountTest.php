<?php

namespace Tests\Feature;

use App\Exceptions\SaleException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use App\Services\SunatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\TestCase;

class SaleDiscountTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $user;
    private Product $taxed;   // S/ 11.80 con IGV
    private Product $exempt;  // S/ 800.00 exonerado

    protected function setUp(): void
    {
        parent::setUp();
        config(['casamarket.cashier_max_discount_percent' => null]); // no depender del .env
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);

        foreach ([['ticket', 'T001'], ['boleta', 'B001'], ['factura', 'F001']] as [$type, $series]) {
            DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => $type, 'series' => $series]);
        }

        $this->user = $this->makeUser('cashier', 'cajero@test.com');
        app(CashService::class)->open($this->user, 100);

        $this->taxed = Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10']);
        $this->exempt = Product::create(['code' => 'P2', 'name' => 'Producto exonerado', 'sale_price' => 800.00, 'cost_price' => 500.00, 'igv_affectation' => '20']);

        $inventory = app(InventoryService::class);
        $inventory->increase($this->taxed, $this->branch->id, 20, 'purchase', $this->user->id);
        $inventory->increase($this->exempt, $this->branch->id, 5, 'purchase', $this->user->id);
    }

    private function makeUser(string $role, string $email): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => $email,
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function sale(string $type, array $items, array $payments, array $extra = []): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => $type, 'customer_id' => null, 'items' => $items, 'payments' => $payments,
        ] + $extra, $this->user);
    }

    public function test_percent_discount_reduces_base_igv_and_total(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 21.24]],
            ['discount_type' => 'percent', 'discount_value' => 10]);

        $this->assertEquals(2.36, $sale->discount_amount);
        $this->assertSame('percent', $sale->discount_type);
        $this->assertEquals(18.00, $sale->taxable_amount);
        $this->assertEquals(3.24, $sale->igv_amount);
        $this->assertEquals(21.24, $sale->total);

        $item = $sale->items->first();
        $this->assertEquals(2.00, $item->discount);        // descuento sin IGV (el que va a SUNAT)
        $this->assertEquals(18.00, $item->taxable_base);
        $this->assertEquals(21.24, $item->total);
    }

    public function test_amount_discount_is_split_across_mixed_affectations(): void
    {
        $sale = $this->sale('ticket',
            [['product_id' => $this->taxed->id, 'quantity' => 1], ['product_id' => $this->exempt->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 730.62]],
            ['discount_type' => 'amount', 'discount_value' => 81.18]);

        $this->assertEquals(81.18, $sale->discount_amount);
        $this->assertEquals(730.62, $sale->total);
        $this->assertEquals(9.00, $sale->taxable_amount);
        $this->assertEquals(720.00, $sale->exonerated_amount);
        $this->assertEquals(1.62, $sale->igv_amount);
    }

    public function test_lines_always_add_up_to_the_sale_total_and_discount(): void
    {
        $sale = $this->sale('ticket',
            [['product_id' => $this->taxed->id, 'quantity' => 3], ['product_id' => $this->exempt->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 900]],
            ['discount_type' => 'amount', 'discount_value' => 7.77]);

        $this->assertEqualsWithDelta($sale->total, round((float) $sale->items->sum('total'), 2), 0.001);
        $this->assertEqualsWithDelta(
            $sale->total,
            round((float) $sale->taxable_amount + (float) $sale->exonerated_amount + (float) $sale->igv_amount, 2),
            0.001
        );
        $this->assertEquals(7.77, $sale->discount_amount);
        $this->assertEquals($sale->discount_amount + $sale->total, $sale->subtotal_before_discount);
    }

    public function test_reason_is_optional_and_saved_when_given(): void
    {
        $a = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 20]],
            ['discount_type' => 'amount', 'discount_value' => 1]);
        $this->assertNull($a->discount_reason);

        $b = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 20]],
            ['discount_type' => 'amount', 'discount_value' => 1, 'discount_reason' => '  Cliente frecuente ']);
        $this->assertSame('Cliente frecuente', $b->discount_reason);
    }

    public function test_sale_without_discount_is_unchanged(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 23.60]]);

        $this->assertEquals(0, $sale->discount_amount);
        $this->assertNull($sale->discount_type);
        $this->assertEquals(23.60, $sale->total);
        $this->assertEquals(0, $sale->items->first()->discount);
    }

    public function test_discount_must_be_less_than_the_total(): void
    {
        $this->expectException(SaleException::class);
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 20]],
            ['discount_type' => 'amount', 'discount_value' => 11.80]);
    }

    public function test_percent_of_100_is_rejected(): void
    {
        $this->expectException(SaleException::class);
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 20]],
            ['discount_type' => 'percent', 'discount_value' => 100]);
    }

    public function test_rejected_discount_leaves_no_sale_or_stock_change(): void
    {
        try {
            $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 20]],
                ['discount_type' => 'amount', 'discount_value' => 50]);
        } catch (SaleException) {
        }

        $this->assertSame(0, Sale::count());
        $this->assertEquals(20.0, $this->taxed->fresh()->stockIn($this->branch->id));
    }

    public function test_payment_is_checked_against_the_discounted_total(): void
    {
        $this->expectException(SaleException::class);
        // total con descuento = 21.24; pagar 21.00 no alcanza
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 21.00]],
            ['discount_type' => 'percent', 'discount_value' => 10]);
    }

    public function test_boleta_threshold_uses_the_discounted_total(): void
    {
        // 800 sin descuento exigiría identificar al cliente; con S/ 200 de descuento son S/ 600
        $sale = $this->sale('boleta', [['product_id' => $this->exempt->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 600]],
            ['discount_type' => 'amount', 'discount_value' => 200]);

        $this->assertEquals(600.00, $sale->total);
    }

    public function test_voiding_a_discounted_sale_restores_stock(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 40]],
            ['discount_type' => 'percent', 'discount_value' => 5]);
        $this->assertEquals(17.0, $this->taxed->fresh()->stockIn($this->branch->id));

        app(SaleService::class)->void($sale, $this->user, 'prueba');
        $this->assertEquals(20.0, $this->taxed->fresh()->stockIn($this->branch->id));
    }

    public function test_sunat_invoice_carries_line_discount_code_00(): void
    {
        $sale = $this->sale('boleta', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 21.24]],
            ['discount_type' => 'percent', 'discount_value' => 10]);
        $sale->load('items.product', 'customer', 'branch.company');

        $m = new ReflectionMethod(SunatService::class, 'buildInvoice');
        $m->setAccessible(true);
        $invoice = $m->invoke(app(SunatService::class), $sale, $sale->branch->company);

        $detail = $invoice->getDetails()[0];
        $charge = $detail->getDescuentos()[0];

        $this->assertSame('00', $charge->getCodTipo());
        $this->assertEquals(20.00, $charge->getMontoBase());
        $this->assertEquals(2.00, $charge->getMonto());
        $this->assertEquals(0.1, $charge->getFactor());
        $this->assertEquals(18.00, $detail->getMtoValorVenta());
        $this->assertEquals(21.24, $invoice->getMtoImpVenta());
        $this->assertEquals(18.00, $invoice->getMtoOperGravadas());
    }

    public function test_cashier_can_apply_a_discount_through_the_pos_endpoint(): void
    {
        $cashier = $this->makeUser('cashier', 'otro@test.com');
        app(CashService::class)->open($cashier, 50);

        $res = $this->actingAs($cashier)->postJson(route('sales.store'), [
            'document_type' => 'ticket',
            'items' => [['product_id' => $this->taxed->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 21.24]],
            'discount_type' => 'percent', 'discount_value' => 10,
        ]);

        $res->assertCreated();
        $sale = Sale::latest('id')->first();
        $this->assertEquals(2.36, $sale->discount_amount);
        $this->assertSame($cashier->id, $sale->user_id); // queda registrado quién la hizo
    }

    public function test_cashier_discount_cannot_exceed_the_configured_limit(): void
    {
        config(['casamarket.cashier_max_discount_percent' => 10]);
        $items = [['product_id' => $this->taxed->id, 'quantity' => 2]];
        $pay = [['method' => 'cash', 'amount' => 30]];

        // Justo en el tope se acepta
        $this->assertEquals(2.36, $this->sale('ticket', $items, $pay, ['discount_type' => 'percent', 'discount_value' => 10])->discount_amount);

        // También se controla cuando el descuento se escribe en soles
        $this->expectException(SaleException::class);
        $this->sale('ticket', $items, $pay, ['discount_type' => 'amount', 'discount_value' => 3]);
    }

    public function test_manager_has_no_discount_limit(): void
    {
        config(['casamarket.cashier_max_discount_percent' => 10]);
        $this->user = $this->makeUser('manager', 'encargado@test.com');
        app(CashService::class)->open($this->user, 50);

        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 30]],
            ['discount_type' => 'percent', 'discount_value' => 50]);

        $this->assertEquals(11.80, $sale->discount_amount);
    }

    public function test_endpoint_rejects_invalid_discount_type(): void
    {
        $cashier = $this->makeUser('cashier', 'otro@test.com');
        app(CashService::class)->open($cashier, 50);

        $this->actingAs($cashier)->postJson(route('sales.store'), [
            'document_type' => 'ticket',
            'items' => [['product_id' => $this->taxed->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20]],
            'discount_type' => 'raro', 'discount_value' => 1,
        ])->assertStatus(422);
    }
}