<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NavigationMenuTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
    }

    /** Usuario activo y con correo verificado (las rutas exigen ambas cosas). */
    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => 'Usuario '.Str::title($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    public function test_menu_shows_only_what_each_role_can_use(): void
    {
        // Administrador: todo, incluidos los ajustes
        $this->actingAs($this->user('admin'))->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Mi Bodega')
            ->assertSee('Historial de ventas')
            ->assertSee('Stock y kardex')
            ->assertSee('Series y correlativos')
            ->assertSee('Proveedor de IA');

        // Encargado: catálogo, inventario y reportes, pero no los ajustes
        $this->actingAs($this->user('manager'))->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stock y kardex')
            ->assertSee('Reporte de ventas')
            ->assertDontSee('Series y correlativos')
            ->assertDontSee('Proveedor de IA');

        // Cajero: solo ventas, caja y clientes
        $this->actingAs($this->user('cashier'))->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Historial de ventas')
            ->assertSee('Caja')
            ->assertDontSee('Stock y kardex')
            ->assertDontSee('Reporte de ventas')
            ->assertDontSee('Series y correlativos');
    }

    public function test_menu_starts_collapsed_only_in_the_pos(): void
    {
        $cashier = $this->user('cashier');
        app(CashService::class)->open($cashier, 100);

        $this->actingAs($cashier)->get(route('pos.index'))
            ->assertOk()
            ->assertSee('shell(true)', false);

        $this->actingAs($cashier)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('shell(false)', false);
    }
}
