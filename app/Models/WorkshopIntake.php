<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ingreso al taller de una moto o de piezas sueltas de un cliente. */
class WorkshopIntake extends Model
{
    public const KINDS = ['bike' => 'Moto', 'parts' => 'Solo piezas'];
    public const MAX_PHOTOS = 12;

    protected $fillable = ['branch_id', 'customer_id', 'order_id', 'user_id', 'kind', 'bike', 'plate', 'notes', 'photos', 'status', 'out_at', 'out_user_id', 'out_notes'];

    protected $casts = ['photos' => 'array', 'out_at' => 'datetime'];

    protected $attributes = ['status' => 'inside'];

    public function items(): HasMany
    {
        return $this->hasMany(WorkshopIntakeItem::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'out_user_id');
    }

    public function getNumberAttribute(): string
    {
        return sprintf('I-%06d', $this->id);
    }

    /** «Yamaha R1 · ABC-123» o «Piezas de Yamaha R1». */
    public function getTitleAttribute(): string
    {
        $bike = implode(' · ', array_filter([$this->bike, $this->plate]));

        return $this->kind === 'bike' ? $bike : ($bike !== '' ? "Piezas de {$bike}" : 'Piezas sueltas');
    }

    public function isInside(): bool
    {
        return $this->status === 'inside';
    }

    /** Lo que sí trajo. @return Collection<int,WorkshopIntakeItem> */
    public function brought(): Collection
    {
        return $this->items->filter(fn (WorkshopIntakeItem $i) => $i->brought())->values();
    }

    /** Lo que se anotó que no traía. @return Collection<int,WorkshopIntakeItem> */
    public function absent(): Collection
    {
        return $this->items->reject(fn (WorkshopIntakeItem $i) => $i->brought())->values();
    }

    public function pendingCount(): int
    {
        return $this->brought()->reject(fn (WorkshopIntakeItem $i) => $i->checked())->count();
    }

    /** @return Collection<int,WorkshopIntakeItem> */
    public function missingItems(): Collection
    {
        return $this->brought()->filter(fn (WorkshopIntakeItem $i) => $i->missing() > 0)->values();
    }

    public function getStatusLabelAttribute(): string
    {
        return match (true) {
            $this->status === 'voided' => 'Anulado',
            $this->isInside() => 'En el taller',
            $this->missingItems()->isNotEmpty() => 'Salió con faltantes',
            default => 'Salió completo',
        };
    }

    /** Lista para el cliente: sirve como constancia de lo que dejó. */
    public function message(): string
    {
        $lines = fn (Collection $items) => $items->map(fn (WorkshopIntakeItem $i) => "- {$i->quantity} {$i->name}".($i->state() !== '' ? " ({$i->state()})" : ''))->implode("\n");

        return implode("\n", array_filter([
            'Hola '.explode(' ', trim($this->customer->name))[0].', el '.$this->created_at->format('d/m/Y').' recibimos en el taller: *'.$this->title.'*',
            $this->brought()->isNotEmpty() ? "\n*Ingresó con:*\n".$lines($this->brought()) : null,
            $this->absent()->isNotEmpty() ? "\n*No trajo:* ".$this->absent()->pluck('name')->implode(', ') : null,
            $this->notes ? "\nObservaciones: {$this->notes}" : null,
            "\nSi algo no coincide, avísanos por favor. Ingreso {$this->number}",
        ]));
    }
}
