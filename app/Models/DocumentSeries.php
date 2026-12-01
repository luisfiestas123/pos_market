<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSeries extends Model
{
    protected $table = 'document_series';

    protected $fillable = ['branch_id', 'document_type', 'series', 'correlative', 'is_active'];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Debe llamarse dentro de una transacción para evitar correlativos duplicados. */
    public function nextNumber(): int
    {
        $locked = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
        $locked->increment('correlative');

        return $locked->correlative;
    }
}
