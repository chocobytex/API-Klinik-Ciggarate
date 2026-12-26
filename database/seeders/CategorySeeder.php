<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Filter',
            'Click',
            'Kretek',
            'Putih',
            'Aksesoris',
            'Tembakau',
        ];

        foreach ($names as $i => $name) {
            Category::firstOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                ]
            );
        }
    }
}
