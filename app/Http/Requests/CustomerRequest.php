<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('customer')?->id;

        // Catálogo 06 SUNAT: 0 sin doc, 1 DNI, 4 CE, 6 RUC, 7 Pasaporte
        $docRule = match ($this->input('doc_type')) {
            '1' => ['required', 'digits:8'],
            '6' => ['required', 'digits:11'],
            '4', '7' => ['required', 'string', 'max:12'],
            default => ['nullable'],
        };

        return [
            'doc_type' => ['required', Rule::in(['0', '1', '4', '6', '7'])],
            'doc_number' => [...$docRule, Rule::unique('customers', 'doc_number')
                ->where('doc_type', $this->input('doc_type'))->ignore($id)
                // Al crear, un cliente eliminado no bloquea: el controlador lo recupera
                ->when(! $id, fn ($rule) => $rule->whereNull('deleted_at'))],
            'name' => ['required', 'string', 'max:255'],
            'address' => [Rule::requiredIf($this->input('doc_type') === '6'), 'nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            // Un cajero no puede darle precio por mayor a un cliente
            'is_wholesale' => $this->user()?->role === UserRole::Cashier ? ['exclude'] : ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active', true)]);
    }

    public function messages(): array
    {
        return [
            'address.required' => 'La dirección es obligatoria para clientes con RUC (factura).',
            'doc_number.digits' => 'El número de documento no tiene la longitud correcta.',
        ];
    }
}
