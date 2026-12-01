<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SunatLog extends Model
{
    protected $fillable = ['sale_id', 'action', 'code', 'message', 'success'];

    protected function casts(): array
    {
        return ['success' => 'boolean'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
