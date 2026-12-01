<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // protegido por el middleware role:admin
    }

    public function rules(): array
    {
        return [
            'preset' => ['required', 'string', Rule::in(array_keys(config('assistant.presets')))],
            'driver' => ['required', Rule::in(['anthropic', 'openai_compatible'])],
            'base_url' => ['required', 'url:http,https', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['boolean'],
            'model' => ['required', 'string', 'max:150'],
            'max_tokens' => ['required', 'integer', 'between:256,8192'],
            'temperature' => ['nullable', 'numeric', 'between:0,2'],
            'max_tokens_param' => ['required', Rule::in(['max_tokens', 'max_completion_tokens', 'none'])],
            'extra_headers' => ['nullable', 'string', 'max:2000', function (string $attr, mixed $value, \Closure $fail) {
                foreach (preg_split('/\r\n|\r|\n/', (string) $value) as $line) {
                    if (trim($line) !== '' && ! preg_match('/^[A-Za-z0-9-]+:\s*\S.*$/', trim($line))) {
                        $fail('Cada cabecera debe tener el formato "Nombre: valor", una por línea.');
                    }
                }
            }],
            'share_customer_names' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'clear_api_key' => $this->boolean('clear_api_key'),
            'share_customer_names' => $this->boolean('share_customer_names'),
            'base_url' => rtrim(trim((string) $this->input('base_url')), '/'),
            'model' => trim((string) $this->input('model')),
        ]);
    }

    /** @return array<string,string> */
    public function headersArray(): array
    {
        $headers = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $this->input('extra_headers')) as $line) {
            if (trim($line) !== '' && str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[trim($name)] = trim($value);
            }
        }

        return $headers;
    }
}
