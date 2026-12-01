<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    protected $fillable = [
        'preset', 'driver', 'base_url', 'api_key', 'model', 'max_tokens', 'temperature',
        'max_tokens_param', 'extra_headers', 'share_customer_names',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'extra_headers' => 'array',
            'temperature' => 'float',
            'share_customer_names' => 'boolean',
        ];
    }
}
