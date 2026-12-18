<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkshopIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkshopIntakeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private User $helper;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['simple_mode', 'auto_open_cash', 'shared_cash', 'orders_enabled', 'production_enabled', 'parts_catalog'] as $key) {
            config(["casamarket.{$key}" => true]);
        }
        Storage::fake('local');
        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'CARENADOS SAC', 'address' => 'Lima', 'ubigeo' => '150101', 'igv_rate' => 18]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        $this->admin = $this->user('admin');
        $this->helper = $this->user('cashier');
        $this->customer = Customer::create(['doc_type' => '0', 'name' => 'Heidy Solorzano', 'phone' => '977149110']);
    }

    private function user(string $role, ?Branch $branch = null): User
    {
        $user = User::create(['branch_id' => ($branch ?? $this->branch)->id, 'name' => $role, 'email' => Str::random(6).'@test.com', 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function store(array $over = []): TestResponse
    {
        return $this->actingAs($this->helper)->post(route('intakes.store'), $over + [
            'token' => (string) Str::uuid(), 'kind' => 'bike', 'customer_id' => $this->customer->id, 'bike' => 'Yamaha R1', 'plate' => 'abc-123', 'notes' => 'Rayón en el tanque, cobrar S/ 150',
            'items' => [
                ['name' => 'Llaves', 'state' => 'yes', 'quantity' => 1],
                ['name' => 'Espejos', 'state' => 'yes', 'quantity' => 2, 'condition' => 'scratched', 'notes' => 'lado izquierdo'],
                ['name' => 'Placa', 'state' => 'no'],
            ],
        ]);
    }

    private function order(): Order
    {
        $product = Product::create(['code' => Str::random(5), 'name' => 'Carenado R1', 'sale_price' => 500, 'igv_affectation' => '10', 'track_stock' => false]);
        $this->actingAs($this->admin)->post(route('orders.store'), [
            'token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id, 'advance' => 500, 'advance_method' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'extras' => [['name' => 'Pintado', 'detail' => 'rojo', 'price' => 0]]]],
        ])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    private function review(WorkshopIntake $intake, array $answers, string $action = 'save', ?User $user = null): TestResponse
    {
        $items = $intake->items()->pluck('id', 'name');

        return $this->actingAs($user ?? $this->helper)->post(route('intakes.review', $intake), [
            'action' => $action, 'items' => collect($answers)->mapWithKeys(fn ($a, $name) => [$items[$name] => $a])->all(),
        ]);
    }

    public function test_bike_is_received_with_its_list_photos_and_sheet(): void
    {
        $this->actingAs($this->helper)->get(route('intakes.create'))->assertOk()->assertSee('Dejó la moto');
        $this->store(['photos' => [UploadedFile::fake()->image('a.jpg', 3000, 2000), UploadedFile::fake()->image('b.png', 300, 200)]])->assertSessionHasNoErrors();
        $intake = WorkshopIntake::firstOrFail();

        $this->assertSame(['Yamaha R1 · ABC-123', 'En el taller', 2, 1], [$intake->title, $intake->status_label, $intake->brought()->count(), $intake->absent()->count()]);
        $this->assertCount(2, $intake->photos);
        $this->assertSame(1600, getimagesizefromstring(Storage::disk('local')->get($intake->photos[0]))[0]);
        $this->actingAs($this->helper)->get(route('intakes.show', $intake))->assertOk()->assertSee('Llegó sin:')->assertSee('Rayado · lado izquierdo');
        $this->get(route('intakes.photo', [$intake, 0]))->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->get(route('intakes.photo', [$intake, 9]))->assertNotFound();
        $this->get(route('intakes.index', ['q' => 'abc-123']))->assertOk()->assertSee('Heidy Solorzano')->assertSee('salida sin revisar');
        $this->get(route('dashboard'))->assertOk()->assertSee('Ingreso al taller (1)');

        $pdf = $this->get(route('intakes.pdf', $intake))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        // Los trabajadores no ven montos ni teléfonos
        $html = view('intakes.pdf', ['intake' => $intake->load('items', 'customer', 'user'), 'company' => 'X', 'works' => [], 'photos' => [], 'notes' => \App\Services\OrderService::withoutAmounts($intake->notes)])->render();
        $this->assertStringContainsString('LLEGÓ SIN:', $html);
        $this->assertStringNotContainsString('150', $html);
        $this->assertStringNotContainsString('977149110', $html);
        // El cliente recibe la lista como constancia
        $this->assertStringContainsString('- 2 Espejos (Rayado · lado izquierdo)', $intake->message());
        $this->assertStringContainsString('*No trajo:* Placa', $intake->message());
    }

    public function test_incomplete_or_repeated_lists_are_rejected(): void
    {
        foreach ([
            ['items' => []], ['items' => [['name' => 'Espejos', 'state' => '']]], ['items' => [['name' => '', 'state' => 'yes']]],
            ['items' => [['name' => 'Espejos', 'state' => 'yes'], ['name' => 'espejos', 'state' => 'yes']]],
            ['items' => [['name' => 'Espejos', 'state' => 'yes', 'quantity' => 0]]], ['bike' => ''], ['customer_id' => ''], ['kind' => 'x'],
            ['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]],
        ] as $bad) {
            $this->store($bad)->assertSessionHasErrors();
        }
        $this->assertSame(0, WorkshopIntake::count());
        $this->get(route('intakes.create'))->assertOk(); // conserva lo escrito

        // Doble toque: se registra una sola vez. Un cliente nuevo se crea con su nombre
        $token = (string) Str::uuid();
        $data = ['token' => $token, 'customer_id' => '', 'new_customer_name' => 'Cliente Nuevo', 'kind' => 'parts', 'bike' => '', 'plate' => ''];
        $this->store($data)->assertSessionHasNoErrors();
        $this->store($data);
        $this->assertSame(1, WorkshopIntake::count());
        $this->assertSame(['Cliente Nuevo', 'Piezas sueltas'], [WorkshopIntake::first()->customer->name, WorkshopIntake::first()->title]);
    }

    public function test_exit_needs_every_item_checked_and_explained(): void
    {
        $this->store();
        $intake = WorkshopIntake::firstOrFail();

        $this->review($intake, ['Llaves' => ['state' => 'ok']])->assertSessionHasNoErrors();
        $this->assertSame(1, $intake->fresh()->pendingCount());
        $this->review($intake, [], 'close')->assertSessionHasErrors();
        $this->review($intake, ['Espejos' => ['state' => 'missing', 'found' => 1]])->assertSessionHasErrors(); // falta explicar
        $this->review($intake, ['Espejos' => ['state' => 'missing', 'found' => 2, 'note' => 'x']])->assertSessionHasErrors();

        // Con faltantes, el cajero no puede cerrar; el administrador sí
        $missing = ['Espejos' => ['state' => 'missing', 'found' => 1, 'note' => 'Se rompió al desmontar']];
        $this->review($intake, $missing, 'close')->assertSessionHasErrors();
        $this->review($intake, $missing)->assertSessionHasNoErrors();
        $this->actingAs($this->helper)->get(route('intakes.show', $intake))->assertOk()->assertSee('Se rompió al desmontar');
        $checkedAt = $intake->items()->where('name', 'Llaves')->value('out_user_id');
        $this->review($intake, ['Llaves' => ['state' => 'ok']] + $missing, 'close', $this->admin)->assertSessionHasNoErrors();

        $intake->refresh();
        $this->assertSame(['out', 'Salió con faltantes', 1], [$intake->status, $intake->status_label, $intake->missingItems()->first()->missing()]);
        $this->assertSame([$this->helper->id, $this->helper->id], [$checkedAt, $intake->items()->where('name', 'Llaves')->value('out_user_id')]); // queda quién revisó primero
        $this->review($intake, ['Llaves' => ['state' => 'ok']])->assertSessionHasErrors(); // cerrado: ya no cambia
        $this->post(route('intakes.items', $intake), ['name' => 'Casco', 'quantity' => 1])->assertSessionHasErrors();
        $this->get(route('intakes.index', ['tab' => 'out']))->assertOk()->assertSee('Salió con faltantes');
    }

    public function test_order_is_not_delivered_until_the_exit_is_checked(): void
    {
        $order = $this->order();
        $this->actingAs($this->helper)->get(route('orders.show', $order))->assertOk()->assertSee('Registrar ingreso al taller');
        $this->get(route('intakes.create', ['order' => $order->id]))->assertOk()->assertSee($order->number);
        $this->store(['order_id' => $order->id, 'customer_id' => ''])->assertSessionHasNoErrors();
        $intake = WorkshopIntake::firstOrFail();
        $this->assertSame($this->customer->id, $intake->customer_id);
        $this->assertSame(['Yamaha R1', 'ABC-123', true], [$order->fresh()->bike, $order->fresh()->bike_plate, $order->fresh()->hasBikeHere()]);
        $this->get(route('intakes.pdf', $intake))->assertOk();

        $deliver = fn (array $over = [], ?User $user = null) => $this->actingAs($user ?? $this->helper)->post(route('orders.deliver', $order), $over + ['token' => (string) Str::uuid(), 'quantities' => [$order->items()->first()->id => 1]]);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Falta la revisión de salida');
        $deliver()->assertSessionHasErrors();
        $deliver(['skip_intake' => 1])->assertSessionHasErrors(); // el cajero no puede saltarla
        $this->assertSame('confirmed', $order->fresh()->status);

        $this->review($intake, ['Llaves' => ['state' => 'ok'], 'Espejos' => ['state' => 'ok']], 'close')->assertSessionHasNoErrors();
        $this->assertSame('Salió completo', $intake->fresh()->status_label);
        $deliver()->assertSessionHasNoErrors();
        $this->assertSame('delivered', $order->fresh()->status);

        $other = $this->order();
        $this->store();
        $loose = WorkshopIntake::latest('id')->first();
        $this->actingAs($this->helper)->get(route('intakes.show', $loose))->assertOk()->assertSee($other->number);
        $this->post(route('intakes.link', $loose), ['order_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $loose->fresh()->order_id);
        $this->actingAs($this->admin)->post(route('orders.deliver', $other), ['token' => (string) Str::uuid(), 'quantities' => [$other->items()->first()->id => 1], 'skip_intake' => 1])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $other->fresh()->status);
    }

    public function test_later_items_voiding_and_access(): void
    {
        $this->store();
        $intake = WorkshopIntake::firstOrFail();
        $this->post(route('intakes.items', $intake), ['name' => 'Maletero', 'quantity' => 1, 'condition' => 'ok'])->assertSessionHasNoErrors();
        $this->post(route('intakes.items', $intake), ['name' => 'maletero', 'quantity' => 1])->assertSessionHasErrors();
        $this->assertSame(3, $intake->fresh()->brought()->count());
        $this->get(route('intakes.create'))->assertOk()->assertSee('Maletero'); // queda como botón

        $this->post(route('intakes.photos', $intake), ['photos' => [UploadedFile::fake()->image('c.jpg', 400, 300)]])->assertSessionHasNoErrors();
        $this->assertCount(1, $intake->fresh()->photos);

        $this->post(route('intakes.void', $intake), ['reason' => 'Error'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('intakes.void', $intake), ['reason' => 'Se registró dos veces'])->assertSessionHasNoErrors();
        $this->get(route('intakes.show', $intake))->assertOk()->assertSee('Anulado')->assertSee('Se registró dos veces');

        $branch = Branch::create(['company_id' => $this->branch->company_id, 'code' => '0001', 'name' => 'Otra']);
        foreach (['show', 'pdf'] as $route) {
            $this->actingAs($this->user('admin', $branch))->get(route("intakes.{$route}", $intake))->assertNotFound();
        }
        config(['casamarket.orders_enabled' => false]);
        $this->actingAs($this->admin)->get(route('intakes.index'))->assertNotFound();
    }
}
