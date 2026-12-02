<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'EMPRESA SAC', 'address' => 'Lima', 'ubigeo' => '150101']);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->admin = $this->user('admin');
    }

    private function user(string $role): User
{
    $user = User::create([
        'branch_id' => $this->branch->id,
        'name'      => ucfirst($role),
        'email'     => "$role@test.com",
        'password'  => 'password',
        'role'      => $role,
    ]);

    // Las rutas exigen correo verificado (middleware 'verified') y usuario activo (EnsureUserHasRole)
    $user->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();

    return $user;
}

    private function payload(array $override = []): array
    {
        return array_merge([
            'preset' => 'custom', 'driver' => 'openai_compatible', 'base_url' => 'https://api.example.test/v1/',
            'api_key' => 'sk-secret', 'model' => 'm1', 'max_tokens' => 1024, 'max_tokens_param' => 'max_tokens',
            'share_customer_names' => 1,
        ], $override);
    }

   public function test_only_admin_can_open_or_change_settings(): void
{
    foreach (['manager', 'cashier'] as $role) {
        $user = $this->user($role);
        $this->actingAs($user)->get(route('assistant.settings.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('assistant.settings.update'), $this->payload())->assertForbidden();
    }
}

    public function test_saves_settings_with_encrypted_token_that_is_never_displayed(): void
    {
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('https://api.example.test/v1', AiSetting::first()->base_url); // sin "/" final
        $this->assertSame('sk-secret', AiSetting::first()->api_key);
        $this->assertNotSame('sk-secret', DB::table('ai_settings')->value('api_key')); // cifrado en la BD

        $this->actingAs($this->admin)->get(route('assistant.settings.edit'))->assertOk()->assertDontSee('sk-secret');
    }

    public function test_blank_token_keeps_the_saved_one_and_checkbox_clears_it(): void
    {
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload());

        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['api_key' => '', 'model' => 'm2']));
        $this->assertSame('sk-secret', AiSetting::first()->api_key);
        $this->assertSame('m2', AiSetting::first()->model);

        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['api_key' => '', 'clear_api_key' => 1]));
        $this->assertNull(AiSetting::first()->api_key);
        $this->assertSame(1, AiSetting::count()); // siempre una sola fila
    }

    public function test_extra_headers_are_parsed_and_validated(): void
    {
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['extra_headers' => "HTTP-Referer: https://mitienda.pe\nX-Title: Mi Bodega"]));
        $this->assertSame(['HTTP-Referer' => 'https://mitienda.pe', 'X-Title' => 'Mi Bodega'], AiSetting::first()->extra_headers);

        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['extra_headers' => 'esto no es una cabecera']))
            ->assertSessionHasErrors('extra_headers');
    }

    public function test_rejects_invalid_urls_and_values(): void
    {
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['base_url' => 'ftp://servidor']))->assertSessionHasErrors('base_url');
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['model' => '']))->assertSessionHasErrors('model');
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload(['max_tokens' => 10]))->assertSessionHasErrors('max_tokens');
    }

    public function test_connection_test_reports_tool_support(): void
    {
        Http::fake(['api.example.test/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => 'OK']]]])
            ->push(['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'ping', 'arguments' => '{}']]]]]]]),
        ]);

        $this->actingAs($this->admin)->postJson(route('assistant.settings.test'), $this->payload())
            ->assertOk()->assertJson(['ok' => true, 'tools_supported' => true]);
    }

    public function test_connection_test_warns_when_model_has_no_tool_calling(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['choices' => [['message' => ['content' => 'OK']]]])]);

        $this->actingAs($this->admin)->postJson(route('assistant.settings.test'), $this->payload())
            ->assertOk()->assertJson(['ok' => true, 'tools_supported' => false]);
    }

    public function test_connection_test_explains_invalid_token(): void
    {
        Http::fake(['api.example.test/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        $response = $this->actingAs($this->admin)->postJson(route('assistant.settings.test'), $this->payload())->assertOk()->assertJson(['ok' => false]);

        $this->assertStringContainsString('token', $response->json('message'));
        $this->assertStringNotContainsString('sk-secret', $response->getContent()); // el token jamás vuelve al navegador
    }

    public function test_connection_test_reuses_the_saved_token_when_field_is_blank(): void
    {
        $this->actingAs($this->admin)->put(route('assistant.settings.update'), $this->payload());
        Http::fake(['api.example.test/*' => Http::response(['choices' => [['message' => ['content' => 'OK']]]])]);

        $this->actingAs($this->admin)->postJson(route('assistant.settings.test'), $this->payload(['api_key' => '']))->assertOk();

        Http::assertSent(fn ($request) => $request->header('Authorization')[0] === 'Bearer sk-secret');
    }
}
