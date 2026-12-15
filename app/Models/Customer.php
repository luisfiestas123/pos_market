<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = ['doc_type', 'doc_number', 'name', 'address', 'email', 'phone', 'is_active', 'is_wholesale'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_wholesale' => 'boolean'];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function isCompany(): bool
    {
        return $this->doc_type === '6';
    }
}
