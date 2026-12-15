<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\BusinessTools;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DiscountReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $jorge;
    private User $maria;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'ticket', 'series' => 'T001']);

        $this->admin = $this->makeUser($branch, 'Dueño', 'admin');
        $this->jorge = $this->makeUser($branch, 'Jorge', 'cashier');
        $this->maria = $this->makeUser($branch, 'María', 'cashier');
        app(CashService::class)->open($this->jorge, 100);
        app(CashService::class)->open($this->maria, 100);

        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa & Cía', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->product, $branch->id, 20, 'purchase', $this->admin->id);
    }

    /** Usuario activo y con correo verificado (las rutas exigen ambas cosas). */
    private function makeUser(Branch $branch, string $name, string $role): User
    {
        $user = User::create([
            'branch_id' => $branch->id, 'name' => $name, 'email' => Str::slug($name).'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function sell(User $user, bool $discount): Sale
    {
        $data = [
            'document_type' => 'ticket',
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ];
        if ($discount) {
            $data['discount_type'] = 'amount';
            $data['discount_value'] = 2;
            $data['discount_reason'] = 'Cliente frecuente';
            $data['payments'][0]['amount'] = 9.80;
        }

        return app(SaleService::class)->create($data, $user);
    }

    public function test_sales_by_user_includes_discount_data(): void
    {
        $this->sell($this->jorge, true);
        $this->sell($this->jorge, false);
        $this->sell($this->maria, false);

        $r = app(BusinessTools::class)->run('sales_by_user', ['period' => 'today'], $this->admin);
        $rows = collect($r['users'])->keyBy('name');

        $this->assertSame(1, $rows['Jorge']['sales_with_discount_count']);
        $this->assertEquals(2.0, $rows['Jorge']['discounts_total_pen']);
        $this->assertSame(0, $rows['María']['sales_with_discount_count']);
    }

    public function test_history_filter_only_discounted(): void
    {
        $withDisc = $this->sell($this->jorge, true);
        $plain = $this->sell($this->jorge, false);

        $this->actingAs($this->admin)->get(route('sales.index', ['discount' => 1]))
            ->assertOk()
            ->assertSee($withDisc->full_number)
            ->assertDontSee($plain->full_number);
    }

    public function test_sales_report_shows_discounts_and_csv_has_columns(): void
    {
        $this->sell($this->jorge, true);

        $this->actingAs($this->admin)->get(route('reports.sales'))
            ->assertOk()
            ->assertSee('Descuentos otorgados')
            ->assertSee('Jorge');

        $csv = $this->actingAs($this->admin)->get(route('reports.sales.csv'))->streamedContent();
        $this->assertStringContainsString('Motivo del descuento', $csv);
        $this->assertStringContainsString('Cliente frecuente', $csv);
    }
}