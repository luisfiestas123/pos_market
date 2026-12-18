<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Accesorio o pieza anotada al recibir la moto. */
class WorkshopIntakeItem extends Model
{
    public const CONDITIONS = ['ok' => 'Bien', 'scratched' => 'Rayado', 'broken' => 'Roto o dañado'];

    protected $fillable = ['workshop_intake_id', 'user_id', 'name', 'quantity', 'condition', 'notes', 'out_quantity', 'out_notes', 'out_user_id', 'out_at'];

    protected $casts = ['quantity' => 'integer', 'out_quantity' => 'integer', 'out_at' => 'datetime'];

    public function outUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'out_user_id');
    }

    public function brought(): bool
    {
        return $this->quantity > 0;
    }

    public function checked(): bool
    {
        return $this->out_quantity !== null;
    }

    /** Cuántas no aparecieron en la revisión de salida. */
    public function missing(): int
    {
        return $this->checked() ? max(0, $this->quantity - $this->out_quantity) : 0;
    }

    /** «Rayado · lado izquierdo» */
    public function state(): string
    {
        return implode(' · ', array_filter([self::CONDITIONS[$this->condition] ?? null, $this->notes]));
    }
}
