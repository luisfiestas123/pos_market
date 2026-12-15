<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
    }

    /** Usuario activo y con correo verificado (las rutas exigen ambas cosas). */
    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    public function test_products_endpoint_returns_image_and_weight_info(): void
    {
        Product::create([
            'code' => 'KG1', 'barcode' => '7751111111111', 'name' => 'Papa', 'unit_code' => 'KGM',
            'sale_price' => 4.00, 'cost_price' => 2.00, 'igv_affectation' => '20', 'image_path' => 'products/papa.webp',
        ]);
        Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 3.50, 'cost_price' => 2.00, 'igv_affectation' => '10']);

        $list = collect($this->actingAs($this->user('cashier'))->getJson(route('pos.products'))->assertOk()->json());

        $papa = $list->firstWhere('name', 'Papa');
        $this->assertTrue($papa['by_weight']);
        $this->assertSame('KGM', $papa['unit_code']);
        $this->assertStringContainsString('storage/products/papa.webp', $papa['image']);

        $soda = $list->firstWhere('name', 'Gaseosa');
        $this->assertFalse($soda['by_weight']);
        $this->assertNull($soda['image']); // sin foto: la pantalla muestra la inicial
    }

    public function test_category_filter_narrows_the_product_list(): void
    {
        Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 3.50, 'cost_price' => 2.00, 'igv_affectation' => '10']);
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)->getJson(route('pos.products'))->assertOk()->assertJsonCount(1);

        // El producto no tiene categoría: filtrar por una categoría cualquiera no debe traerlo
        $this->actingAs($cashier)->getJson(route('pos.products', ['category' => 999]))->assertOk()->assertExactJson([]);
    }

    /** @return array<int,string> */
    private function found(User $user, string $q): array
    {
        return collect($this->actingAs($user)->getJson(route('pos.products', ['q' => $q]))->assertOk()->json())->pluck('name')->all();
    }

    public function test_search_finds_words_in_any_order(): void
    {
        foreach ([
            'A1' => 'Arroz Costeño 5 kg', 'A2' => 'Arroz Costeño 25 kg', 'A3' => 'Azúcar Rubia 5kg', 'A4' => 'Galleta con Arroz',
            'D001666-AZU' => 'Kit carenado Bross azul', 'D001666-ROJ' => 'Kit carenado Bross rojo', 'M1' => 'Carenado CRF 250R 2022 rojo',
            'X50%' => 'Cupón 50% especial',
        ] as $code => $name) {
            Product::create(['code' => $code, 'name' => $name, 'sale_price' => 3.50, 'cost_price' => 2, 'igv_affectation' => '10']);
        }
        $user = $this->user('cashier');

        $this->assertSame(['Arroz Costeño 5 kg'], $this->found($user, 'costeño arroz 5kg'));   // otro orden, sin espacio y sin traer 25 kg
        $this->assertSame(['Arroz Costeño 5 kg'], $this->found($user, 'ARROZ COSTENO 5 KG'));  // sin eñe
        $this->assertSame(['Azúcar Rubia 5kg'], $this->found($user, 'azucar 5 kg'));
        $this->assertSame(['Kit carenado Bross rojo'], $this->found($user, 'carenado de bross rojo'));
        $this->assertSame(['Carenado CRF 250R 2022 rojo'], $this->found($user, 'crf250r carenado'));
        $this->assertCount(2, $this->found($user, 'D001666'));                                 // todos los colores de un modelo
        $this->assertSame(['Kit carenado Bross azul'], $this->found($user, 'd001666-azu'));
        $this->assertSame('Galleta con Arroz', collect($this->found($user, 'arroz'))->last()); // primero los que empiezan con «arroz»
        $this->assertSame([], $this->found($user, 'arroz shampoo'));
        $this->assertCount(8, $this->found($user, '   '));
    }

    public function test_pos_screen_renders_for_cashier_and_manager(): void
    {
        foreach (['cashier', 'manager'] as $role) {
            $user = $this->user($role);
            app(CashService::class)->open($user, 100);

            $this->actingAs($user)->get(route('pos.index'))
                ->assertOk()
                ->assertSee('Punto de venta')
                ->assertSee('Todas')
                ->assertSee('Cobrar');
        }
    }
}
