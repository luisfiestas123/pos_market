<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'description', 'quantity', 'delivered_quantity', 'unit_price', 'price_type', 'list_price', 'notes', 'extras'];

    protected $casts = ['extras' => 'array', 'quantity' => 'decimal:3', 'delivered_quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'list_price' => 'decimal:2'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function extrasTotal(): float
    {
        return round((float) array_sum(array_column($this->extras ?? [], 'price')), 2);
    }

    /** Precio de la pieza sola, sin los trabajos. */
    public function basePrice(): float
    {
        return round((float) $this->unit_price - $this->extrasTotal(), 2);
    }

    /** «Carenado ZX6R + Pintado (rojo), Stickers» o «Servicio: Pintado (rojo)». */
    public function fullDescription(): string
    {
        $works = implode(', ', array_map(fn ($x) => $x['name'].(filled($x['detail'] ?? null) ? " ({$x['detail']})" : ''), $this->extras ?? []));

        return $works === '' ? $this->description : $this->description.($this->product?->isService() ? ': ' : ' + ').$works;
    }

    public function pending(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->delivered_quantity, 3));
    }
}
