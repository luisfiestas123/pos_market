<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionExpiredTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'EMPRESA SAC', 'address' => 'Lima', 'ubigeo' => '150101']);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->admin = User::create(['branch_id' => $branch->id, 'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'role' => 'admin', 'is_active' => true]);
        $this->admin->markEmailAsVerified();
        Route::post('_vencida', fn () => throw new TokenMismatchException())->middleware('web');
    }

    public function test_an_expired_page_returns_to_the_form_without_losing_what_was_written(): void
    {
        $form = route('assistant.settings.edit');
        $this->actingAs($this->admin)->from($form)->post('_vencida', ['model' => 'modelo-x', 'api_key' => 'secreto', 'password' => 'secreto'])
            ->assertRedirect($form)->assertSessionHasErrors('session')->assertSessionHasInput('model', 'modelo-x');
        $this->assertStringNotContainsString('secreto', json_encode(session()->all()));
        $this->actingAs($this->admin)->get($form)->assertOk()->assertSee('modelo-x')->assertSee('vuelve a intentarlo');

        $this->actingAs($this->admin)->postJson('_vencida')->assertStatus(419)->assertJsonPath('message', 'La sesión de esta página venció. Recárgala (F5) y vuelve a intentarlo.');
    }

    public function test_session_is_kept_alive_only_for_signed_in_users(): void
    {
        $this->getJson(route('session.keep'))->assertUnauthorized();
        $this->from(route('login'))->post('_vencida', ['email' => 'admin@test.com'])->assertRedirect(route('login'))->assertSessionHas('status');

        $token = $this->actingAs($this->admin)->getJson(route('session.keep'))->assertOk()->json('token');
        $this->assertNotEmpty($token);
    }
}
