<?php

namespace Database\Seeders;

use App\Models\Make;
use Illuminate\Database\Seeder;

class CarModelSeeder extends Seeder
{
    public function run(): void
    {
        $modelsByMake = [
            'Volkswagen' => ['Golf', 'Passat', 'Polo'],
            'Audi' => ['A3', 'A4', 'A6'],
            'BMW' => ['3 Series', '5 Series', 'X3'],
            'Toyota' => ['Corolla', 'Yaris', 'RAV4'],
            'Škoda' => ['Octavia', 'Fabia', 'Superb'],
            'Volvo' => ['S60', 'V60', 'XC60'],
            'Mercedes-Benz' => ['A-Class', 'C-Class', 'E-Class'],
            'Opel' => ['Astra', 'Corsa', 'Insignia'],
            'Ford' => ['Focus', 'Fiesta', 'Mondeo'],
            'Honda' => ['Civic', 'Accord', 'CR-V'],
        ];

        foreach ($modelsByMake as $makeName => $modelNames) {
            $make = Make::firstOrCreate(['name' => $makeName], ['is_active' => true]);

            foreach ($modelNames as $modelName) {
                $make->carModels()->firstOrCreate(['name' => $modelName], ['is_active' => true]);
            }
        }
    }
}
