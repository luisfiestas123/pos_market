<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemResetTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        config(['casamarket.allow_reset' => true]);
        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
    }

    private function user(string $role, ?string $email = null): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => $email ?? "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function seedData(): void
    {
        $cat = Category::create(['name' => 'Bebidas']);
        Product::create([
            'category_id' => $cat->id, 'code' => 'P1', 'name' => 'Agua', 'unit_code' => 'NIU', 'igv_affectation' => '10',
            'cost_price' => 1, 'sale_price' => 2, 'min_stock' => 0, 'track_stock' => false, 'is_active' => true,
        ]);
    }

    private function reset(User $u, array $extra = [])
    {
        return $this->actingAs($u)->post(route('system.reset'), $extra + ['password' => 'password', 'confirm' => 'REINICIAR']);
    }

    public function test_only_admin_can_open_or_run(): void
    {
        $manager = $this->user('manager');
        $this->actingAs($manager)->get(route('system.reset.edit'))->assertForbidden();
        $this->reset($manager)->assertForbidden();
    }

    public function test_reset_is_blocked_when_disabled_in_config(): void
    {
        config(['casamarket.allow_reset' => false]);
        $this->seedData();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('system.reset.edit'))->assertNotFound();
        $this->reset($admin)->assertNotFound();
        $this->assertSame(1, Product::count());
    }

    public function test_reset_is_blocked_forever_once_the_company_reaches_production(): void
    {
        $this->seedData();
        $admin = $this->user('admin');
        $company = Company::firstOrFail();

        $company->update(['sunat_env' => 'production']);
        $this->actingAs($admin)->get(route('system.reset.edit'))->assertNotFound();
        $this->reset($admin)->assertNotFound();

        // Volver a beta no lo desbloquea
        $company->update(['sunat_env' => 'beta']);
        $this->assertNotNull($company->fresh()->production_since);
        $this->reset($admin)->assertNotFound();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('Reiniciar datos');
        $this->assertSame(1, Product::count());
    }

    public function test_admin_sees_preview(): void
    {
        $this->seedData();
        $this->actingAs($this->user('admin'))->get(route('system.reset.edit'))->assertOk()->assertSee('products');
    }

    public function test_wrong_password_or_confirmation_changes_nothing(): void
    {
        $this->seedData();
        $admin = $this->user('admin');

        $this->reset($admin, ['password' => 'mala'])->assertSessionHasErrors('password');
        $this->reset($admin, ['confirm' => 'si'])->assertSessionHasErrors('confirm');
        $this->assertSame(1, Product::count());
    }

    public function test_reset_clears_data_and_keeps_admin_company_and_series(): void
    {
        $this->seedData();
        $admin = $this->user('admin');
        $this->user('cashier');

        $this->reset($admin)->assertRedirect(route('system.reset.edit'));

        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame(0, Category::count());
        $this->assertSame([$admin->id], User::pluck('id')->all());
        $this->assertSame(1, Company::count());
        $this->assertSame(1, Branch::count());
    }

    public function test_can_keep_categories(): void
    {
        $this->seedData();
        $this->reset($this->user('admin'), ['keep_categories' => 1])->assertRedirect();

        $this->assertSame(0, Product::count());
        $this->assertSame(1, Category::count());
    }
}