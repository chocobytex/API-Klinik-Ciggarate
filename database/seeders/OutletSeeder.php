<?php

namespace Database\Seeders;

use App\Models\Outlet;
use Illuminate\Database\Seeder;

class OutletSeeder extends Seeder
{
    public function run(): void
    {
        $outlets = [
            ['code' => 'PGJ', 'name' => 'Store Peganjaran', 'address' => 'Jl. Peganjaran, Kudus', 'phone' => '081200000001'],
            ['code' => 'KLG', 'name' => 'Store Kaligelis', 'address' => 'Jl. Kaligelis, Kudus', 'phone' => '081200000002'],
            ['code' => 'DWE', 'name' => 'Store Dawe', 'address' => 'Jl. Dawe, Kudus', 'phone' => '081200000003'],
            ['code' => 'SRP', 'name' => 'Store Sarpon', 'address' => 'Jl. Sarpon, Kudus', 'phone' => '081200000004'],
        ];

        foreach ($outlets as $data) {
            $outlet = Outlet::firstOrCreate(['code' => $data['code']], $data + ['is_active' => true]);

            $outlet->setting()->firstOrCreate(
                ['outlet_id' => $outlet->id],
                [
                    'tax_enabled' => false,
                    'tax_name' => 'PPN',
                    'tax_rate' => 11.00,
                    'tax_mode' => 'off',
                    'payment_methods' => [
                        'cash' => true,
                        'qris_static' => true,
                        'qris_dynamic' => false,
                        'card' => false,
                        'transfer' => true,
                    ],
                    'receipt_template' => [
                        'header' => $outlet->name,
                        'footer' => 'Terima kasih sudah berbelanja di Klinik Ciggarete',
                        'show_logo' => true,
                        'paper_size' => 58,
                    ],
                    'low_stock_threshold' => 10,
                    'require_opening_cash' => true,
                    'max_cashier_discount_pct' => 5.00,
                    'cash_diff_tolerance' => 0,
                ]
            );

            $outlet->registers()->firstOrCreate(
                ['code' => 'REG-1'],
                ['name' => 'Register 1', 'is_online' => false, 'is_active' => true]
            );
        }
    }
}
