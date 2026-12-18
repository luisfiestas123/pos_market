<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductFitment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Revisa las filas del Excel y crea los productos que están bien. Los que ya existen no se tocan. */
class ProductImport
{
    public function __construct(private ProductModelService $models, private ProductSuggestions $suggestions) {}

    /** Lo que ya hay en el sistema, para comparar. */
    public function known(): array
    {
        $names = $groups = $codes = [];
        foreach (Product::query()->toBase()->whereNull('deleted_at')->get(['name', 'color', 'variant_group']) as $p) {
            $names[ProductSheet::key($p->name)] = true;
            if ($p->variant_group) {
                $groups[ProductSheet::key(self::withoutColor($p->name, $p->color))] = $p->variant_group;
            }
        }
        // Incluye los eliminados: su código sigue ocupado
        foreach (Product::withTrashed()->toBase()->get(['name', 'code', 'barcode']) as $p) {
            foreach (array_filter([$p->code, $p->barcode]) as $code) {
                $codes[mb_strtoupper($code)] = $p->name;
            }
        }

        return compact('names', 'groups', 'codes') + [
            'types' => $this->suggestions->types(), 'colors' => $this->suggestions->colors(), 'motos' => $this->suggestions->motorcycles(),
        ];
    }

    /**
     * @param  array<int,array<string,int|float|string|null>>  $rows  lo que devuelve ProductSheet::rows()
     * @return array{items:array<int,array<string,mixed>>,new:array<string,array<int,string>>}
     */
    public function review(array $rows, array $known): array
    {
        $index = fn (array $values) => collect($values)->filter()->mapWithKeys(fn ($v) => [ProductSheet::key((string) $v) => (string) $v])->all();
        $seen = [
            'type' => $index($known['types']), 'color' => $index($known['colors']),
            'brand' => $index(array_column($known['motos'], 'brand')), 'model' => $index(array_column($known['motos'], 'model')),
        ];
        $brandOf = [];
        foreach ($known['motos'] as $m) {
            if (filled($m['brand'])) {
                $brandOf[ProductSheet::key($m['model'])][ProductSheet::key($m['brand'])] = $m['brand'];
            }
        }
        // «mascara», «MÁSCARA» y «Máscara» quedan escritos igual. Lo que aparece por primera vez se avisa, por si es un error de tipeo
        $new = [];
        $same = function (string $list, string $value) use (&$seen, &$new): string {
            $key = ProductSheet::key($value);
            if ($value !== '' && ! isset($seen[$list][$key])) {
                $seen[$list][$key] = $value;
                $new[$list][] = $value;
            }

            return $seen[$list][$key] ?? $value;
        };

        $items = $usedNames = $usedCodes = [];
        foreach ($rows as $n => $row) {
            $errors = $warnings = [];
            foreach ($row as $key => $value) {
                if (is_string($value) && preg_match('/^#(REF|N\/A|VALUE|NAME|DIV|NUM|NULL|¡|¿)/u', $value)) {
                    $errors[] = 'La columna «'.ProductSheet::COLUMNS[$key][0].'» tiene un error de Excel: '.$value;
                    $row[$key] = null;
                }
            }
            $text = fn (string $key) => is_float($row[$key]) && floor($row[$key]) === $row[$key] ? number_format($row[$key], 0, '', '') : trim((string) $row[$key]);
            foreach (['type' => 100, 'detail' => 80, 'color' => 40, 'name' => 200, 'barcode' => 50] as $key => $max) {
                if (mb_strlen($text($key)) > $max) {
                    $errors[] = '«'.ProductSheet::COLUMNS[$key][0]."» es muy largo (máximo {$max} letras).";
                }
            }

            $type = $same('type', $text('type'));
            $color = $text('color');
            if (str_contains($color, ',')) {
                $errors[] = 'Escribe un solo color por fila. Si la pieza tiene dos tonos, usa Rojo/Negro.';
            } else {
                $color = $same('color', $color);
            }
            $fitments = $this->fitments($text('brand'), $text('model'), $row['year_from'], $row['year_to'], $brandOf, $same, $errors);

            $base = $text('name') !== ''
                ? self::withoutColor($text('name'), $color)
                : implode(' ', array_filter([$type, $text('detail'), ProductFitment::summary($fitments)], fn ($part) => $part !== ''));
            if ($type === '' && $text('name') === '') {
                $errors[] = 'Falta la pieza o tipo.';
            }
            if (mb_strlen($base) > 200) {
                $errors[] = 'El nombre queda muy largo: escribe uno más corto en «Nombre propio».';
            }
            $name = trim("{$base} {$color}");

            $price = $this->money($row['price'], 'El precio de venta', $errors);
            $wholesale = $this->money($row['wholesale'], 'El precio por mayor', $errors);
            $cost = $this->money($row['cost'], 'El costo', $errors);
            if ($row['price'] === null || $price === 0.0) {
                $errors[] = 'Falta el precio de venta.';
            }
            if ($price && $wholesale && $wholesale > $price) {
                $errors[] = 'El precio por mayor es más alto que el precio de venta.';
            }
            if ($price && $cost && $cost > $price) {
                $warnings[] = 'El costo es más alto que el precio de venta.';
            }
            $stock = $this->whole($row['stock'], '«Cuántas hay»', $errors);
            $min = $this->whole($row['min'], '«Avisar si quedan»', $errors);

            $barcode = $text('barcode');
            if (preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $barcode)) {
                $errors[] = 'Excel recortó el código de barras. Escríbelo de nuevo con la columna en formato Texto, o déjalo vacío.';
            }

            // Primero si ya existe: al volver a subir el mismo Excel no se repite nada
            $nameKey = ProductSheet::key($name);
            $exists = ! $errors && isset($known['names'][$nameKey]);
            if ($nameKey !== '' && ! $exists) {
                if (isset($usedNames[$nameKey])) {
                    $errors[] = "Está repetido: es igual a la fila {$usedNames[$nameKey]}. Cambia el color o el detalle, o borra una de las dos.";
                }
                if ($barcode !== '') {
                    $code = mb_strtoupper($barcode);
                    if (isset($known['codes'][$code])) {
                        $errors[] = "El código de barras ya lo usa «{$known['codes'][$code]}».";
                    } elseif (isset($usedCodes[$code])) {
                        $errors[] = "El código de barras es el mismo de la fila {$usedCodes[$code]}.";
                    }
                    $usedCodes[$code] ??= $n;
                }
                $usedNames[$nameKey] ??= $n;
            }

            $items[] = [
                'row' => $n, 'status' => $errors ? 'error' : ($exists ? 'exists' : 'ready'), 'errors' => $errors, 'warnings' => $warnings,
                'name' => $name, 'base' => $base, 'type' => $type, 'color' => $color, 'fitments' => $fitments,
                'price' => $price, 'wholesale' => $wholesale ?: null, 'cost' => $cost ?? 0.0, 'stock' => $stock ?? 0, 'min' => $min ?? 0, 'barcode' => $barcode,
                'subject' => $fitments[0]['model'] ?? ($text('detail') ?: ($text('name') ?: $base)),
            ];
        }

        return ['items' => $items, 'new' => $new];
    }

    /** Crea todos los que están bien, o ninguno si algo falla. @param array<int,array<string,mixed>> $items */
    public function create(array $items, array $known, User $user): Collection
    {
        $ready = collect($items)->where('status', 'ready');
        $groups = $known['groups'];

        return DB::transaction(function () use ($ready, $user, &$groups) {
            // Primero los que traen código de barras, para que uno generado no ocupe ese número
            return $ready->sortBy(fn ($i) => $i['barcode'] === '' ? 1 : 0)->map(function (array $i) use ($user, &$groups) {
                $product = $this->models->create([
                    'variant_group' => $groups[ProductSheet::key($i['base'])] ??= (string) Str::uuid(),
                    'type_name' => $i['type'], 'name' => $i['base'], 'fitments' => $i['fitments'], 'igv_affectation' => '10', 'auto_barcode' => true,
                    'sale_price' => $i['price'], 'wholesale_price' => $i['wholesale'], 'cost_price' => $i['cost'], 'min_stock' => $i['min'],
                    'colors' => [[
                        'color' => $i['color'], 'stock' => $i['stock'], 'barcode' => $i['barcode'] ?: null,
                        'code' => ProductCode::make($i['type'], $i['subject'], $i['color']),
                    ]],
                ], $user)->first();

                return ['row' => $i['row'], 'id' => $product->id, 'stock' => $i['stock']];
            })->sortBy('row')->values();
        });
    }

    private function fitments(string $brands, string $models, $from, $to, array &$brandOf, callable $same, array &$errors): array
    {
        $split = fn (string $v) => array_values(array_filter(array_map('trim', explode('/', $v)), fn ($p) => $p !== ''));
        [$brands, $models] = [$split($brands), $split($models)];
        $from = $this->year($from, '«Año desde»', $errors);
        $to = $this->year($to, '«Año hasta»', $errors);

        if (! $models) {
            if ($brands || $from || $to) {
                $errors[] = 'Falta el modelo de la moto.';
            }

            return [];
        }
        if ($from && $to && $to < $from) {
            $errors[] = 'El año final es anterior al inicial.';
        }
        if (count($brands) > 1 && count($brands) !== count($models)) {
            $errors[] = 'Escribe una marca por cada modelo, en el mismo orden, o una sola para todos.';
        }
        if (count($models) > 20) {
            $errors[] = 'Son demasiadas motos para un producto (máximo 20).';
        }

        $rows = [];
        foreach ($models as $i => $model) {
            $brand = $brands[$i] ?? (count($brands) === 1 ? $brands[0] : '');
            if (mb_strlen($model) > 80 || mb_strlen($brand) > 60) {
                $errors[] = 'La marca o el modelo de la moto es muy largo.';
            }
            $model = $same('model', $model);
            $key = ProductSheet::key($model);
            if ($brand !== '') {
                $brand = $same('brand', $brand);
                $brandOf[$key][ProductSheet::key($brand)] = $brand;
            } elseif (count($brandOf[$key] ?? []) === 1) {
                $brand = reset($brandOf[$key]);
            }
            $rows[] = ['brand' => $brand ?: null, 'model' => $model, 'year_from' => $from, 'year_to' => $to];
        }

        return $rows;
    }

    /** Acepta 260, 260.5, «S/ 1,200.50» y «260,50». */
    private function money($value, string $label, array &$errors): ?float
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $clean = (string) preg_replace('/^S\/?\.?\s*|\s+/iu', '', $value);
            $clean = preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean) ? str_replace(',', '', $clean) : str_replace(',', '.', $clean);
            $value = preg_match('/^\d+(\.\d+)?$/', $clean) ? (float) $clean : null;
        }
        if ($value === null || $value < 0 || $value > 999999) {
            $errors[] = "{$label} no es válido. Escribe solo el número, por ejemplo 260.50";

            return null;
        }

        return round((float) $value, 2);
    }

    private function whole($value, string $label, array &$errors, int $min = 0, int $max = 99999, string $hint = 'debe ser un número entero, desde 0.'): ?int
    {
        if ($value === null) {
            return null;
        }
        if (! is_numeric($value) || floor((float) $value) !== (float) $value || $value < $min || $value > $max) {
            $errors[] = "{$label} {$hint}";

            return null;
        }

        return (int) $value;
    }

    private function year($value, string $label, array &$errors): ?int
    {
        return $this->whole($value, $label, $errors, 1950, 2100, 'debe ser un año de cuatro números, por ejemplo 2018.');
    }

    private static function withoutColor(string $name, ?string $color): string
    {
        $color = trim((string) $color);
        $cut = mb_strlen($name) - mb_strlen($color);

        return $color !== '' && $cut > 1 && ProductSheet::key(mb_substr($name, $cut)) === ProductSheet::key($color) && mb_substr($name, $cut - 1, 1) === ' '
            ? trim(mb_substr($name, 0, $cut)) : trim($name);
    }
}
