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
        // Sin la letra O (se confunde con el cero). FC… y BC… se reservan para notas de crédito.
        $pattern = [
            'ticket' => 'T[A-NP-Z0-9]{3}',
            'boleta' => 'B[ABD-NP-Z0-9][A-NP-Z0-9]{2}',
            'factura' => 'F[ABD-NP-Z0-9][A-NP-Z0-9]{2}',
            'nota_credito' => '[FB][A-NP-Z0-9]{3}',
        ][$this->input('document_type')] ?? 'T[A-NP-Z0-9]{3}';

        return [
            'document_type' => ['required', Rule::in(['ticket', 'boleta', 'factura', 'nota_credito'])],
            'series' => ['required', 'string', "regex:/^{$pattern}$/", Rule::unique('document_series')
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
        return ['series.regex' => 'La serie debe tener 4 caracteres y empezar con T (ticket), B (boleta) o F (factura), según el tipo. La nota de crédito empieza con F o B, igual que el comprobante que anula. Usa el número 0, no la letra O; las series FC… y BC… son solo para notas de crédito.'];
    }
}
