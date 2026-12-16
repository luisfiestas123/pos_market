<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Services\ProductCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Formulario rápido: se guarda un producto por color. El nombre y los códigos se arman solos si no vienen escritos.
 * «origin» dice si la pieza se fabricó (made) o se compró para revender (bought).
 */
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
            'origin' => ['nullable', Rule::in(['made', 'bought'])],
            'type_name' => ['nullable', 'string', 'max:100'],
            'detail' => ['nullable', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'igv_affectation' => ['required', Rule::in(['10', '20', '30'])],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0.01'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0.01', ...($price > 0 ? ['lte:sale_price'] : [])],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'colors' => ['required', 'array', 'min:1', 'max:30'],
            'colors.*.color' => [$this->input('origin') === 'bought' ? 'nullable' : 'required', 'string', 'max:40'],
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
                $repeated = $colors->map(fn ($c) => mb_strtoupper(trim((string) ($c[$field] ?? ''))))->duplicates()->first();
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
                $validator->errors()->add('colors', "Uno de los códigos de barras ya lo usa «{$used->name}». Si entraron más, regístralo en Entrada al almacén.");
            }
            // Evita tener dos veces la misma pieza (también frena un segundo toque en «Guardar»)
            if ($this->input('origin')) {
                $names = $colors->map(fn ($c) => trim(trim($this->input('name')).' '.trim((string) ($c['color'] ?? ''))));
                foreach (Product::whereIn('name', $names)->pluck('name') as $name) {
                    $validator->errors()->add('colors', "«{$name}» ya existe. Si entraron más, regístralo en Entrada al almacén.");
                }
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
            'name.required' => $this->input('origin') === 'bought' ? 'Escribe qué compraste.' : 'Toca qué pieza es.',
            'sale_price.required' => 'Escribe el precio de venta.',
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
        $fitments = $this->cleanFitments();
        $bought = $this->input('origin') === 'bought';
        $type = $this->text('type_name');

        $name = $this->text('name');
        if ($name === '' && ! $bought && $type !== '') {
            $name = implode(' ', array_filter([$type, $this->text('detail'), $this->motorcycles($fitments)], fn ($part) => $part !== ''));
        }

        // Un accesorio puede no tener color: se guarda un solo producto
        $colors = array_values(array_filter((array) $this->input('colors'), 'is_array'));
        if ($bought && $colors === []) {
            $colors = [['color' => null, 'stock' => $this->input('stock')]];
        }
        if (count($colors) === 1 && $this->text('barcode') !== '' && blank($colors[0]['barcode'] ?? null)) {
            $colors[0]['barcode'] = $this->text('barcode');
        }

        $codes = [];
        foreach ($colors as &$c) {
            if (blank($c['code'] ?? null) && $name !== '') {
                $c['code'] = ProductCode::make($type, (string) ($bought || ! $fitments ? ($bought ? $name : $this->text('detail')) : $fitments[0]['model']), is_string($c['color'] ?? null) ? $c['color'] : null, $codes);
            }
            $codes[] = is_string($c['code'] ?? null) ? $c['code'] : '';
        }
        unset($c);

        $this->merge([
            'fitments' => $fitments,
            'name' => $name ?: null,
            'colors' => $colors,
            'igv_affectation' => $this->input('igv_affectation') ?: '10',
            'cost_price' => $this->input('cost_price') ?: 0,
            'min_stock' => $this->input('min_stock') ?: 0,
            'auto_barcode' => $this->boolean('auto_barcode'),
        ]);
    }

    private function text(string $key): string
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : '';
    }

    /** «Bross 125 2018–2022» o «Bross/NXR». Los años solo si es una sola moto, para que el nombre no sea larguísimo. */
    private function motorcycles(array $fitments): string
    {
        $models = implode('/', array_unique(array_filter(array_column($fitments, 'model'))));
        if (count($fitments) !== 1) {
            return $models;
        }
        ['year_from' => $from, 'year_to' => $to] = $fitments[0];

        return trim($models.' '.implode('–', array_unique(array_filter([$from, $to]))));
    }
}
