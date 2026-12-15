<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    use Concerns\ValidatesFitments;

    public function authorize(): bool
    {
        return true; // el acceso se controla con el middleware de rol
    }

    public function rules(): array
    {
        $id = $this->route('product')?->id;

        return [
            'category_id' => ['nullable', 'exists:categories,id'],
            'code' => ['required', 'string', 'max:50', Rule::unique('products', 'code')->ignore($id)],
            'barcode' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit_code' => ['required', 'string', 'max:4'],
            'igv_affectation' => ['required', Rule::in(['10', '20', '30'])],
            'cost_price' => ['required', 'numeric', 'min:0'],
            // Un producto importado puede quedar en 0 mientras esté inactivo
            'sale_price' => ['required', 'numeric', $this->boolean('is_active') ? 'min:0.01' : 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0.01', ...((float) $this->input('sale_price') > 0 ? ['lte:sale_price'] : [])],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_image' => ['boolean'],
            'color' => ['nullable', 'string', 'max:40'],
            'apply_to_colors' => ['boolean'],
        ] + ($this->has('fitments_present') ? $this->fitmentRules() : []);
    }

    public function messages(): array
    {
        return [
            'sale_price.min' => 'Un producto activo debe tener un precio de venta mayor que cero.',
            'wholesale_price.lte' => 'El precio por mayor no puede ser más alto que el precio de venta.',
            'wholesale_price.min' => 'El precio por mayor debe ser mayor que cero (o déjalo vacío).',
            'image.image' => 'El archivo debe ser una imagen.',
            'image.mimes' => 'Solo se permiten imágenes JPG, PNG o WebP.',
            'image.max' => 'La imagen no puede superar los 4 MB.',
            'image.uploaded' => 'No se pudo subir la imagen. Prueba con una que pese menos de 4 MB.',
        ] + $this->fitmentMessages();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'track_stock' => $this->boolean('track_stock'),
            'is_active' => $this->boolean('is_active'),
            'remove_image' => $this->boolean('remove_image'),
            'min_stock' => $this->input('min_stock') ?: 0,
            'apply_to_colors' => $this->boolean('apply_to_colors'),
        ] + ($this->has('fitments_present') ? ['fitments' => $this->cleanFitments()] : []));
    }
}
