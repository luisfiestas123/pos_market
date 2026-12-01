<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'ruc', 'legal_name', 'trade_name', 'address', 'ubigeo', 'department',
        'province', 'district', 'phone', 'email', 'logo_path', 'sol_user',
        'sol_password', 'certificate_path', 'certificate_password',
        'sunat_env', 'igv_rate',
    ];

    protected $hidden = ['sol_password', 'certificate_password'];

    protected function casts(): array
    {
        return [
            'sol_password' => 'encrypted',
            'certificate_password' => 'encrypted',
            'igv_rate' => 'decimal:2',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
