<?php

namespace App\Http\Requests\Concerns;

/** Motos compatibles: las usan el formulario de producto y el de modelo con colores. */
trait ValidatesFitments
{
    protected function fitmentRules(): array
    {
        return [
            'fitments' => ['nullable', 'array', 'max:20'],
            'fitments.*.brand' => ['nullable', 'string', 'max:60'],
            'fitments.*.model' => ['required', 'string', 'max:80'],
            'fitments.*.year_from' => ['nullable', 'integer', 'between:1950,2100'],
            'fitments.*.year_to' => ['nullable', 'integer', 'between:1950,2100', function ($attribute, $value, $fail) {
                $from = $this->input(str_replace('year_to', 'year_from', $attribute));
                if ($from && (int) $value < (int) $from) {
                    $fail('El año final de la moto no puede ser anterior al inicial.');
                }
            }],
        ];
    }

    protected function fitmentMessages(): array
    {
        return [
            'fitments.*.model.required' => 'Escribe el modelo de cada moto compatible.',
            'fitments.*.year_from.*' => 'El año de la moto no es válido.',
            'fitments.*.year_to.integer' => 'El año de la moto no es válido.',
            'fitments.*.year_to.between' => 'El año de la moto no es válido.',
        ];
    }

    /** Las filas que quedaron vacías no cuentan. */
    protected function cleanFitments(): array
    {
        $keys = ['brand', 'model', 'year_from', 'year_to'];

        return collect((array) $this->input('fitments'))
            ->filter(fn ($row) => is_array($row))
            ->map(fn ($row) => collect($keys)->mapWithKeys(fn ($k) => [$k => isset($row[$k]) && is_scalar($row[$k]) && trim((string) $row[$k]) !== '' ? trim((string) $row[$k]) : null])->all())
            ->filter(fn ($row) => array_filter($row, fn ($v) => $v !== null) !== [])
            ->values()->all();
    }
}
