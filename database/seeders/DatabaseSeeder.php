<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@klinikcigarette.test'],
            [
                'name' => 'Admin Klinik',
                'password' => 'password',
                'role' => 'admin',
            ],
        );

        User::firstOrCreate(
            ['email' => 'kasir@klinikcigarette.test'],
            [
                'name' => 'Kasir Klinik',
                'password' => 'password',
                'role' => 'cashier',
            ],
        );

        $this->call([
            ProductSeeder::class,
            CollectionSeeder::class,
        ]);
    }
}
