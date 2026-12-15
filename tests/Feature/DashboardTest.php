<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $jorge;
    private User $maria;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // sin trabajador: las boletas quedan en estado pendiente, como cuando la cola está detenida

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'boleta', 'series' => 'B001']);

        $this->admin = $this->makeUser($branch, 'Dueño', 'admin');
        $this->jorge = $this->makeUser($branch, 'Jorge', 'cashier');
        $this->maria = $this->makeUser($branch, 'María', 'cashier');
        app(CashService::class)->open($this->jorge, 100);
        app(CashService::class)->open($this->maria, 100);

        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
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

    private function sell(User $user, string $type = 'ticket'): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => $type,
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ], $user);
    }

    public function test_manager_view_shows_totals_profit_and_alerts(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);
        $this->sell($this->maria);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dueño')
            ->assertSee('Ventas de hoy')
            ->assertSee('S/ 35.40')                // 3 ventas de S/ 11.80
            ->assertSee('3 comprobante(s)')
            ->assertSee('Ventas del mes')
            ->assertSee('Utilidad estimada de hoy')
            ->assertSee('S/ 12.20')                // 3 x (venta sin IGV 10.00 - costo sin IGV 5.93)
            ->assertSee('SUNAT')
            ->assertSee('Stock bajo');
    }

    public function test_cashier_only_sees_their_own_sales_and_no_profit(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);
        $this->sell($this->maria);

        $this->actingAs($this->jorge)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('S/ 23.60')
            ->assertSee('2 comprobante(s)')
            ->assertDontSee('S/ 35.40')
            ->assertDontSee('Utilidad estimada')   // el costo y la utilidad no son para el cajero
            ->assertDontSee('SUNAT')
            ->assertDontSee('Stock bajo');
    }

    public function test_today_is_compared_with_yesterday_up_to_the_same_hour(): void
    {
        $sales = [$this->sell($this->jorge), $this->sell($this->jorge), $this->sell($this->jorge)];

        // Dos ventas pasan a ayer (a primera hora): hoy S/ 11.80 contra S/ 23.60 de ayer = -50 %
        Sale::query()->whereKey([$sales[0]->id, $sales[1]->id])->update([
            'issue_date' => today()->subDay()->toDateString(),
            'issue_time' => '00:00:01',
        ]);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('▼ 50%')
            ->assertSee('vs ayer a esta hora');
    }

    public function test_comparison_is_omitted_when_yesterday_had_no_sales(): void
    {
        $this->sell($this->jorge);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sin ventas ayer a esta hora')
            ->assertDontSee('▲')
            ->assertDontSee('▼');
    }

    public function test_dashboard_works_without_any_sales(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('0 comprobante(s)')
            ->assertSee('Todos los productos con control de stock están sobre su mínimo.');
    }

    // ---- Aviso de comprobantes que no salen hacia SUNAT ----

    public function test_warns_when_a_boleta_has_been_waiting_for_sunat_for_too_long(): void
    {
        $boleta = $this->sell($this->jorge, 'boleta');
        $this->assertSame('pending', $boleta->fresh()->sunat_status->value);

        // Recién emitida: es normal que aún no haya salido, no se avisa
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('esperando envío a SUNAT');

        // Lleva 25 minutos pendiente: el trabajador probablemente no está en marcha
        Sale::query()->whereKey($boleta->id)->update(['created_at' => now()->subMinutes(25)]);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 comprobante(s) esperando envío a SUNAT desde hace 25 minutos')
            ->assertSee('queue:work');
    }

    public function test_tickets_never_trigger_the_sunat_warning(): void
    {
        // Los tickets son internos y no se envían a SUNAT: aunque sean antiguos, no hay nada que avisar
        $ticket = $this->sell($this->jorge, 'ticket');
        Sale::query()->whereKey($ticket->id)->update(['created_at' => now()->subHours(3)]);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('esperando envío a SUNAT');
    }

    public function test_warns_about_old_sending_errors(): void
    {
        $boleta = $this->sell($this->jorge, 'boleta');

        // Con error hace 10 minutos: todavía dentro de lo normal (se reintenta cada 10)
        Sale::query()->whereKey($boleta->id)->update(['sunat_status' => 'error', 'updated_at' => now()->subMinutes(10)]);
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('error de envío desde hace más de 30 minutos');

        // Con error hace 45 minutos: se avisa
        Sale::query()->whereKey($boleta->id)->update(['updated_at' => now()->subMinutes(45)]);
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 comprobante(s) con error de envío desde hace más de 30 minutos')
            ->assertSee('schedule:work');
    }

    public function test_cashiers_never_see_the_sunat_warnings(): void
    {
        $boleta = $this->sell($this->jorge, 'boleta');
        Sale::query()->whereKey($boleta->id)->update(['created_at' => now()->subMinutes(25)]);

        $this->actingAs($this->jorge)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('esperando envío a SUNAT')
            ->assertDontSee('queue:work');
    }
}