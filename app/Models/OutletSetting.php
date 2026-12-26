<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutletSetting extends Model
{
    protected $fillable = [
        'outlet_id',
        'tax_enabled',
        'tax_name',
        'tax_rate',
        'tax_mode',
        'payment_methods',
        'operating_hours',
        'receipt_template',
        'low_stock_threshold',
        'require_opening_cash',
        'max_cashier_discount_pct',
        'cash_diff_tolerance',
    ];

    protected function casts(): array
    {
        return [
            'tax_enabled' => 'boolean',
            'tax_rate' => 'decimal:2',
            'payment_methods' => 'array',
            'operating_hours' => 'array',
            'receipt_template' => 'array',
            'low_stock_threshold' => 'integer',
            'require_opening_cash' => 'boolean',
            'max_cashier_discount_pct' => 'decimal:2',
            'cash_diff_tolerance' => 'integer',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
