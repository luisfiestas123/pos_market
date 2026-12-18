<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\AccountsReport;
use App\Services\OrderMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private Customer $customer;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['simple_mode', 'auto_open_cash', 'shared_cash', 'orders_enabled', 'production_enabled', 'parts_catalog'] as $key) {
            config(["casamarket.{$key}" => true]);
        }
        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'CRIK SAC', 'address' => 'Lima', 'ubigeo' => '150101', 'igv_rate' => 18]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        $this->admin = $this->user('admin');
        $this->product = Product::create(['code' => 'R1', 'name' => 'Carenado R1', 'sale_price' => 1800, 'igv_affectation' => '10', 'track_stock' => false]);
        $this->customer = Customer::create(['doc_type' => '0', 'name' => 'Heidy Solorzano', 'phone' => '977149110']);
    }

    private function user(string $role): User
    {
        $user = User::create(['branch_id' => $this->branch->id, 'name' => $role, 'email' => "{$role}@test.com", 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function account(array $over = []): PaymentAccount
    {
        return PaymentAccount::create($over + ['company_id' => $this->branch->company_id, 'method' => 'yape', 'number' => '900000001', 'holder' => 'Crik SAC', 'use_for' => 'advance', 'is_active' => true]);
    }

    private function order(array $over = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('orders.store'), $over + [
            'token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'advance' => 900, 'advance_percent' => 50, 'advance_pending' => 1,
        ]);
    }

    private function text(Order $order, string $key): string
    {
        return app(OrderMessages::class)->text($order->fresh(), $key);
    }

    public function test_agreed_advance_is_not_money_until_it_is_paid(): void
    {
        $yape = $this->account();
        $bank = $this->account(['method' => 'transfer', 'label' => 'Cuenta BCP Soles', 'number' => '19100000000045', 'cci' => '00219100000000004500', 'use_for' => 'balance']);

        $this->order()->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertSame(0, OrderPayment::count());
        $this->assertEquals([900, 50, 0, 900], [$order->advance_agreed, $order->advance_percent, $order->paid_amount, $order->advancePending()]);

        // El mensaje lleva el adelanto de ESTE pedido y solo las cuentas para adelantos
        $text = $this->text($order, 'payment');
        $this->assertStringContainsString('*Separas con S/ 900.00 (50%)*', $text);
        $this->assertStringContainsString('el saldo de S/ 900.00', $text);
        $this->assertStringContainsString('900000001', $text);
        $this->assertStringNotContainsString('BCP', $text);
        $this->actingAs($this->admin)->get(route('orders.show', $order))->assertOk()->assertSee('falta recibir S/ 900.00')->assertSee('Métodos de pago');
        $this->actingAs($this->admin)->get(route('orders.index'))->assertOk()->assertSee('Falta adelanto');

        // Paga: se anota a qué cuenta llegó
        $this->actingAs($this->admin)->post(route('orders.pay', $order), ['token' => (string) Str::uuid(), 'amount' => 900, 'method' => "acc:{$yape->id}"])->assertSessionHasNoErrors();
        $payment = OrderPayment::firstOrFail();
        $this->assertSame(['yape', $yape->id], [$payment->method->value, $payment->payment_account_id]);
        $this->assertEquals(0, $order->fresh()->advancePending());

        // Para el saldo salen las otras cuentas
        $ready = $this->text($order, 'ready');
        $this->assertStringContainsString('*Saldo por cancelar: S/ 900.00*', $ready);
        $this->assertStringContainsString('Interbancaria (CCI): 00219100000000004500', $ready);
        $this->assertStringNotContainsString('900000001', $ready);

        $this->actingAs($this->admin)->post(route('orders.deliver', $order), ['token' => (string) Str::uuid(), 'quantities' => [$order->items()->first()->id => 1], 'amount' => 900, 'method' => "acc:{$bank->id}"])->assertSessionHasNoErrors();
        $r = app(AccountsReport::class)->between($this->branch->id, today(), today());
        $this->assertEqualsCanonicalizing(['Yape 900000001', 'Cuenta BCP Soles …0045'], array_column($r['accounts'], 'name'));
        $this->assertEquals([1800, 0], [array_sum(array_column($r['accounts'], 'total')), $r['without_account']]);
        $this->actingAs($this->admin)->get(route('accounts.index'))->assertOk()->assertSee('A qué cuenta llegó');
    }

    public function test_the_account_is_chosen_before_sending(): void
    {
        $this->account();
        $this->order(['advance' => '', 'advance_percent' => null]);
        $order = Order::firstOrFail();
        $messages = app(OrderMessages::class);
        $menu = fn () => collect($messages->menu($order->fresh()))->keyBy('key');
        $this->assertSame([], $menu()['ready']['choices']); // una sola cuenta: no hay nada que elegir

        $ana = $this->account(['number' => '900000002', 'holder' => 'Ana', 'use_for' => 'balance']);
        $this->account(['number' => '900000003', 'holder' => 'Luis', 'use_for' => 'balance']);
        $this->account(['number' => '900000004', 'holder' => 'Antigua', 'is_active' => false]);

        $this->assertSame(['Ana', 'Luis', 'Crik SAC'], array_column($menu()['ready']['choices'], 'holder'));
        $this->assertSame('Crik SAC', $menu()['payment']['choices'][0]['holder']);
        $this->assertSame([], $menu()['shipping']['choices']);
        $url = rawurldecode($menu()['ready']['choices'][0]['url']);
        $this->assertStringContainsString('900000002', $url);
        $this->assertStringNotContainsString('900000003', $url);
        $this->assertStringNotContainsString('900000001', $messages->text($order, 'payment', $ana));
        $this->actingAs($this->admin)->get(route('orders.show', [$order, 'msg' => 'ready']))->assertOk()->assertSee('¿A qué cuenta debe pagar?')->assertDontSee('Antigua');

        // «Recordar» en la lista de deudas también deja elegir
        $order->update(['status' => 'delivered']);
        $this->assertStringContainsString('msg=debt#whatsapp', $order->fresh()->whatsappUrl());
    }

    public function test_quote_is_confirmed_with_its_payment_in_one_step(): void
    {
        $yape = $this->account();
        $this->order(['mode' => 'quote'])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertStringContainsString('aquí tienes la cotización', $this->text($order, 'order'));
        $this->assertStringContainsString('Adelanto para separar: S/ 900.00 (50%)', $this->text($order, 'order'));
        $this->actingAs($this->admin)->get(route('orders.show', $order))->assertOk()->assertSee('Ya pagó: confirmar el pedido');

        $this->actingAs($this->admin)->post(route('orders.confirm', $order), ['token' => (string) Str::uuid(), 'amount' => 900, 'method' => "acc:{$yape->id}"])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertEquals(900, $order->fresh()->paid_amount);

        // Un pago imposible no confirma nada
        $this->order(['mode' => 'quote']);
        $other = Order::latest('id')->first();
        foreach ([['amount' => 5000, 'method' => 'cash'], ['amount' => 100, 'method' => 'acc:999']] as $bad) {
            $this->actingAs($this->admin)->post(route('orders.confirm', $other), ['token' => (string) Str::uuid()] + $bad)->assertSessionHasErrors();
        }
        $this->assertSame('quote', $other->fresh()->status);
    }

    public function test_agreed_advance_changes_with_the_order_and_must_fit(): void
    {
        $this->order(['advance' => 5000])->assertSessionHasErrors();
        $this->order(['advance' => 500]); // el 50 % no corresponde a 500: se guarda solo el monto
        $order = Order::firstOrFail();
        $this->assertNull($order->advance_percent);

        $data = ['token' => (string) Str::uuid(), 'mode' => 'confirm', 'customer_id' => $this->customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]];
        $this->actingAs($this->admin)->get(route('orders.edit', $order))->assertOk()->assertSee('Adelanto que acordaste');
        $this->actingAs($this->admin)->put(route('orders.update', $order), $data + ['advance' => 1800, 'advance_percent' => 50])->assertSessionHasNoErrors();
        $this->assertEquals([1800, 50], [$order->fresh()->advance_agreed, $order->fresh()->advance_percent]);
    }

    public function test_lines_without_data_are_left_out(): void
    {
        $this->order(['advance' => '', 'advance_percent' => null]);
        $order = Order::firstOrFail();
        foreach (array_keys(OrderMessages::DEFAULTS) as $key) {
            $this->assertStringNotContainsString('{', $this->text($order, $key), $key);
        }
        $this->assertStringNotContainsString('Separas con', $this->text($order, 'payment'));
        $this->assertStringNotContainsString('Entrega:', $this->text($order, 'order'));
        $this->actingAs($this->admin)->get(route('orders.show', $order))->assertOk()->assertSee('Todavía no hay cuentas para cobrar');
    }

    public function test_only_the_admin_manages_accounts_and_messages(): void
    {
        foreach (['manager', 'cashier'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('billing.edit'))->assertForbidden();
            $this->actingAs($user)->post(route('billing.accounts.store'), [])->assertForbidden();
        }
        $this->actingAs($this->admin)->get(route('billing.edit'))->assertOk()->assertSee('Agregar cuenta');

        $ok = ['method' => 'yape', 'number' => '970 316 724', 'holder' => 'Crik SAC', 'use_for' => 'advance'];
        $this->actingAs($this->admin)->post(route('billing.accounts.store'), $ok)->assertSessionHasNoErrors();
        $account = PaymentAccount::firstOrFail();
        $this->assertSame('970316724', $account->number);
        foreach ([['number' => '123'], ['holder' => ''], ['use_for' => 'x'], ['method' => 'transfer', 'number' => '19100000000045'], ['method' => 'transfer', 'label' => 'BCP', 'number' => '19100000000045', 'cci' => '123']] as $bad) {
            $this->actingAs($this->admin)->post(route('billing.accounts.store'), $bad + $ok)->assertSessionHasErrors();
        }
        $this->assertSame(1, PaymentAccount::count());

        // Con pagos registrados no se borra: se deja de usar
        $this->order(['advance_pending' => null, 'advance_method' => "acc:{$account->id}"])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->delete(route('billing.accounts.destroy', $account))->assertSessionHasErrors();
        $this->actingAs($this->admin)->put(route('billing.accounts.update', $account), $ok)->assertSessionHasNoErrors();
        $this->assertFalse($account->fresh()->is_active);
        $this->assertNotContains("acc:{$account->id}", array_column(PaymentAccount::options($this->branch->company_id), 'value'));

        $this->actingAs($this->admin)->put(route('billing.messages'), ['messages' => ['payment' => 'Paga {adelanto} del {numero}', 'order' => '']])->assertSessionHasNoErrors();
        $this->order();
        $order = Order::latest('id')->first();
        $this->assertSame("Paga S/ 900.00 (50%) del {$order->number}", $this->text($order, 'payment'));
        $this->assertStringContainsString('Hola Heidy', $this->text($order, 'order'));
        $this->actingAs($this->admin)->put(route('billing.messages'), ['messages' => ['payment' => 'Paga {monto}']])->assertSessionHasErrors();
    }

    public function test_shipping_answer_completes_customer_and_order(): void
    {
        Customer::create(['doc_type' => '1', 'doc_number' => '11111111', 'name' => 'Otra Persona']);
        $this->order();
        $order = Order::firstOrFail();
        $send = fn (array $d) => $this->actingAs($this->admin)->post(route('orders.shipping-data', $order), $d + ['ship_name' => 'Heidy Solorzano Villanueva', 'ship_phone' => '977149110', 'ship_to' => 'Shalom, Huancayo']);

        $send(['ship_document' => '11111111'])->assertSessionHasErrors();
        $send(['ship_document' => '123'])->assertSessionHasErrors('ship_document');
        $this->assertSame('Heidy Solorzano', $this->customer->fresh()->name);

        $send(['ship_document' => '45678912', 'ship_code' => 'Clave 1234'])->assertSessionHasNoErrors();
        $customer = $this->customer->fresh();
        $this->assertSame(['1', '45678912', 'Heidy Solorzano Villanueva'], [$customer->doc_type, $customer->doc_number, $customer->name]);
        $this->assertSame([], \App\Services\OrderPdf::missingForShipping($order->fresh()));
        $this->assertStringContainsString('Guía o clave: Clave 1234', $this->text($order, 'sent'));
    }
}
