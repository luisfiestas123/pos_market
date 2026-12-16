<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el acceso se controla con el middleware de rol
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'origin' => ['nullable', Rule::in(['made', 'bought'])],
            'notes' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto.',
            'items.*.product_id.exists' => 'Uno de los productos ya no existe.',
            'items.*.quantity.required' => 'Escribe la cantidad de cada producto.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor que cero.',
        ];
    }
}
