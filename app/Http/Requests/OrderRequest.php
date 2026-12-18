<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\PaymentAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quién puede editar o cambiar precios lo controlan las rutas y OrderService
    }

    protected function prepareForValidation(): void
    {
        [$method, $account] = PaymentAccount::split($this->input('advance_method'), $this->user()->branch->company_id);
        $this->merge(['advance_method' => $method, 'advance_account_id' => $account]);
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'uuid'],
            'mode' => ['required', Rule::in(['quote', 'confirm', 'complete'])],
            'customer_id' => ['nullable', 'required_without:new_customer_name', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'new_customer_name' => ['nullable', 'string', 'max:255'],
            'new_customer_phone' => ['nullable', 'string', 'max:20'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
            'items.*.extras' => ['nullable', 'array', 'max:10'],
            'items.*.extras.*.name' => ['required', 'string', 'max:40'],
            'items.*.extras.*.detail' => ['nullable', 'string', 'max:150'],
            'items.*.extras.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'bike' => ['nullable', 'string', 'max:120', 'required_with:bike_plate,bike_notes,bike_here'],
            'bike_plate' => ['nullable', 'string', 'max:20'],
            'bike_notes' => ['nullable', 'string', 'max:500'],
            'bike_here' => ['nullable', 'boolean'],
            'ship_to' => ['nullable', 'string', 'max:200'],
            'is_urgent' => ['nullable', 'boolean'],
            'promised_date' => ['nullable', 'date'],
            'payment_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'advance' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'advance_percent' => ['nullable', 'numeric', 'min:1', 'max:100', 'required_if_accepted:save_percent'],
            'save_percent' => ['nullable', 'boolean'],
            'advance_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'advance_account_id' => ['nullable', 'integer'],
            'advance_pending' => ['nullable', 'boolean'],
            'advance_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required_without' => 'Elige un cliente o escribe el nombre de uno nuevo.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.extras.*.name.*' => 'Escribe qué trabajo es (máximo 40 letras).',
            'items.*.extras.*.price.*' => 'Revisa el precio de los trabajos extra.',
            'items.*.extras.*.detail.*' => 'El detalle de un trabajo es demasiado largo.',
            'bike.required_with' => 'Escribe qué moto deja el cliente.',
            'items.*.notes.*' => 'El detalle de una pieza es demasiado largo.',
            'items.*.quantity.*' => 'Revisa la cantidad de cada producto.',
            'advance_percent.*' => 'El porcentaje de adelanto debe estar entre 1 y 100.',
            'items.*.unit_price.*' => 'Revisa el precio de cada producto.',
        ];
    }
}
