<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    protected $fillable = [
        'outlet_id',
        'register_id',
        'user_id',
        'status',
        'opened_at',
        'closed_at',
        'opening_cash',
        'expected_cash',
        'actual_cash',
        'cash_difference',
        'total_sales_cash',
        'total_sales_qris',
        'total_sales_card',
        'total_sales_transfer',
        'total_refund_cash',
        'transaction_count',
        'closing_note',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'integer',
            'expected_cash' => 'integer',
            'actual_cash' => 'integer',
            'cash_difference' => 'integer',
            'total_sales_cash' => 'integer',
            'total_sales_qris' => 'integer',
            'total_sales_card' => 'integer',
            'total_sales_transfer' => 'integer',
            'total_refund_cash' => 'integer',
            'transaction_count' => 'integer',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
