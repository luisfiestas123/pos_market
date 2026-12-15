<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Adelanto o abono de un pedido. */
class OrderPayment extends Model
{
    public const METHODS = ['cash' => 'Efectivo', 'yape' => 'Yape', 'plin' => 'Plin', 'transfer' => 'Transferencia', 'card' => 'Tarjeta', 'other' => 'Otro'];

    protected $fillable = ['order_id', 'cash_session_id', 'user_id', 'method', 'amount', 'reference', 'voided_at', 'void_reason'];

    protected $casts = ['method' => PaymentMethod::class, 'amount' => 'decimal:2', 'voided_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeValid($query)
    {
        return $query->whereNull('voided_at');
    }
}
