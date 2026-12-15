<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\SunatVoidRequest;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use App\Services\SunatService;
use App\Services\SunatVoidService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VoidSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_boleta_void_summary_carries_the_igv_rate_on_the_line(): void
    {
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'boleta', 'series' => 'B001']);

        $user = User::create([
            'branch_id' => $branch->id, 'name' => 'Cajero', 'email' => 'c@test.com',
            'password' => 'password', 'role' => 'cashier', 'is_active' => true,
        ]);
        app(CashService::class)->open($user, 100);

        $product = Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10']);
        app(InventoryService::class)->increase($product, $branch->id, 10, 'purchase', $user->id);

        $sale = app(SaleService::class)->create([
            'document_type' => 'boleta', 'customer_id' => null,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 21.24]],
            'discount_type' => 'percent', 'discount_value' => 10,
        ], $user);
        $sale->load('branch.company', 'customer');

        $req = SunatVoidRequest::create([
            'sale_id' => $sale->id, 'user_id' => $user->id, 'kind' => 'summary',
            'identifier' => 'RC-'.today()->format('Ymd').'-1', 'send_date' => today(), 'correlative' => 1, 'reason' => 'prueba',
        ]);

        $emitter = app(SunatService::class)->buildEmitter($company, $branch->code);
        $summary = app(SunatVoidService::class)->buildSummary($sale, $req, $emitter);

        $detail = $summary->getDetails()[0];
        $this->assertSame('3', $detail->getEstado());
        $this->assertEquals(18.0, $detail->getPorcentajeIgv());   // sin esto SUNAT rechaza con el error 2992
        $this->assertEquals(21.24, $detail->getTotal());
        $this->assertEquals(18.00, $detail->getMtoOperGravadas());
        $this->assertEquals(3.24, $detail->getMtoIGV());
    }
}