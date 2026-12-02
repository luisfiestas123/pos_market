<?php

namespace Tests\Feature;

use App\Exceptions\AssistantUnavailableException;
use App\Models\AiSetting;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // ninguna prueba debe salir a internet

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->owner = User::create([
            'branch_id' => $branch->id, 'name' => 'Dueño', 'email' => 'dueno@test.com',
            'password' => 'password', 'role' => 'admin', 'is_active' => true,
        ]);
        $this->owner->markEmailAsVerified(); // las rutas usan el middleware 'verified'

        config(['assistant.driver' => 'openai_compatible', 'assistant.base_url' => null, 'assistant.api_key' => null, 'assistant.model' => null]);
    }

    private function useAnthropic(): void
    {
        config(['assistant.driver' => 'anthropic', 'assistant.base_url' => null, 'assistant.api_key' => 'test-key', 'assistant.model' => 'test-model']);
    }

    private function useOpenAiCompatible(): void
    {
        config(['assistant.driver' => 'openai_compatible', 'assistant.base_url' => 'https://api.example.test/v1', 'assistant.api_key' => 'sk-test', 'assistant.model' => 'some-model']);
    }

    private function ask(string $text = 'hola', bool $voice = false): array
    {
        return app(AssistantService::class)->ask($this->owner, [['role' => 'user', 'content' => $text]], $voice);
    }

    public function test_unavailable_when_nothing_is_configured(): void
    {
        $this->expectException(AssistantUnavailableException::class);
        $this->ask();
    }

    public function test_anthropic_driver_runs_tool_loop(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'tool_use', 'content' => [
                ['type' => 'text', 'text' => 'Consultando…'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'sales_summary', 'input' => ['period' => 'today']],
            ]])
            ->push(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Hoy aún no hay ventas.']]]),
        ]);

        $result = $this->ask('¿Cómo van las ventas de hoy?');

        $this->assertSame('Hoy aún no hay ventas.', $result['reply']);
        $this->assertSame(['sales_summary'], $result['tools']);

        $first = Http::recorded()[0][0];
        $this->assertSame('https://api.anthropic.com/v1/messages', $first->url());
        $this->assertSame('test-key', $first->header('x-api-key')[0]);

        // La segunda llamada devuelve el resultado de la herramienta con datos reales (cero ventas)
        $toolResult = Http::recorded()[1][0]->data()['messages'][2]['content'][0];
        $this->assertSame('tool_result', $toolResult['type']);
        $this->assertSame('toolu_1', $toolResult['tool_use_id']);
        $this->assertSame(0, json_decode($toolResult['content'], true)['sales_count']);
    }

    public function test_openai_compatible_driver_runs_tool_loop(): void
    {
        $this->useOpenAiCompatible();
        Http::fake(['api.example.test/*' => Http::sequence()
            ->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => [
                'role' => 'assistant', 'content' => null,
                'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'sales_summary', 'arguments' => '{"period":"today"}']]],
            ]]]])
            ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Hoy aún no hay ventas.']]]]),
        ]);

        $result = $this->ask('ventas de hoy');

        $this->assertSame('Hoy aún no hay ventas.', $result['reply']);
        $this->assertSame(['sales_summary'], $result['tools']);

        $first = Http::recorded()[0][0];
        $this->assertSame('https://api.example.test/v1/chat/completions', $first->url());
        $this->assertSame('Bearer sk-test', $first->header('Authorization')[0]);
        $this->assertSame('function', $first->data()['tools'][0]['type']);
        $this->assertSame('system', $first->data()['messages'][0]['role']);

        $second = Http::recorded()[1][0]->data()['messages'];
        $this->assertSame('assistant', $second[2]['role']);
        $this->assertSame('{"period":"today"}', $second[2]['tool_calls'][0]['function']['arguments']);
        $this->assertSame(['tool', 'call_1'], [$second[3]['role'], $second[3]['tool_call_id']]);
    }

    public function test_reasoning_tags_are_stripped_from_openai_compatible_replies(): void
    {
        $this->useOpenAiCompatible();
        Http::fake(['api.example.test/*' => Http::response(['choices' => [['message' => ['content' => '<think>pienso…</think>Listo.']]]])]);

        $this->assertSame('Listo.', $this->ask()['reply']);
    }

    public function test_local_model_without_token_sends_no_authorization_header(): void
    {
        AiSetting::create(['preset' => 'ollama', 'driver' => 'openai_compatible', 'base_url' => 'http://localhost:11434/v1', 'model' => 'llama', 'api_key' => null]);
        Http::fake(['localhost:11434/*' => Http::response(['choices' => [['message' => ['content' => 'Hola']]]])]);

        $this->assertSame('Hola', $this->ask()['reply']);
        Http::assertSent(fn ($request) => ! $request->hasHeader('Authorization'));
    }

    public function test_saved_settings_take_priority_over_env(): void
    {
        $this->useAnthropic(); // el .env apunta a Anthropic…
        AiSetting::create(['preset' => 'ollama', 'driver' => 'openai_compatible', 'base_url' => 'http://localhost:11434/v1', 'model' => 'llama']);
        Http::fake(['localhost:11434/*' => Http::response(['choices' => [['message' => ['content' => 'desde local']]]])]);

        $this->assertSame('desde local', $this->ask()['reply']); // …pero se usa lo guardado en pantalla
    }

    public function test_tool_errors_are_reported_to_the_model_not_thrown(): void
    {
        $this->useAnthropic();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'tool_use', 'content' => [
                ['type' => 'tool_use', 'id' => 'toolu_9', 'name' => 'sales_summary', 'input' => ['period' => 'custom']],
            ]])
            ->push(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '¿De qué fechas?']]]),
        ]);

        $this->assertSame('¿De qué fechas?', $this->ask('ventas')['reply']);
        $this->assertTrue(Http::recorded()[1][0]->data()['messages'][2]['content'][0]['is_error']);
    }

    public function test_voice_mode_asks_for_short_answers(): void
    {
        $this->useOpenAiCompatible();
        Http::fake(['api.example.test/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);

        $this->ask('hola', voice: true);

        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'en voz alta'));
    }

    public function test_cashier_cannot_use_the_assistant_endpoint(): void
    {
        $cashier = User::create([
            'branch_id' => $this->owner->branch_id, 'name' => 'Cajero', 'email' => 'c@test.com',
            'password' => 'password', 'role' => 'cashier', 'is_active' => true,
        ]);
        $cashier->markEmailAsVerified();

        // Activo y verificado: el 403 solo puede venir del rol
        $this->actingAs($cashier)->postJson(route('assistant.ask'), ['message' => 'hola'])->assertForbidden();
    }

    public function test_endpoint_validates_message(): void
    {
        $this->actingAs($this->owner)->postJson(route('assistant.ask'), ['message' => ''])->assertUnprocessable();
    }

    public function test_endpoint_returns_503_when_not_configured(): void
    {
        $this->actingAs($this->owner)->postJson(route('assistant.ask'), ['message' => 'hola'])->assertStatus(503);
    }
}