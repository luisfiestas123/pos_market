<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SunatVoidRequest extends Model
{
    protected $fillable = [
        'sale_id', 'user_id', 'kind', 'identifier', 'send_date', 'correlative', 'reason',
        'status', 'ticket', 'code', 'message', 'xml_path', 'cdr_path', 'attempts',
    ];

    protected function casts(): array
    {
        return ['send_date' => 'date'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['accepted', 'rejected'], true);
    }
}
