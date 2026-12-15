<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Un modelo con varios colores: se guarda un producto por color. */
class ProductModelRequest extends FormRequest
{
    use Concerns\ValidatesFitments;

    public function authorize(): bool
    {
        return true; // el acceso se controla con el middleware de rol
    }

    public function rules(): array
    {
        $price = (float) $this->input('sale_price');

        return [
            'name' => ['required', 'string', 'max:200'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'igv_affectation' => ['required', Rule::in(['10', '20', '30'])],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0.01'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0.01', ...($price > 0 ? ['lte:sale_price'] : [])],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'colors' => ['required', 'array', 'min:1', 'max:30'],
            'colors.*.color' => ['required', 'string', 'max:40'],
            'colors.*.code' => ['required', 'string', 'max:50'],
            'colors.*.barcode' => ['nullable', 'string', 'max:50'],
            'auto_barcode' => ['boolean'],
            'colors.*.sale_price' => ['nullable', 'numeric', 'min:0.01'],
            'colors.*.stock' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ] + $this->fitmentRules();
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $colors = collect($this->input('colors'));

            foreach (['code' => 'El código', 'color' => 'El color'] as $field => $label) {
                $repeated = $colors->map(fn ($c) => mb_strtoupper(trim($c[$field])))->duplicates()->first();
                if ($repeated !== null) {
                    $validator->errors()->add('colors', "{$label} «{$repeated}» está repetido.");
                }
            }
            // Incluye los eliminados: su código sigue ocupado
            foreach (Product::withTrashed()->whereIn('code', $colors->pluck('code')->map(fn ($c) => trim($c)))->pluck('code') as $code) {
                $validator->errors()->add('colors', "El código «{$code}» ya lo usa otro producto.");
            }
            // El lector no debe encontrar dos productos con el mismo código
            $barcodes = $colors->pluck('barcode')->map(fn ($b) => trim((string) $b))->filter(fn ($b) => $b !== '');
            foreach ($barcodes->duplicates()->unique() as $barcode) {
                $validator->errors()->add('colors', "El código de barras «{$barcode}» está repetido.");
            }
            foreach (Product::withTrashed()->where(fn ($q) => $q->whereIn('barcode', $barcodes)->orWhereIn('code', $barcodes))->get(['name']) as $used) {
                $validator->errors()->add('colors', "Uno de los códigos de barras ya lo usa «{$used->name}».");
            }
            $wholesale = (float) $this->input('wholesale_price');
            foreach ($colors as $c) {
                if ($wholesale > 0 && (float) ($c['sale_price'] ?? 0) > 0 && (float) $c['sale_price'] < $wholesale) {
                    $validator->errors()->add('colors', "El precio del color «{$c['color']}» es menor que el precio por mayor.");
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'colors.required' => 'Agrega al menos un color.',
            'colors.*.color.required' => 'Escribe el nombre de cada color.',
            'colors.*.code.required' => 'Cada color necesita un código.',
            'colors.*.sale_price.*' => 'El precio de un color no es válido.',
            'colors.*.stock.*' => 'El stock inicial debe ser un número entero, desde 0.',
            'wholesale_price.lte' => 'El precio por mayor no puede ser más alto que el precio de venta.',
            'sale_price.min' => 'El precio de venta debe ser mayor que cero.',
        ] + $this->fitmentMessages();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['fitments' => $this->cleanFitments(), 'min_stock' => $this->input('min_stock') ?: 0, 'auto_barcode' => $this->boolean('auto_barcode')]);
    }
}
