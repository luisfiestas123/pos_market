<?php

namespace App\Services\Printing;

/**
 * Reparte el contenido de un sticker en todo el espacio que hay, para cualquier medida de rollo.
 * Busca el tamaño de letra más grande con el que entra todo, deja márgenes parejos y reparte el aire sobrante.
 * Si ni con la letra más chica entra, deja fuera primero la fecha, luego la tienda, la moto o categoría
 * y la segunda línea del nombre.
 */
class LabelLayout
{
    /**
     * Arma todos los stickers. Con una sola columna, cada producto se imprime una vez y se repite;
     * con varias por fila, se llenan las filas en orden.
     *
     * @param  array<int,array{label:array<string,string>,value:string,qty:int}>  $items
     * @param  array<string,bool>  $flags  show_store, show_datetime, show_name, show_category, show_code, show_price
     */
    public static function render(LabelScript $script, array $items, array $flags): string
    {
        $script->setup();
        $cols = $script->cols();
        $step = $script->dots($script->widthMm() + $script->colGapMm());

        if ($cols === 1) {
            foreach ($items as $item) {
                $script->begin();
                self::draw($script, 0, $item, $flags);
                $script->end($item['qty']);
            }

            return $script->get();
        }

        $all = [];
        foreach ($items as $item) {
            for ($i = 0; $i < $item['qty']; $i++) {
                $all[] = $item;
            }
        }
        foreach (array_chunk($all, $cols) as $row) {
            $script->begin();
            foreach ($row as $i => $item) {
                self::draw($script, $i * $step, $item, $flags);
            }
            $script->end();
        }

        return $script->get();
    }

    /** Dibuja un sticker cuyo borde izquierdo está en $left (puntos). */
    private static function draw(LabelScript $sc, int $left, array $item, array $flags): void
    {
        $dpm = $sc->dpm();
        $label = $item['label'];
        $on = fn (string $k) => (bool) ($flags[$k] ?? true);

        // Márgenes: 6 % del lado más corto, entre 1,5 y 4 mm
        $short = min($sc->widthMm(), $sc->heightMm());
        $margin = (int) round(max(1.5, min(4.0, $short * 0.06)) * $dpm);
        $x = max(0, $left + $margin + (int) round($sc->offsetXmm() * $dpm));
        $width = $sc->dots($sc->widthMm()) - 2 * $margin;
        $top = max(0, $margin + (int) round($sc->offsetYmm() * $dpm));
        $avail = $sc->dots($sc->heightMm()) - 2 * $margin;

        $value = LabelScript::plain($item['value']);
        $type = ($item['type'] ?? 'code128') === 'ean13' && preg_match('/^\d{13}$/', $value) ? 'ean13' : 'code128';
        $texts = [
            'store' => $on('show_store') ? (string) ($label['store'] ?? '') : '',
            'date' => $on('show_datetime') ? 'Impreso: '.$label['printed_at'] : '',
            'name' => $on('show_name') ? (string) $label['name'] : '',
            'detail' => $on('show_category') && ($label['detail'] ?? '') !== '' ? $label['detail_title'].': '.$label['detail'] : '',
            'code' => $on('show_code') ? $value : '',
            'value' => $value,
            'price' => $on('show_price') ? (string) $label['price'] : '',
        ];

        // Se prueba de la letra más grande a la más chica hasta que todo entre en el alto disponible
        // Si no entra todo, se quita primero la tienda, luego la moto o categoría, la segunda línea del nombre y la fecha
        $dropOrder = ['store', 'detail', 'name2', 'date'];
        // Primero se prefiere quitar datos antes que bajar de una letra legible (2,5 mm); solo al final se achica más
        $plan = null;
        foreach ([2.5, 1.2] as $minMm) {
            for ($dropped = 0; $dropped <= count($dropOrder) && ! $plan; $dropped++) {
                $skip = array_slice($dropOrder, 0, $dropped);
                for ($u = (int) round(min(9.0, $sc->heightMm() / 5) * $dpm); $u >= (int) round($minMm * $dpm); $u--) {
                    $try = self::plan($sc, $texts, $skip, $u, $width, $type, $margin);
                    if ($try['height'] <= $avail) {
                        $plan = $try;
                        break;
                    }
                }
            }
            if ($plan) {
                break;
            }
        }
        $plan ??= self::plan($sc, $texts, $dropOrder, (int) round(1.2 * $dpm), $width, $type, $margin);

        // El aire que sobra se reparte entre los bloques (con un tope, para que no queden muy separados)
        $rows = $plan['rows'];
        $joints = count(array_filter(array_slice($rows, 1), fn ($r) => empty($r['tight'])));
        $extra = max(0, $avail - $plan['height']);
        $spread = $joints > 0 ? min(intdiv($extra, $joints), (int) round(4 * $dpm)) : 0;
        $y = $top + intdiv(max(0, $extra - $spread * $joints), 2);

        foreach ($rows as $i => $row) {
            if ($row['type'] === 'barcode') {
                $barX = $x + max(0, intdiv($width - LabelScript::symbolWidth($value, $row['narrow'], $type), 2));
                $sc->barcode($barX, $y, $row['h'], $row['narrow'], false, $value, $type);
            } else {
                $sc->text($x, $y, $width, $row['ask'], $row['text']);
            }
            $y += $row['h'] + (empty($rows[$i + 1]['tight']) ? $plan['gap'] + $spread : 2);
        }
    }

    /**
     * Calcula las filas y su alto total con la unidad de letra $u (puntos).
     *
     * @return array{rows:array<int,array<string,mixed>>,height:int,gap:int}
     */
    private static function plan(LabelScript $sc, array $texts, array $skip, int $u, int $width, string $type = 'code128', int $margin = 0): array
    {
        $dpm = $sc->dpm();
        $gap = max(2, (int) round($u * 0.25));
        $rows = [];

        // Alto de letra más grande (hasta $want) con el que el texto entra a lo ancho
        $fit = function (string $text, float $want) use ($sc, $width): int {
            $len = max(1, mb_strlen($text));
            $h = max(8, (int) round($want));
            while ($h > 8 && $sc->charWidth($h) * $len > $width) {
                $h--;
            }

            return $h;
        };
        $add = function (string $text, int $ask) use (&$rows, $sc) {
            $rows[] = ['type' => 'text', 'text' => $text, 'ask' => $ask, 'h' => $sc->fontHeight($ask)];
        };

        if ($texts['store'] !== '' && ! in_array('store', $skip, true)) {
            $add($texts['store'], $fit($texts['store'], $u * 0.8));
        }
        if ($texts['date'] !== '' && ! in_array('date', $skip, true)) {
            $add($texts['date'], $fit($texts['date'], $u * 0.5));
        }
        if ($texts['name'] !== '') {
            $nameH = (int) round($u * 1.1);
            $chars = max(1, intdiv($width, $sc->charWidth($nameH)));
            // En una sola línea va todo lo que entre del nombre; en dos, partido por palabras
            $lines = in_array('name2', $skip, true)
                ? [mb_substr($texts['name'], 0, $chars)]
                : array_slice(EscPos::wrap($texts['name'], $chars), 0, 2);
            foreach ($lines as $line) {
                $add($line, $nameH);
            }
        }
        if ($texts['detail'] !== '' && ! in_array('detail', $skip, true)) {
            $add($texts['detail'], $fit($texts['detail'], $u * 0.8));
        }

        // Código de barras: tan alto como 2,2 letras y tan ancho como permita el sticker (barras de 1 a 4 puntos),
        // dejando a cada lado el margen en blanco que necesita la pistola para leerlo (puede usar el margen del sticker)
        $value = LabelScript::plain($texts['value']);
        $fits = fn (int $n) => LabelScript::symbolWidth($value, $n, $type) <= $width
            && LabelScript::symbolWidth($value, $n, $type) + 2 * LabelScript::quietZone($n, $type) <= $width + 2 * $margin;
        $narrow = max(1, intdiv($dpm, 2));
        while ($narrow > 1 && ! $fits($narrow)) {
            $narrow--;
        }
        if (! $fits(1) && LabelScript::symbolWidth($value, 1, $type) > $width) {
            throw new PrinterException("El código «{$value}» es muy largo para un sticker de {$sc->widthMm()} mm de ancho: no se podría leer. "
                .'Genérale un código de barras al producto (Productos → «Generar códigos de barras») o usa un rollo más ancho.');
        }
        $rows[] = ['type' => 'barcode', 'narrow' => $narrow, 'h' => max(3 * $dpm, min(30 * $dpm, (int) round($u * 2.2)))];

        if ($texts['code'] !== '') {
            $add($texts['code'], $fit($texts['code'], $u * 0.65));
            $rows[count($rows) - 1]['tight'] = true; // pegado a las barras
        }
        if ($texts['price'] !== '') {
            $add($texts['price'], $fit($texts['price'], $u * 1.6));
        }

        $height = array_sum(array_column($rows, 'h')) + $gap * (count($rows) - 1);

        return ['rows' => $rows, 'height' => $height, 'gap' => $gap];
    }
}
