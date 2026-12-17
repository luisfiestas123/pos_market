<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OrderDraftTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Product $zx6r;
    private array $answer = [];
    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['ia.test/*' => fn () => Http::response($this->answer, $this->status)]);
        config([
            'casamarket.orders_enabled' => true, 'casamarket.simple_mode' => true, 'casamarket.production_enabled' => true, 'casamarket.parts_catalog' => true, 'casamarket.auto_open_cash' => true,
            'assistant.driver' => 'openai_compatible', 'assistant.base_url' => 'https://ia.test/v1', 'assistant.api_key' => 'sk-test', 'assistant.model' => 'm', 'assistant.share_customer_names' => true,
        ]);
        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'CARENADOS SAC', 'address' => 'Lima', 'ubigeo' => '150101', 'igv_rate' => 18]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        $this->owner = User::create(['branch_id' => $branch->id, 'name' => 'Dueño', 'email' => 'd@test.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]);
        $this->owner->markEmailAsVerified();

        $this->zx6r = $this->product('ZX-SP', 'Carenado completo ZX6R Sin pintar', 'Kawasaki', 'ZX6R');
        $this->product('ZX-VE', 'Carenado completo ZX6R Verde', 'Kawasaki', 'ZX6R');
        $this->product('BR-12', 'Coleta Bross 2012–2017 Rojo', 'Honda', 'Bross', 2012, 2017);
        $this->product('BR-18', 'Coleta Bross desde 2018 Rojo', 'Honda', 'Bross', 2018);
    }

    private function product(string $code, string $name, string $brand, string $model, ?int $from = null, ?int $to = null): Product
    {
        $p = Product::create(['code' => $code, 'name' => $name, 'sale_price' => 1500, 'igv_affectation' => '10']);
        $p->replaceFitments([['brand' => $brand, 'model' => $model, 'year_from' => $from, 'year_to' => $to]]);

        return $p;
    }

    /** Responde como lo haría el proveedor de IA. */
    private function draft(array $args, string $text = 'Pedido de prueba'): TestResponse
    {
        $this->answer = ['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'function' => ['name' => 'order_draft', 'arguments' => json_encode($args)]]]]]]];

        return $this->actingAs($this->owner)->postJson(route('orders.draft'), ['text' => $text]);
    }

    public function test_it_fills_the_order_and_saves_nothing(): void
    {
        Customer::create(['doc_type' => '0', 'name' => 'Heidy Ramos', 'phone' => '987 654 321', 'is_wholesale' => true]);
        $date = today()->addDays(3)->toDateString();

        $r = $this->draft([
            'customer_name' => 'heidy',
            'pieces' => [['type' => 'Carenado completo', 'motorcycle' => 'Kawasaki ZX-6R', 'quantity' => 1, 'works' => [['name' => 'Pintado', 'detail' => 'rojo con negro', 'price' => 350], ['name' => 'Stickers', 'detail' => 'Kawasaki']]]],
            'bike' => ['description' => 'ZX6R 2012', 'condition' => 'Rayón en el tanque', 'arrived' => true],
            'ship_to' => 'Cusco', 'delivery_date' => $date, 'urgent' => true, 'payment' => ['amount' => 130, 'method' => 'yape'],
        ])->assertOk()->json();

        $this->assertSame('Heidy Ramos', $r['customer']['match']['name']);
        $this->assertSame($this->zx6r->id, $r['pieces'][0]['product']['id']); // la van a pintar: elige la que está sin pintar
        $this->assertEquals(350, $r['pieces'][0]['works'][0]['price']);
        $this->assertNull($r['pieces'][0]['works'][1]['price']);               // nunca inventa un precio
        $this->assertSame(['name' => 'ZX6R 2012', 'plate' => '', 'notes' => 'Rayón en el tanque', 'here' => true], $r['bike']);
        $this->assertSame(['Cusco', $date, true], [$r['ship_to'], $r['promised_date'], $r['urgent']]);
        $this->assertEquals(['amount' => 130, 'percent' => null, 'method' => 'yape'], $r['payment']);

        $this->assertSame(0, Order::count());
        Http::assertSent(fn ($q) => str_contains($q['messages'][0]['content'], today()->toDateString()) && $q['tools'][0]['function']['name'] === 'order_draft');
    }

    public function test_doubts_are_left_for_the_person(): void
    {
        Customer::create(['doc_type' => '0', 'name' => 'Juan Pérez']);
        Customer::create(['doc_type' => '0', 'name' => 'Juan Rojas', 'phone' => '911222333']);

        $r = $this->draft([
            'customer_name' => 'Juan', 'unclear' => ['Dijo 1700 por todo'], 'delivery_date' => '2020-01-01',
            'pieces' => [
                ['type' => 'Coleta', 'motorcycle' => 'Honda Bross', 'color' => 'Rojo'],                  // hay dos años
                ['type' => 'Coleta', 'motorcycle' => 'Honda Bross', 'year' => '2020', 'color' => 'Rojo'], // una sola
                ['type' => 'Coleta', 'motorcycle' => 'Honda Bross', 'year' => '2020', 'color' => 'Azul'], // no hay azul: ofrece la parecida, sin elegirla
                ['type' => 'Espejo', 'quantity' => 2],
            ],
        ])->assertOk()->json();

        $this->assertNull($r['customer']['match']);
        $this->assertCount(2, $r['customer']['options']);
        $this->assertNull($r['pieces'][0]['product']);
        $this->assertCount(2, $r['pieces'][0]['options']);
        $this->assertSame('Coleta Bross desde 2018 Rojo', $r['pieces'][1]['product']['name']);
        $this->assertNull($r['pieces'][2]['product']);
        $this->assertCount(1, $r['pieces'][2]['options']);
        $this->assertSame([null, [], 2], [$r['pieces'][3]['product'], $r['pieces'][3]['options'], $r['pieces'][3]['quantity']]);
        $this->assertNull($r['promised_date']);
        $this->assertSame('Dijo 1700 por todo', $r['review'][0]);
        $this->assertStringContainsString('01/01/2020', $r['review'][1]);
    }

    public function test_the_phone_decides_between_customers_and_a_new_one_is_proposed(): void
    {
        Customer::create(['doc_type' => '0', 'name' => 'Juan Pérez']);
        Customer::create(['doc_type' => '0', 'name' => 'Juan Rojas', 'phone' => '+51 911-222-333']);
        $this->assertSame('Juan Rojas', $this->draft(['customer_name' => 'Juan', 'customer_phone' => '911222333'])->json('customer.match.name'));
    }

    public function test_a_name_heard_almost_right_offers_the_registered_customer(): void
    {
        Customer::create(['doc_type' => '0', 'name' => 'Heidy Ramos']);
        Customer::create(['doc_type' => '0', 'name' => 'Pedro Díaz']);

        $r = $this->draft(['customer_name' => 'Heidi'])->assertOk()->json('customer');
        $this->assertNull($r['match']);
        $this->assertSame(['Heidy Ramos'], array_column($r['options'], 'name'));
        $this->assertSame([], $this->draft(['customer_name' => 'Carlos'])->json('customer.options'));
    }

    public function test_broken_or_empty_answers_do_not_break_the_form(): void
    {
        $this->draft([])->assertStatus(422);
        $this->draft(['pieces' => 'x', 'bike' => 5, 'payment' => ['amount' => -5, 'percent' => 900], 'customer_name' => ['a'], 'delivery_date' => '2026-99-99'])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('orders.draft'), ['text' => ''])->assertStatus(422)->assertJsonValidationErrors('text');
    }

    public function test_provider_errors_are_explained(): void
    {
        [$this->answer, $this->status] = [['error' => 'bad key sk-test'], 401];
        $this->actingAs($this->owner)->postJson(route('orders.draft'), ['text' => 'Heidy quiere un carenado'])->assertStatus(502)->assertJsonPath('message', fn ($m) => str_contains($m, 'a mano') && ! str_contains($m, 'sk-test'));
    }

    public function test_the_box_is_hidden_when_it_cannot_be_used(): void
    {
        $this->actingAs($this->owner)->get(route('orders.create'))->assertOk()->assertSee('Cuéntame el pedido')->assertSee('Servicio completo');

        config(['assistant.share_customer_names' => false]); // el negocio no quiere enviar nombres a la IA
        $this->actingAs($this->owner)->get(route('orders.create'))->assertOk()->assertDontSee('Cuéntame el pedido');
        $this->actingAs($this->owner)->postJson(route('orders.draft'), ['text' => 'Heidy quiere un carenado'])->assertStatus(503);

        config(['assistant.model' => null]);
        $this->actingAs($this->owner)->get(route('orders.create'))->assertOk()->assertDontSee('Cuéntame el pedido');
    }
}
