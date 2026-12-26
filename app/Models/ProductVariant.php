<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'barcode',
        'unit_name',
        'qty_multiplier',
        'cost_price',
        'base_price',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'qty_multiplier' => 'integer',
            'cost_price' => 'integer',
            'base_price' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
