<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id', 'product_id', 'description', 'unit_code', 'igv_affectation',
        'quantity', 'unit_price', 'unit_value', 'unit_cost',
        'discount', 'taxable_base', 'igv', 'total', 'price_type', 'list_price', 'order_item_id', 'extras',
    ];

    protected function casts(): array
    {
        return [
            'extras' => 'array',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'unit_value' => 'decimal:4',
            'list_price' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'discount' => 'decimal:2',
            'taxable_base' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
