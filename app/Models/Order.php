<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUSES = [
        'quote' => 'Cotización', 'confirmed' => 'Confirmado', 'in_progress' => 'En taller',
        'ready' => 'Listo para entregar', 'delivered' => 'Entregado', 'cancelled' => 'Cancelado',
    ];

    /** Pedidos en curso: confirmados y todavía sin entregar por completo. */
    public const ACTIVE = ['confirmed', 'in_progress', 'ready'];

    protected $fillable = [
        'branch_id', 'user_id', 'customer_id', 'status', 'total', 'owed_total', 'paid_amount',
        'promised_date', 'payment_due_date', 'notes', 'is_urgent', 'bike', 'bike_plate', 'bike_notes', 'bike_arrived_on', 'ship_to', 'confirmed_at', 'delivered_at', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'is_urgent' => 'boolean',
        'total' => 'decimal:2', 'owed_total' => 'decimal:2', 'paid_amount' => 'decimal:2',
        'bike_arrived_on' => 'date', 'promised_date' => 'date', 'payment_due_date' => 'date',
        'confirmed_at' => 'datetime', 'delivered_at' => 'datetime', 'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderBy('id');
    }

    /** Entregas: cada una es una venta. */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderBy('id');
    }

    public function getNumberAttribute(): string
    {
        return sprintf('P-%06d', $this->id);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Debe algo que ya recibió, o canceló y se le sigue cobrando. */
    public function scopeReceivable($query)
    {
        return $query->whereColumn('owed_total', '>', 'paid_amount')->where(fn ($w) => $w
            ->whereIn('status', ['delivered', 'cancelled'])
            ->orWhereRaw('(SELECT COALESCE(SUM(ROUND(oi.delivered_quantity * oi.unit_price, 2)), 0) FROM order_items oi WHERE oi.order_id = orders.id) > orders.paid_amount'));
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** La moto del cliente está en el taller ahora mismo. */
    public function hasBikeHere(): bool
    {
        return $this->isActive() && $this->bike !== null && $this->bike_arrived_on !== null;
    }

    public function isLate(): bool
    {
        return $this->isActive() && $this->promised_date !== null && $this->promised_date->lt(today());
    }

    /** Lo que falta cobrar. */
    public function balance(): float
    {
        return max(0.0, round((float) $this->owed_total - (float) $this->paid_amount, 2));
    }

    /** Valor de lo que el cliente ya se llevó. */
    public function deliveredValue(): float
    {
        return round((float) $this->items->sum(fn (OrderItem $i) => round((float) $i->delivered_quantity * (float) $i->unit_price, 2)), 2);
    }

    /** Debe algo que ya recibió (o que se le cobra aunque canceló). */
    public function isDebt(): bool
    {
        return $this->balance() > 0 && ($this->status === 'cancelled' || $this->status === 'delivered' || $this->deliveredValue() > (float) $this->paid_amount);
    }

    public function isOverdue(): bool
    {
        return $this->isDebt() && $this->payment_due_date !== null && $this->payment_due_date->lt(today());
    }

    /** Abre WhatsApp con un mensaje ya escrito; la persona lo revisa y lo envía. */
    public function whatsappUrl(): string
    {
        $money = fn ($v) => 'S/ '.number_format((float) $v, 2);
        $name = trim(explode(' ', trim($this->customer->name))[0]);
        $lines = $this->items->map(fn (OrderItem $i) => '- '.($i->quantity + 0)." x {$i->fullDescription()}: ".$money(round($i->quantity * $i->unit_price, 2)))->implode("\n");
        $due = $this->payment_due_date ? ' Fecha límite: '.$this->payment_due_date->format('d/m/Y').'.' : '';
        $promised = $this->promised_date ? "\nEntrega: ".$this->promised_date->format('d/m/Y') : '';

        $text = match (true) {
            $this->status === 'quote' => "Hola {$name}, te envío la cotización {$this->number}:\n{$lines}\nTotal: {$money($this->total)}{$promised}",
            $this->isDebt() => "Hola {$name}, te recuerdo el saldo pendiente de {$money($this->balance())} del pedido {$this->number}.{$due}",
            $this->status === 'ready' => "Hola {$name}, tu pedido {$this->number} ya está listo.\n{$lines}".($this->balance() > 0 ? "\nSaldo por pagar: {$money($this->balance())}" : ''),
            default => "Hola {$name}, este es tu pedido {$this->number}:\n{$lines}\nTotal: {$money($this->total)}\nPagado: {$money($this->paid_amount)}\nSaldo: {$money($this->balance())}{$promised}",
        };

        $phone = preg_replace('/\D/', '', (string) $this->customer->phone);
        if (strlen($phone) === 9) {
            $phone = '51'.$phone; // celular de Perú sin código de país
        }

        return 'https://wa.me/'.(strlen($phone) >= 10 ? $phone : '').'?text='.rawurlencode($text);
    }
}
