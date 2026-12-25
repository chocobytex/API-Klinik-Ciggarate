<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransferItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['transfer_id', 'product_id', 'quantity', 'received'];

    protected $casts = ['quantity' => 'integer', 'received' => 'integer'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
