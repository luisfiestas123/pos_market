<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quién puede editar o cambiar precios lo controlan las rutas y OrderService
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
            'promised_date' => ['nullable', 'date'],
            'payment_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'advance' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'advance_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'advance_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required_without' => 'Elige un cliente o escribe el nombre de uno nuevo.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.quantity.*' => 'Revisa la cantidad de cada producto.',
            'items.*.unit_price.*' => 'Revisa el precio de cada producto.',
        ];
    }
}
