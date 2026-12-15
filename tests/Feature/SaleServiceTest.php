<?php

namespace Tests\Feature;

use App\Enums\SunatStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\SaleException;
use App\Jobs\SendSaleToSunat;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SaleServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $taxed;   // S/ 11.80 con IGV (base 10.00 + IGV 1.80)
    private Product $exempt;  // S/ 800.00 exonerado

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);

        foreach ([['ticket', 'T001'], ['boleta', 'B001'], ['factura', 'F001']] as [$type, $series]) {
            DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => $type, 'series' => $series]);
        }

        $this->user = User::create([
            'branch_id' => $branch->id, 'name' => 'Cajero', 'email' => 'cajero@test.com',
            'password' => 'password', 'role' => 'cashier',
        ]);
        app(CashService::class)->open($this->user, 100);

        $this->taxed = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
        ]);
        $this->exempt = Product::create([
            'code' => 'P2', 'name' => 'Producto exonerado', 'sale_price' => 800.00, 'cost_price' => 500.00, 'igv_affectation' => '20',
        ]);

        $inventory = app(InventoryService::class);
        $inventory->increase($this->taxed, $branch->id, 10, 'purchase', $this->user->id);
        $inventory->increase($this->exempt, $branch->id, 5, 'purchase', $this->user->id);
    }

    private function sale(string $type, array $items, array $payments, ?int $customerId = null): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => $type,
            'customer_id' => $customerId,
            'items' => $items,
            'payments' => $payments,
        ], $this->user);
    }

    private function stockOf(Product $p): float
    {
        return $p->fresh()->stockIn($this->user->branch_id);
    }

    /** Producto que se vende por kilo (KGM), gravado con IGV, con el stock indicado en kg. */
    private function weightProduct(float $stockKg, float $pricePerKg = 4.00): Product
    {
        $product = Product::create([
            'code' => 'KG1', 'name' => 'Papa', 'unit_code' => 'KGM',
            'sale_price' => $pricePerKg, 'cost_price' => 2.00, 'igv_affectation' => '10',
        ]);

        app(InventoryService::class)->increase($product, $this->user->branch_id, $stockKg, 'purchase', $this->user->id);

        return $product;
    }

    public function test_ticket_calculates_igv_and_decrements_stock(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 23.60]]);

        $this->assertSame('T001', $sale->series);
        $this->assertSame(1, $sale->number);
        $this->assertEquals(20.00, $sale->taxable_amount);
        $this->assertEquals(3.60, $sale->igv_amount);
        $this->assertEquals(23.60, $sale->total);
        $this->assertSame(SunatStatus::NotApplicable, $sale->sunat_status);
        $this->assertEquals(8.0, $this->stockOf($this->taxed));
        Queue::assertNothingPushed();
    }

    public function test_boleta_is_queued_for_sunat(): void
    {
        $sale = $this->sale('boleta', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'card', 'amount' => 11.80]]);

        $this->assertSame('B001', $sale->series);
        $this->assertSame(SunatStatus::Pending, $sale->sunat_status);
        Queue::assertPushed(SendSaleToSunat::class, fn ($job) => $job->saleId === $sale->id);
    }

    public function test_correlative_increments_per_series(): void
    {
        $first = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);
        $second = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);

        $this->assertSame([1, 2], [$first->number, $second->number]);
    }

    public function test_change_is_deducted_from_cash_payment(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 50]]);

        $this->assertEquals(11.80, $sale->payments->sum('amount'));
    }

    public function test_insufficient_payment_is_rejected(): void
    {
        $this->expectException(SaleException::class);
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 5]]);
    }

    public function test_change_cannot_come_from_card(): void
    {
        $this->expectException(SaleException::class);
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'card', 'amount' => 20]]);
    }

    public function test_factura_requires_customer_with_ruc(): void
    {
        $this->expectException(SaleException::class);
        $this->sale('factura', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);
    }

    public function test_factura_with_ruc_customer_works(): void
    {
        $customer = Customer::create(['doc_type' => '6', 'doc_number' => '20123456789', 'name' => 'CLIENTE SAC', 'address' => 'Lima']);

        $sale = $this->sale('factura', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]], $customer->id);

        $this->assertSame('F001', $sale->series);
    }

    public function test_boleta_over_700_requires_identified_customer(): void
    {
        $items = [['product_id' => $this->exempt->id, 'quantity' => 1]]; // S/ 800
        $payments = [['method' => 'cash', 'amount' => 800]];

        try {
            $this->sale('boleta', $items, $payments);
            $this->fail('Debió exigir identificar al cliente.');
        } catch (SaleException) {
            $this->assertSame(0, Sale::count());
        }

        $dni = Customer::create(['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'JUAN PEREZ']);
        $sale = $this->sale('boleta', $items, $payments, $dni->id);

        $this->assertEquals(800.00, $sale->exonerated_amount);
        $this->assertEquals(0, $sale->igv_amount);
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        try {
            $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 50]], [['method' => 'cash', 'amount' => 590]]);
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (InsufficientStockException) {
            $this->assertSame(0, Sale::count());
            $this->assertSame(0, DocumentSeries::where('series', 'T001')->value('correlative'));
            $this->assertEquals(10.0, $this->stockOf($this->taxed));
        }
    }

    public function test_cannot_sell_without_open_cash_session(): void
    {
        $cash = app(CashService::class);
        $cash->close($cash->currentFor($this->user), 100);

        $this->expectException(SaleException::class);
        $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);
    }

    public function test_voiding_a_ticket_restores_stock(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 35.40]]);
        $this->assertEquals(7.0, $this->stockOf($this->taxed));

        app(SaleService::class)->void($sale->fresh(), $this->user, 'Error de digitación');

        $this->assertEquals(10.0, $this->stockOf($this->taxed));
        $this->assertSame('voided', $sale->fresh()->status);
    }

    public function test_accepted_document_cannot_be_voided_locally(): void
    {
        $sale = $this->sale('boleta', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);
        $sale->update(['sunat_status' => SunatStatus::Accepted]);

        $this->expectException(SaleException::class);
        app(SaleService::class)->void($sale->fresh(), $this->user, 'Prueba');
    }

    public function test_document_with_sending_error_cannot_be_voided_locally(): void
    {
        $sale = $this->sale('boleta', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 11.80]]);
        $sale->update(['sunat_status' => SunatStatus::Error]);

        try {
            app(SaleService::class)->void($sale->fresh(), $this->user, 'Prueba');
            $this->fail('Se esperaba que la anulación fuera rechazada.');
        } catch (SaleException) {
            $this->assertSame('completed', $sale->fresh()->status);
            $this->assertEquals(9.0, $this->stockOf($this->taxed));
        }
    }

    public function test_voiding_twice_with_stale_data_restores_stock_only_once(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 35.40]]);
        $first = $sale->fresh();
        $second = $sale->fresh();

        app(SaleService::class)->void($first, $this->user, 'Prueba');
        try {
            app(SaleService::class)->void($second, $this->user, 'Prueba');
            $this->fail('Se esperaba que la segunda anulación fuera rechazada.');
        } catch (SaleException) {
            $this->assertEquals(10.0, $this->stockOf($this->taxed));
        }
    }

    // ---- Caja: anulaciones y cierres ----

    /** Vende en efectivo S/ 35.40 y cierra la caja cuadrada. */
    private function soldInClosedCash(): Sale
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 40]]);
        $cash = app(CashService::class);
        $cash->close($cash->currentFor($this->user), 135.40);

        return $sale->fresh();
    }

    public function test_voiding_a_cash_sale_of_the_open_session_does_not_add_an_expense(): void
    {
        $cash = app(CashService::class);
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 40]]);
        app(SaleService::class)->void($sale->fresh(), $this->user, 'Prueba');

        $summary = $cash->summary($cash->currentFor($this->user));
        $this->assertEquals(0, $summary['expense']);
        $this->assertEquals(100.0, $summary['expected']);
    }

    public function test_voiding_a_cash_sale_of_a_closed_session_is_an_expense_of_the_open_one(): void
    {
        $sale = $this->soldInClosedCash();
        $cash = app(CashService::class);
        $today = $cash->open($this->user, 100);

        app(SaleService::class)->void($sale, $this->user, 'Prueba');

        $this->assertEquals(64.60, $cash->summary($today)['expected']);   // 100 − 35.40 (sin contar el vuelto)
        $this->assertStringContainsString($sale->full_number, $today->movements()->first()->concept);
        $this->assertEquals(135.40, $sale->cashSession->expected_amount); // el cierre anterior no cambia
        $this->assertEquals(0, $sale->cashSession->difference);
        $user = $this->user->fresh();
        $user->markEmailAsVerified();
        $this->actingAs($user)->get(route('cash.index'))->assertOk()->assertSee('Devolución por anulación');
    }

    public function test_cash_refund_without_an_open_session(): void
    {
        $sale = $this->soldInClosedCash();

        try {
            app(SaleService::class)->void($sale, $this->user, 'Prueba');
            $this->fail('Se esperaba que pidiera abrir la caja.');
        } catch (SaleException) {
            $this->assertSame('completed', $sale->fresh()->status);
            $this->assertEquals(7.0, $this->stockOf($this->taxed));
        }

        // Una baja o nota que SUNAT ya aceptó se aplica igual y queda indicado
        app(SaleService::class)->applyVoid($sale, $this->user->id, 'Nota de crédito');
        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertStringContainsString('sin caja abierta', $sale->fresh()->void_reason);
    }

    public function test_voiding_a_card_sale_does_not_need_an_open_session(): void
    {
        $sale = $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1]], [['method' => 'card', 'amount' => 11.80]]);
        $cash = app(CashService::class);
        $cash->close($cash->currentFor($this->user), 100);

        app(SaleService::class)->void($sale->fresh(), $this->user, 'Prueba');

        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertSame(0, \App\Models\CashMovement::count());
    }

    public function test_closing_twice_keeps_the_first_count(): void
    {
        $cash = app(CashService::class);
        $first = $cash->currentFor($this->user);
        $second = $cash->currentFor($this->user); // otra pestaña, con datos antiguos

        $cash->close($first, 100);
        try {
            $cash->close($second, 50);
            $this->fail('Se esperaba que el segundo cierre fuera rechazado.');
        } catch (SaleException) {
            $this->assertEquals(100, $second->fresh()->closing_amount);
        }

        try {
            $cash->addMovement($second, 'income', 10, 'Tarde');
            $this->fail('Se esperaba que el movimiento fuera rechazado.');
        } catch (SaleException) {
            $this->assertSame(0, $second->movements()->count());
        }
    }

    // ---- Venta por peso (kilogramos) ----

    public function test_weight_sale_keeps_decimals_and_decrements_exact_stock(): void
    {
        $papa = $this->weightProduct(10.000, 4.00);

        // 0.350 kg a S/ 4.00 el kilo = S/ 1.40 (base 1.19 + IGV 0.21)
        $sale = $this->sale('ticket', [['product_id' => $papa->id, 'quantity' => 0.350]], [['method' => 'cash', 'amount' => 5]]);

        $item = $sale->items->first();
        $this->assertSame('KGM', $item->unit_code);
        $this->assertEquals(0.350, $item->quantity);
        $this->assertEquals(1.40, $sale->total);
        $this->assertEquals(1.19, $sale->taxable_amount);
        $this->assertEquals(0.21, $sale->igv_amount);
        $this->assertEquals(3.60, $sale->change_amount);
        $this->assertEquals(9.650, $this->stockOf($papa));
    }

    public function test_fractional_quantity_is_rejected_for_unit_products(): void
    {
        try {
            $this->sale('ticket', [['product_id' => $this->taxed->id, 'quantity' => 1.5]], [['method' => 'cash', 'amount' => 20]]);
            $this->fail('Un producto por unidad no debe aceptar decimales.');
        } catch (SaleException $e) {
            $this->assertStringContainsString('número entero', $e->getMessage());
            $this->assertSame(0, Sale::count());
            $this->assertEquals(10.0, $this->stockOf($this->taxed));
        }
    }

    public function test_zero_or_negative_quantity_is_rejected(): void
    {
        $papa = $this->weightProduct(10.000);

        foreach ([0, -1, -0.350] as $quantity) {
            try {
                $this->sale('ticket', [['product_id' => $papa->id, 'quantity' => $quantity]], [['method' => 'cash', 'amount' => 10]]);
                $this->fail("La cantidad {$quantity} debió rechazarse.");
            } catch (SaleException) {
                $this->assertSame(0, Sale::count());
            }
        }

        $this->assertEquals(10.000, $this->stockOf($papa));
    }

    public function test_weight_sale_with_insufficient_stock_rolls_back(): void
    {
        $papa = $this->weightProduct(1.000, 4.00);

        try {
            $this->sale('ticket', [['product_id' => $papa->id, 'quantity' => 1.500]], [['method' => 'cash', 'amount' => 6]]);
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (InsufficientStockException) {
            $this->assertSame(0, Sale::count());
            $this->assertEquals(1.000, $this->stockOf($papa));
        }
    }

    public function test_voiding_a_weight_sale_restores_exact_stock(): void
    {
        $papa = $this->weightProduct(10.000, 4.00);

        $sale = $this->sale('ticket', [['product_id' => $papa->id, 'quantity' => 0.357]], [['method' => 'cash', 'amount' => 2]]);
        $this->assertEquals(9.643, $this->stockOf($papa));

        app(SaleService::class)->void($sale->fresh(), $this->user, 'Error de digitación');

        $this->assertEquals(10.000, $this->stockOf($papa));
        $this->assertSame('voided', $sale->fresh()->status);
    }
}