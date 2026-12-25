<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'code', 'name', 'unit', 'price', 'type', 'vendor', 'is_active', 'buying_price',
        'track_inventory', 'alert_at', 'collections', 'raw', 'stock',
    ];

    protected $attributes = ['unit' => 'pcs', 'price' => 0, 'is_active' => true, 'track_inventory' => true, 'stock' => 0];

    protected $casts = [
        'price' => 'integer', 'buying_price' => 'integer', 'stock' => 'integer',
        'is_active' => 'boolean', 'track_inventory' => 'boolean', 'raw' => 'array',
    ];

    public function stocks()
    {
        return $this->hasMany(ProductStock::class);
    }

    public function components()
    {
        return $this->hasMany(ProductComponent::class);
    }
}
