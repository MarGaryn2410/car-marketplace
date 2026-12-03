<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use LogicException;

class DemoSellerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('DemoSellerSeeder may only run in the local environment.');
        }

        User::firstOrCreate(['email' => 'demo-seller@example.com'], [
            'name' => 'Demo Seller (DEMO DATA)',
            'username' => 'demo-seller',
            'bio' => 'DEMO DATA: a local demonstration seller, not a real marketplace participant.',
            'password' => Hash::make('demo-password'),
        ]);
    }
}
