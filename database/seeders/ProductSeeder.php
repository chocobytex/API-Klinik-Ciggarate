<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            ['SENIOR BIRU 12', '14292', 70, 'PCS', 18000, '2025-01-25 20:47'],
            ['76 APEL ROYAL', '86596', 95, 'pcs', 17000, '2026-04-09 12:50'],
            ['WIN FILTER 20', '14326', 43, 'PCS', 30000, '2025-01-25 20:48'],
            ['TANI MADJOE', '43545', 326, 'pcs', 13000, '2025-01-25 20:48'],
            ['CAMEL ICE LIME', '65998', 29, 'pcs', 27000, '2026-04-28 10:30'],
            ['57 SANGGAR APEL', '56409', 21, 'pcs', 11500, '2025-08-23 10:00'],
        ];

        foreach ($data as [$nama, $sku, $stok, $satuan, $harga, $waktu]) {
            $t = Carbon::parse($waktu, 'Asia/Jakarta')->setTimezone(config('app.timezone'));

            DB::table('products')->updateOrInsert(['code' => $sku], [
                'name' => $nama,
                'stock' => $stok,
                'unit' => $satuan,
                'price' => $harga,
                'type' => 'ROKOK',
                'vendor' => 'ROKOK',
                'is_active' => true,
                'track_inventory' => true,
                'created_at' => $t,
                'updated_at' => $t,
            ]);
        }
    }
}
