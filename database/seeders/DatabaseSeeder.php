<?php

namespace Database\Seeders;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            OutletSeeder::class,
        ]);

        $outlets = Outlet::orderBy('id')->get()->keyBy('code');
        $pgj = $outlets->get('PGJ');
        $klg = $outlets->get('KLG');

        $allOutletSync = [];
        foreach ($outlets as $outlet) {
            $allOutletSync[$outlet->id] = ['is_default' => $pgj && $outlet->id === $pgj->id];
        }

        $supervisorSync = array_filter([
            $pgj?->id => ['is_default' => true],
            $klg?->id => ['is_default' => false],
        ], fn ($k) => (bool) $k, ARRAY_FILTER_USE_KEY);

        $kasirSync = array_filter([
            $pgj?->id => ['is_default' => true],
        ], fn ($k) => (bool) $k, ARRAY_FILTER_USE_KEY);

        $users = [
            [
                'email' => 'owner@klinikcigarette.test',
                'name' => 'Owner Klinik',
                'password' => 'password',
                'pin_hash' => '111111',
                'role' => 'owner',
                'outlets' => $allOutletSync,
            ],
            [
                'email' => 'admin@klinikcigarette.test',
                'name' => 'Admin Klinik',
                'password' => 'password',
                'pin_hash' => '222222',
                'role' => 'admin',
                'outlets' => $allOutletSync,
            ],
            [
                'email' => 'supervisor@klinikcigarette.test',
                'name' => 'Supervisor PGJ',
                'password' => 'password',
                'pin_hash' => '333333',
                'role' => 'supervisor',
                'outlets' => $supervisorSync,
            ],
            [
                'email' => 'kasir@klinikcigarette.test',
                'name' => 'Kasir PGJ',
                'password' => 'password',
                'pin_hash' => '444444',
                'role' => 'kasir',
                'outlets' => $kasirSync,
            ],
        ];

        foreach ($users as $data) {
            $outletSync = $data['outlets'];
            unset($data['outlets']);

            $user = User::firstOrCreate(
                ['email' => $data['email']],
                $data + ['is_active' => true]
            );

            $user->outlets()->syncWithoutDetaching($outletSync);
        }

        $this->call([
            CategorySeeder::class,
            ProductSeeder::class,
        ]);
    }
}
