<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNote extends Model
{
    /** Motivos del catálogo 09 de SUNAT que anulan la venta completa. */
    public const REASONS = [
        '01' => 'Anulación de la operación',
        '02' => 'Anulación por error en el RUC',
        '06' => 'Devolución total',
    ];

    protected $fillable = [
        'sale_id', 'user_id', 'series', 'number', 'issue_date', 'issue_time', 'reason_code', 'reason',
        'status', 'uncertain', 'attempts', 'code', 'message', 'hash', 'xml_path', 'cdr_path',
    ];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'uncertain' => 'boolean'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'error'], true);
    }

    /** Mismo plazo de envío que el comprobante que modifica: 3 días (factura) o 5 (boleta). Verifica la norma vigente. */
    public function isPastDeadline(): bool
    {
        return today()->gt($this->issue_date->copy()->addDays($this->series[0] === 'F' ? 3 : 5));
    }

    /** Ej: FC01-00000025 */
    public function getFullNumberAttribute(): string
    {
        return sprintf('%s-%08d', $this->series, $this->number);
    }
}
