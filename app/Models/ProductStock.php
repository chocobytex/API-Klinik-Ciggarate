<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStock extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'outlet', 'quantity'];

    protected $casts = ['quantity' => 'float'];
}
