<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCollection extends Model
{
    protected $table = 'collections';

    protected $fillable = [
        'name', 'visible_online', 'visible_all_outlets',
        'product_conditions', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'visible_online' => 'boolean',
        'visible_all_outlets' => 'boolean',
        'product_conditions' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
