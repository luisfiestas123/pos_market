<?php

namespace App\Services\Printing;

/**
 * Reparte el contenido de un sticker en el espacio que hay, para cualquier medida de rollo.
 * Si no entra todo, deja fuera primero la fecha, luego la tienda, la moto o categoría y la segunda línea del nombre.
 * El código de barras se lleva el espacio que sobra.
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

        $heightMm = $sc->heightMm();
        $margin = (int) round(min(2.0, max(1.0, $heightMm * 0.04)) * $dpm);
        $x = max(0, $left + $margin + (int) round((float) ($sc->offsetXmm()) * $dpm));
        $width = $sc->dots($sc->widthMm()) - 2 * $margin;
        $top = max(0, $margin + (int) round((float) $sc->offsetYmm() * $dpm));
        $bottom = $sc->dots($heightMm) - $margin;

        // Tamaño de letra según el alto del sticker (en mm), para que quepa en rollos chicos
        $f = max(0.55, min(1.3, $heightMm / 50));
        $mm = fn (float $v) => (int) round($v * $f * $dpm);
        $gap = max(2, $mm(0.6));

        $nameH = $mm(3.2);
        $nameLines = EscPos::wrap((string) $label['name'], max(1, intdiv($width, $sc->charWidth($nameH))));
        $rows = [];
        if ($on('show_store') && ($label['store'] ?? '') !== '') {
            $rows['store'] = [$label['store'], $mm(2.6)];
        }
        if ($on('show_datetime')) {
            $rows['date'] = ['Impreso: '.$label['printed_at'], max(12, $mm(1.6))];
        }
        if ($on('show_name')) {
            $rows['name1'] = [$nameLines[0] ?? '', $nameH];
            if (isset($nameLines[1])) {
                $rows['name2'] = [$nameLines[1], $nameH];
            }
        }
        if ($on('show_category') && ($label['detail'] ?? '') !== '') {
            $rows['detail'] = [$label['detail_title'].': '.$label['detail'], $mm(2.6)];
        }
        $priceH = $on('show_price') ? $mm(4.2) : 0;
        $readable = $on('show_code');
        $codeH = $readable ? $sc->readableHeight() : 0;
        $barMin = max(3 * $dpm, $mm(5));
        $barMax = $mm(12.5);

        // Lo que no entra se deja fuera, empezando por lo menos importante
        $used = fn () => array_sum(array_map(fn ($r) => $r[1] + $gap, $rows));
        foreach (['date', 'store', 'detail', 'name2'] as $drop) {
            if ($top + $used() + $barMin + $codeH + ($priceH ? $priceH + $gap : 0) <= $bottom) {
                break;
            }
            unset($rows[$drop]);
        }

        $y = $top;
        foreach ($rows as [$text, $h]) {
            $y += $sc->text($x, $y, $width, $h, $text) + $gap;
        }

        $value = LabelScript::plain($item['value']);
        $barH = max($barMin, min($barMax, $bottom - $y - $codeH - ($priceH ? $priceH + $gap : 0) - $gap));
        $narrow = max(1, intdiv($dpm, 4));
        while ($narrow > 1 && LabelScript::code128Width($value, $narrow) > $width) {
            $narrow--;
        }
        $barX = $x + max(0, intdiv($width - LabelScript::code128Width($value, $narrow), 2));
        $sc->barcode($barX, $y, $barH, $narrow, $readable, $value);
        $y += $barH + $codeH + $gap;

        if ($priceH) {
            $sc->text($x, $y, $width, $priceH, $label['price']);
        }
    }
}
