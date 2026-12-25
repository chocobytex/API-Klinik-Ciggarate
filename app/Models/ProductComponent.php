<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductComponent extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'component_id', 'quantity'];

    protected $casts = ['quantity' => 'float'];

    public function component()
    {
        return $this->belongsTo(Product::class, 'component_id');
    }
}
