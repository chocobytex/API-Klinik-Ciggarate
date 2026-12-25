<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transfer extends Model
{
    public static function stores(): array
    {
        return config('outlets.stores', []);
    }

    protected $fillable = ['reference', 'tag', 'type', 'from_location', 'to_location', 'expected_arrival', 'status'];

    protected $casts = ['expected_arrival' => 'date'];

    public function items()
    {
        return $this->hasMany(TransferItem::class);
    }
}
