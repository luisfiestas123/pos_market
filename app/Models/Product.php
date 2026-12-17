<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    /** Unidades SUNAT que admiten cantidades con decimales (peso). Agregar 'LTR' si algún día se vende por litro. */
    public const DECIMAL_UNITS = ['KGM'];

    /** Línea de un pedido que es solo trabajo, sin ninguna pieza (por ejemplo, pintar la moto que trae el cliente). */
    public const SERVICE_CODE = 'SERVICIO';

    protected $fillable = [
        'category_id', 'code', 'barcode', 'name', 'image_path', 'unit_code', 'igv_affectation',
        'cost_price', 'sale_price', 'wholesale_price', 'min_stock', 'track_stock', 'is_active',
        'color', 'variant_group', 'fitment_text',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:4',
            'sale_price' => 'decimal:4',
            'wholesale_price' => 'decimal:4',
            'min_stock' => 'decimal:3',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function service(): self
    {
        $product = static::withTrashed()->firstOrCreate(['code' => self::SERVICE_CODE], [
            'name' => 'Servicio', 'unit_code' => 'ZZ', 'igv_affectation' => '10', 'sale_price' => 0, 'cost_price' => 0, 'track_stock' => false, 'is_active' => true,
        ]);
        if ($product->trashed()) {
            $product->restore();
        }
        if (! $product->is_active || $product->track_stock) {
            $product->update(['is_active' => true, 'track_stock' => false]);
        }

        return $product;
    }

    public function isService(): bool
    {
        return $this->code === self::SERVICE_CODE;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    public function fitments(): HasMany
    {
        return $this->hasMany(ProductFitment::class)->orderBy('id');
    }

    /** Los demás colores del mismo modelo. */
    public function siblings(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->whereNotNull('variant_group')->where('variant_group', $this->variant_group)->whereKeyNot($this->getKey());
    }

    /** @param array<int,array{brand?:?string,model:string,year_from?:int|string|null,year_to?:int|string|null}> $rows */
    public function replaceFitments(array $rows): void
    {
        $this->fitments()->delete();
        $saved = $this->fitments()->createMany($rows);
        $this->setRelation('fitments', $saved);
        $this->update(['fitment_text' => $saved->map->searchText()->implode(' | ') ?: null]);
    }

    /** Motos compatibles en una línea. */
    public function fitmentLabel(): string
    {
        return $this->fitments->map->label()->implode(' · ');
    }

    /** Marca y modelo para la etiqueta: «Yamaha R1» o «Honda Bross, NXR». Los años solo si el nombre no los lleva. */
    public function motorcycleLine(): string
    {
        $years = $this->fitments->map(fn ($f) => ProductFitment::years($f->year_from, $f->year_to))->unique();
        if ($years->count() > 1) {
            return $this->fitmentLabel(); // años distintos por moto: se detalla cada una
        }
        $line = $this->fitments->groupBy(fn ($f) => trim((string) $f->brand))
            ->map(fn ($models, $brand) => trim($brand.' '.$models->pluck('model')->implode(', ')))->implode(' · ');
        $suffix = (string) $years->first();

        return $suffix === '' || str_contains((string) $this->name, $suffix) ? $line : "{$line} {$suffix}";
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function hasWholesalePrice(): bool
    {
        return (float) $this->wholesale_price > 0;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Busca por palabras sueltas, en cualquier orden: «costeño arroz 5kg» encuentra «Arroz Costeño 5 kg».
     * Cada palabra debe estar en el nombre, en las motos compatibles o al inicio del código. También acepta el código o código de barras exacto.
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $name = $this->qualifyColumn('name');
        $code = $this->qualifyColumn('code');
        $fits = $this->qualifyColumn('fitment_text');

        return $query->where(function ($w) use ($term, $name, $code, $fits) {
            $w->where($code, $term)
                ->orWhere($this->qualifyColumn('barcode'), $term)
                ->orWhere(function ($all) use ($term, $name, $code, $fits) {
                    foreach (self::searchWords($term) as $word) {
                        $all->where(function ($one) use ($word, $name, $code, $fits) {
                            $pattern = self::numberPattern($word);
                            $pattern !== null
                                ? $one->whereRaw("{$name} REGEXP ?", [$pattern])->orWhereRaw("{$fits} REGEXP ?", [$pattern])
                                : $one->where($name, 'like', '%'.addcslashes($word, '%_\\').'%')->orWhere($fits, 'like', '%'.addcslashes($word, '%_\\').'%');

                            if (mb_strlen($word) >= 3) {
                                $one->orWhere($code, 'like', addcslashes($word, '%_\\').'%');
                            }
                        });
                    }
                });
        });
    }

    /** Primero el código exacto, luego los nombres que empiezan con lo escrito y al final el resto. */
    public function scopeBestMatchFirst($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $first = self::searchWords($term)[0];

        return $query->orderByRaw(
            "CASE WHEN {$this->qualifyColumn('barcode')} = ? OR {$this->qualifyColumn('code')} = ? THEN 0
                  WHEN {$this->qualifyColumn('name')} LIKE ? THEN 1
                  WHEN {$this->qualifyColumn('name')} LIKE ? THEN 2 ELSE 3 END",
            [$term, $term, addcslashes($term, '%_\\').'%', addcslashes($first, '%_\\').'%'],
        );
    }

    /** Palabras útiles de una búsqueda (sin «de», «con», «la»…, salvo que no haya otra cosa). */
    public static function searchWords(string $term): array
    {
        $words = array_map(fn ($w) => trim($w, '.,;:()«»"'), preg_split('/[\s\/]+/u', $term) ?: []);
        $words = array_values(array_filter($words, fn ($w) => $w !== ''));
        $useful = array_values(array_filter(
            $words,
            fn ($w) => ! in_array(mb_strtolower($w), ['de', 'del', 'la', 'el', 'los', 'las', 'con', 'para', 'en', 'y'], true),
        ));

        return array_slice($useful ?: $words ?: [$term], 0, 8);
    }

    /**
     * Palabras con números: «5kg» equivale a «5 kg» y no trae «25 kg»; «crf250r» equivale a «CRF 250R».
     * Devuelve null si la palabra no lleva números.
     */
    public static function numberPattern(string $word): ?string
    {
        if (! preg_match('/^[\p{L}\d.,]*\d[\p{L}\d.,]*$/u', $word)
            || ! preg_match_all('/\d+(?:[.,]\d+)*|\p{L}+/u', $word, $parts)) {
            return null;
        }

        $pieces = array_map(fn ($p) => preg_replace('/[.,]/', '[.,]', $p), $parts[0]);

        return (ctype_digit($word[0]) ? '(^|[^0-9.,])' : '').implode('[ -]?', $pieces);
    }

    public function stockIn(int $branchId): float
    {
        return (float) ($this->stocks()->where('branch_id', $branchId)->value('quantity') ?? 0);
    }

    /** URL pública de la imagen (null si no tiene). Usa asset() para respetar el dominio con el que se abre el sistema. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/' . $this->image_path) : null;
    }

    /** ¿Se puede vender en cantidades con decimales (por ejemplo 0.350 kg)? */
    public function allowsDecimalQuantity(): bool
    {
        return in_array($this->unit_code, self::DECIMAL_UNITS, true);
    }
}