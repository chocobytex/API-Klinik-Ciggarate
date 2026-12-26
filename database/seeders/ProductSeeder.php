<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::pluck('id', 'slug');
        $outlets = Outlet::orderBy('id')->get();
        $admin = User::where('role', 'admin')->first() ?? User::first();

        $items = [
            [
                'category' => 'filter',
                'name' => 'Senior Biru 12',
                'sku_prefix' => 'SNR-B12',
                'cost_price' => 15500,
                'base_price' => 18000,
                'barcode' => '8991001000011',
                'stocks' => ['PGJ' => 40, 'KLG' => 25, 'DWE' => 15, 'SRP' => 8],
            ],
            [
                'category' => 'click',
                'name' => '76 Apel Royal',
                'sku_prefix' => '76-APR',
                'cost_price' => 14500,
                'base_price' => 17000,
                'barcode' => '8991001000028',
                'stocks' => ['PGJ' => 50, 'KLG' => 30, 'DWE' => 20, 'SRP' => 12],
            ],
            [
                'category' => 'filter',
                'name' => 'Win Filter 20',
                'sku_prefix' => 'WIN-F20',
                'cost_price' => 26000,
                'base_price' => 30000,
                'barcode' => '8991001000035',
                'stocks' => ['PGJ' => 35, 'KLG' => 20, 'DWE' => 6, 'SRP' => 18],
            ],
            [
                'category' => 'kretek',
                'name' => 'Tani Madjoe',
                'sku_prefix' => 'TNM-K12',
                'cost_price' => 10500,
                'base_price' => 13000,
                'barcode' => '8991001000042',
                'stocks' => ['PGJ' => 100, 'KLG' => 80, 'DWE' => 60, 'SRP' => 50],
            ],
            [
                'category' => 'click',
                'name' => 'Camel Ice Lime',
                'sku_prefix' => 'CML-ICL',
                'cost_price' => 23500,
                'base_price' => 27000,
                'barcode' => '8991001000059',
                'stocks' => ['PGJ' => 24, 'KLG' => 18, 'DWE' => 14, 'SRP' => 5],
            ],
            [
                'category' => 'putih',
                'name' => '57 Sanggar Apel',
                'sku_prefix' => '57-SGA',
                'cost_price' => 9500,
                'base_price' => 11500,
                'barcode' => '8991001000066',
                'stocks' => ['PGJ' => 30, 'KLG' => 16, 'DWE' => 12, 'SRP' => 9],
            ],
        ];

        foreach ($items as $item) {
            $categoryId = $categories[$item['category']] ?? $categories->first();

            $product = Product::firstOrCreate(
                ['sku_prefix' => $item['sku_prefix']],
                [
                    'category_id' => $categoryId,
                    'name' => $item['name'],
                    'base_unit' => 'bks',
                    'description' => "Produk {$item['name']}",
                    'is_active' => true,
                ]
            );

            ProductVariant::firstOrCreate(
                ['sku' => "{$item['sku_prefix']}-BKS"],
                [
                    'product_id' => $product->id,
                    'name' => 'Bungkus',
                    'barcode' => $item['barcode'],
                    'unit_name' => 'bks',
                    'qty_multiplier' => 1,
                    'cost_price' => $item['cost_price'],
                    'base_price' => $item['base_price'],
                    'is_default' => true,
                    'is_active' => true,
                ]
            );

            ProductVariant::firstOrCreate(
                ['sku' => "{$item['sku_prefix']}-SLP"],
                [
                    'product_id' => $product->id,
                    'name' => 'Slop (10 bks)',
                    'barcode' => null,
                    'unit_name' => 'slop',
                    'qty_multiplier' => 10,
                    'cost_price' => $item['cost_price'] * 10,
                    'base_price' => ($item['base_price'] * 10) - 5000,
                    'is_default' => false,
                    'is_active' => true,
                ]
            );

            foreach ($outlets as $outlet) {
                $qty = $item['stocks'][$outlet->code] ?? 0;

                $stock = OutletStock::firstOrCreate(
                    ['outlet_id' => $outlet->id, 'product_id' => $product->id],
                    ['stock_qty' => $qty, 'updated_at' => now()]
                );

                if ($stock->wasRecentlyCreated && $admin && $qty > 0) {
                    StockMovement::create([
                        'outlet_id' => $outlet->id,
                        'product_id' => $product->id,
                        'user_id' => $admin->id,
                        'type' => 'import',
                        'qty_delta' => $qty,
                        'stock_before' => 0,
                        'stock_after' => $qty,
                        'reference_type' => Product::class,
                        'reference_id' => $product->id,
                        'note' => 'Seed stok awal',
                        'created_at' => now(),
                    ]);
                }
            }
        }
    }
}
