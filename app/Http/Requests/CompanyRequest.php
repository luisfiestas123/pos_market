<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ruc' => ['required', 'digits:11'],
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'ubigeo' => ['required', 'digits:6'],
            'department' => ['nullable', 'string', 'max:60'],
            'province' => ['nullable', 'string', 'max:60'],
            'district' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'igv_rate' => ['required', 'numeric', 'between:0,30'],
            'sunat_env' => ['required', Rule::in(['beta', 'production'])],
            'sol_user' => ['nullable', 'string', 'max:50'],
            'sol_password' => ['nullable', 'string', 'max:100'],
            'certificate' => [
                'nullable', 'file', 'max:2048',
                function (string $attr, mixed $file, \Closure $fail) {
                    if (! in_array(strtolower($file->getClientOriginalExtension()), ['pem', 'pfx', 'p12'], true)) {
                        $fail('El certificado debe ser .pem, .pfx o .p12.');
                    }
                },
            ],
            'certificate_password' => ['nullable', 'string', 'max:100'],
        ];
    }
}
