<?php

namespace Database\Seeders;

use App\Models\ProductCollection;
use Illuminate\Database\Seeder;

class CollectionSeeder extends Seeder
{
    public function run(): void
    {
        // 21 koleksi. Aman dijalankan ulang (tidak akan dobel).
        $names = [
            'PAPIR ECER MAHKOTA',
            'Asbak',
            'PAPIR LAIN',
            'Lain-lain',
            'PAPIR MAHKOTA KELAS',
            'LEM',
            'CENGKEH',
            'SOS',
            'FILTER',
            'Tembakau Linting',
            'TEMBAKAU MOLE',
            'CERUTU',
            'ONCE',
            'TEMBAKAU ORIGINAL',
            'TEMBAKAU CURAH',
            'ROKOK',
            'Korek',
            'MINUMAN',
            'Alat Linting',
            'TEMPAT ROKOK',
            'SELONGSONG',
        ];

        foreach ($names as $i => $name) {
            ProductCollection::firstOrCreate(['name' => $name], ['sort_order' => $i + 1]);
        }
    }
}
