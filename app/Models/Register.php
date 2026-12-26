<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Register extends Model
{
    protected $fillable = [
        'outlet_id',
        'code',
        'name',
        'device_id',
        'is_online',
        'last_synced_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'last_synced_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
