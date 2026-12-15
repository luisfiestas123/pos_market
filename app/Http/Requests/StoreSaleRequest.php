<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type' => ['required', Rule::in(['ticket', 'boleta', 'factura'])],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount_value' => ['nullable', 'required_with:discount_type', 'numeric', 'gt:0', 'max:99999'],
            'discount_reason' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'gt:0', 'max:999999'], // precio especial: SaleService valida el rol
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['items' => 'productos', 'payments' => 'pagos', 'items.*.quantity' => 'cantidad', 'items.*.unit_price' => 'precio', 'discount_value' => 'descuento', 'discount_reason' => 'motivo del descuento'];
    }
}