<?php

namespace App\Http\Controllers;

use App\Models\OrderPayment;
use App\Models\PaymentAccount;
use App\Services\OrderMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Cuentas donde se reciben pagos y textos de WhatsApp. Solo administrador: un número equivocado desvía el dinero. */
class BillingSettingsController extends Controller
{
    public function edit(Request $request, OrderMessages $messages): View
    {
        $company = $request->user()->branch->company;

        return view('settings.billing', [
            'accounts' => PaymentAccount::with('editor')->where('company_id', $company->id)->orderByDesc('is_active')->orderBy('id')->get(),
            'templates' => $messages->templates($company),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = PaymentAccount::create($this->data($request) + ['company_id' => $request->user()->branch->company_id, 'is_active' => true, 'updated_by' => $request->user()->id]);
        Log::info('Cuenta de cobro agregada', ['account' => $account->id, 'user' => $request->user()->id]);

        return redirect()->route('billing.edit')->with('status', "Cuenta agregada: {$account->short}.");
    }

    public function update(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        $account->update($this->data($request) + ['is_active' => $request->boolean('is_active'), 'updated_by' => $request->user()->id]);
        Log::info('Cuenta de cobro cambiada', ['account' => $account->id, 'fields' => array_keys($account->getChanges()), 'user' => $request->user()->id]);

        return redirect()->route('billing.edit')->with('status', "Cuenta guardada: {$account->short}.");
    }

    public function destroy(Request $request, PaymentAccount $account): RedirectResponse
    {
        $this->authorizeAccount($request, $account);
        if (OrderPayment::where('payment_account_id', $account->id)->exists()) {
            return redirect()->route('billing.edit')->withErrors('Esa cuenta ya tiene pagos registrados. Desmarca «En uso» para dejar de ofrecerla.');
        }
        $account->delete();
        Log::info('Cuenta de cobro eliminada', ['account' => $account->id, 'user' => $request->user()->id]);

        return redirect()->route('billing.edit')->with('status', 'Cuenta eliminada.');
    }

    public function messages(Request $request): RedirectResponse
    {
        $known = array_keys(OrderMessages::PLACEHOLDERS);
        $data = $request->validate([
            'messages' => ['required', 'array:'.implode(',', array_keys(OrderMessages::DEFAULTS))],
            'messages.*' => ['nullable', 'string', 'max:1500', function ($field, $value, $fail) use ($known) {
                preg_match_all('/\{[^{}\s]*\}/', (string) $value, $used);
                if ($bad = array_diff($used[0], $known)) {
                    $fail('No existe el dato '.implode(', ', $bad).'. Usa solo los de la lista.');
                }
            }],
        ]);
        // Vacío o igual al original: se usa el original
        $own = array_filter($data['messages'], fn ($text, $key) => filled($text) && str_replace("\r\n", "\n", $text) !== OrderMessages::DEFAULTS[$key], ARRAY_FILTER_USE_BOTH);
        $request->user()->branch->company->update(['order_messages' => $own ?: null]);

        return redirect()->route('billing.edit')->with('status', 'Mensajes guardados.');
    }

    private function authorizeAccount(Request $request, PaymentAccount $account): void
    {
        abort_unless($account->company_id === $request->user()->branch->company_id, 404);
    }

    private function data(Request $request): array
    {
        $phone = in_array($request->input('method'), ['yape', 'plin'], true);
        $request->merge([
            'number' => preg_replace($phone ? '/\D/' : '/\s+/', '', (string) $request->input('number')),
            'cci' => $phone ? null : (preg_replace('/\D/', '', (string) $request->input('cci')) ?: null),
        ]);

        return $request->validate([
            'method' => ['required', Rule::in(array_keys(PaymentAccount::METHODS))],
            'label' => ['nullable', 'required_if:method,transfer', 'string', 'max:60'],
            'number' => $phone ? ['required', 'digits:9'] : ['required', 'string', 'regex:/^[0-9-]{8,25}$/'],
            'cci' => ['nullable', 'digits:20'],
            'holder' => ['required', 'string', 'max:120'],
            'use_for' => ['required', Rule::in(array_keys(PaymentAccount::USES))],
        ], [
            'label.required_if' => 'Escribe el banco. Ej.: Cuenta BCP Soles.',
            'number.digits' => 'El celular debe tener 9 números.', 'number.required' => 'Escribe el número.', 'number.regex' => 'Revisa el número de cuenta: solo números y guiones.',
            'cci.digits' => 'La cuenta interbancaria (CCI) debe tener 20 números.', 'holder.required' => 'Escribe a nombre de quién está.',
        ]);
    }
}
