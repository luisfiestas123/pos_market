<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $prefix = ['ticket' => 'T', 'boleta' => 'B', 'factura' => 'F', 'nota_credito' => '[FB]'][$this->input('document_type')] ?? 'T';

        return [
            'document_type' => ['required', Rule::in(['ticket', 'boleta', 'factura', 'nota_credito'])],
            'series' => ['required', 'string', "regex:/^{$prefix}[A-Z0-9]{3}$/", Rule::unique('document_series')
                ->where('branch_id', $this->user()->branch_id)->where('document_type', $this->input('document_type'))],
            'correlative' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['series' => strtoupper((string) $this->input('series'))]);
    }

    public function messages(): array
    {
        return ['series.regex' => 'La serie debe tener 4 caracteres y empezar con T (ticket), B (boleta) o F (factura), según el tipo. La nota de crédito empieza con F o B, igual que el comprobante que anula.'];
    }
}
