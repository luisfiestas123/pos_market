<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Assistant\BusinessTools;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantUsersToolsTest extends TestCase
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
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'ticket', 'series' => 'T001']);

        $this->admin = $this->makeUser($branch, 'Dueño', 'admin');
        $this->jorge = $this->makeUser($branch, 'Jorge', 'cashier');
        $this->maria = $this->makeUser($branch, 'María', 'cashier');
        app(CashService::class)->open($this->jorge, 100);

        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->product, $branch->id, 20, 'purchase', $this->admin->id);
    }

    private function makeUser(Branch $branch, string $name, string $role): User
    {
        return User::create([
            'branch_id' => $branch->id, 'name' => $name, 'email' => Str::slug($name).'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
    }

    private function sell(User $user): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => 'ticket',
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ], $user);
    }

    private function tool(string $name, array $input = []): array
    {
        return app(BusinessTools::class)->run($name, $input, $this->admin);
    }

    public function test_tools_are_registered_for_the_model(): void
    {
        $names = array_column(app(BusinessTools::class)->definitions(), 'name');

        $this->assertContains('sales_by_user', $names);
        $this->assertContains('users_list', $names);
    }

    public function test_sales_by_user_groups_sales_by_the_person_who_made_them(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);

        $result = $this->tool('sales_by_user', ['period' => 'today']);
        $byName = collect($result['users'])->keyBy('name');

        $this->assertSame(2, $byName['Jorge']['sales_count']);
        $this->assertEquals(23.60, $byName['Jorge']['total_sales_pen']);
        $this->assertEquals(11.80, $byName['Jorge']['average_ticket_pen']);
        $this->assertSame(0, $byName['María']['sales_count']);
    }

    public function test_user_filter_is_case_insensitive_and_returns_only_that_person(): void
    {
        $this->sell($this->jorge);

        $result = $this->tool('sales_by_user', ['period' => 'today', 'user' => 'JORGE']);

        $this->assertCount(1, $result['users']);
        $this->assertSame('Jorge', $result['users'][0]['name']);
        $this->assertSame('Cajero', $result['users'][0]['role']);
        $this->assertSame(1, $result['users'][0]['sales_count']);
    }

    public function test_a_user_without_sales_is_reported_with_zeros_not_omitted(): void
    {
        $this->sell($this->jorge);

        $result = $this->tool('sales_by_user', ['period' => 'today', 'user' => 'mar']);

        $this->assertCount(1, $result['users']);
        $this->assertSame('María', $result['users'][0]['name']);
        $this->assertSame(0, $result['users'][0]['sales_count']);
        $this->assertEquals(0, $result['users'][0]['total_sales_pen']);
    }

    public function test_voided_sales_are_not_counted(): void
    {
        $this->sell($this->jorge);
        $second = $this->sell($this->jorge);
        app(SaleService::class)->void($second->fresh(), $this->jorge, 'Error de digitación');

        $result = $this->tool('sales_by_user', ['period' => 'today', 'user' => 'Jorge']);

        $this->assertSame(1, $result['users'][0]['sales_count']);
        $this->assertEquals(11.80, $result['users'][0]['total_sales_pen']);
    }

    public function test_users_list_shows_roles_and_never_exposes_emails(): void
    {
        $all = $this->tool('users_list');
        $this->assertCount(3, $all['users']);
        $this->assertContains('Administrador', array_column($all['users'], 'role'));
        $this->assertStringNotContainsString('@test.com', json_encode($all));
        $this->assertStringNotContainsString('password', json_encode($all));

        $cashiers = $this->tool('users_list', ['role' => 'cashier']);
        $this->assertCount(2, $cashiers['users']);
    }

    public function test_user_names_can_be_hidden_with_config(): void
    {
        config(['assistant.share_user_names' => false]);
        $this->sell($this->jorge);

        $result = $this->tool('sales_by_user', ['period' => 'today']);
        $json = json_encode($result, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('Jorge', $json);
        $this->assertStringNotContainsString('María', $json);
        $this->assertStringContainsString('Cajero #', $json);
    }
}
