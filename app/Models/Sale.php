<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\SunatStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'branch_id', 'user_id', 'customer_id', 'cash_session_id',
        'document_type', 'series', 'number', 'issue_date', 'issue_time', 'currency',
        'taxable_amount', 'exonerated_amount', 'unaffected_amount',
        'discount_amount', 'discount_type', 'discount_value', 'discount_reason', 'igv_amount', 'total',
        'status', 'payment_condition', 'paid_amount', 'received_amount', 'change_amount', 'notes',
        'sunat_status', 'sunat_code', 'sunat_message', 'hash',
        'xml_path', 'cdr_path', 'sent_at', 'send_attempts',
        'voided_at', 'void_reason', 'order_id',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'sunat_status' => SunatStatus::class,
            'issue_date' => 'date',
            'sent_at' => 'datetime',
            'voided_at' => 'datetime',
            'taxable_amount' => 'decimal:2',
            'exonerated_amount' => 'decimal:2',
            'unaffected_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'igv_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        // Incluye clientes eliminados: el comprobante debe poder imprimirse y enviarse a SUNAT igual
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** Pedido del que salió esta entrega (null en una venta normal). */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function sunatLogs(): HasMany
    {
        return $this->hasMany(SunatLog::class);
    }

    public function voidRequests(): HasMany
    {
        return $this->hasMany(SunatVoidRequest::class)->latest('id');
    }

    /** Notas de crédito que anulan esta venta (la última primero). */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->latest('id');
    }

    /** Ej: B001-00000025 */
    public function getFullNumberAttribute(): string
    {
        return sprintf('%s-%08d', $this->series, $this->number);
    }

    /**
     * Pagos tal como los vive el cliente: el efectivo entregado incluye el vuelto
     * (sale_payments guarda solo lo efectivamente cobrado).
     *
     * @return array<int,array{method:string,amount:float}>
     */
    public function paymentLinesForReceipt(): array
    {
        $lines = $this->payments->map(fn ($p) => ['method' => $p->method->value, 'amount' => (float) $p->amount])->all();
        $change = (float) $this->change_amount;

        if ($change > 0) {
            foreach ($lines as &$line) {
                if ($line['method'] === 'cash') {
                    $line['amount'] = round($line['amount'] + $change, 2);
                    $change = 0.0;
                    break;
                }
            }
            unset($line);

            if ($change > 0) { // el efectivo entregado se devolvió completo
                $lines[] = ['method' => 'cash', 'amount' => $change];
            }
        }

        return $lines;
    }

    /** Importe de la venta antes del descuento (lo que suman los productos a su precio). */
    public function getSubtotalBeforeDiscountAttribute(): float
    {
        return round((float) $this->total + (float) $this->discount_amount, 2);
    }

    /** Último día para enviar el comprobante a SUNAT: factura 3 días calendario, boleta suelta 5. Verifica la norma vigente. */
    public function isPastSunatDeadline(): bool
    {
        $days = $this->document_type === DocumentType::Factura ? 3 : 5;

        return today()->gt($this->issue_date->copy()->addDays($days));
    }

    public function scopeWithDiscount($query)
    {
        return $query->where('discount_amount', '>', 0);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopePendingSunat($query)
    {
        return $query->whereIn('sunat_status', [SunatStatus::Pending, SunatStatus::Error]);
    }
}