<?php

namespace Database\Seeders;

use App\Models\Make;
use Illuminate\Database\Seeder;

class MakeSeeder extends Seeder
{
    /**
     * Seed the application's vehicle makes.
     */
    public function run(): void
    {
        $makes = [
            'Volkswagen',
            'Audi',
            'BMW',
            'Toyota',
            'Škoda',
            'Volvo',
            'Mercedes-Benz',
            'Opel',
            'Ford',
            'Honda',
        ];

        foreach ($makes as $name) {
            Make::firstOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
