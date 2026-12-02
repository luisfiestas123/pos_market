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

    protected $fillable = [
        'category_id', 'code', 'barcode', 'name', 'image_path', 'unit_code', 'igv_affectation',
        'cost_price', 'sale_price', 'min_stock', 'track_stock', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:4',
            'sale_price' => 'decimal:4',
            'min_stock' => 'decimal:3',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch($query, ?string $term)
    {
        return $query->when($term, fn ($q) => $q->where(function ($w) use ($term) {
            $w->where('name', 'like', "%{$term}%")
              ->orWhere('code', $term)
              ->orWhere('barcode', $term);
        }));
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