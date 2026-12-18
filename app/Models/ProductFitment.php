<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Moto en la que entra un producto. */
class ProductFitment extends Model
{
    protected $fillable = ['product_id', 'brand', 'model', 'year_from', 'year_to'];

    protected $casts = ['year_from' => 'integer', 'year_to' => 'integer'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** «Honda Bross 2018–2022», «Honda Bross desde 2018» o «Honda Bross». */
    public function label(): string
    {
        return trim(trim("{$this->brand} {$this->model}").' '.self::years($this->year_from, $this->year_to));
    }

    /** «2018–2022», «2018», «desde 2018», «hasta 2015» o vacío si entra en todos los años. */
    public static function years($from, $to): string
    {
        return match (true) {
            $from && $to => (string) $from === (string) $to ? (string) $from : "{$from}–{$to}",
            (bool) $from => "desde {$from}",
            (bool) $to => "hasta {$to}",
            default => '',
        };
    }

    /** Motos para el nombre: «Bross 125 2018–2022», «Bross desde 2018» o «Bross/NXR». Los años van si son los mismos para todas. */
    public static function summary(array $fitments): string
    {
        $models = implode('/', array_unique(array_filter(array_column($fitments, 'model'))));
        $years = array_unique(array_map(fn ($f) => self::years($f['year_from'], $f['year_to']), $fitments));

        return trim($models.' '.(count($years) === 1 ? reset($years) : ''));
    }

    /** Texto para el buscador: escribe todos los años del rango, así «bross 2020» encuentra «Bross 2018–2022». */
    public function searchText(): string
    {
        $from = $this->year_from ?: $this->year_to;
        $to = $this->year_to ?: ($this->year_from ? max($this->year_from, (int) date('Y') + 5) : null);

        return trim("{$this->brand} {$this->model} ".($from ? implode(' ', range($from, $to)) : ''));
    }
}
