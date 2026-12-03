<?php

namespace Database\Factories;

use App\Enums\BodyType;
use App\Enums\FuelType;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Listing>
 */
class ListingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'seller_id' => User::factory(),
            'car_model_id' => CarModel::factory(),
            'make_id' => fn (array $attributes): int => CarModel::findOrFail($attributes['car_model_id'])->make_id,
            'production_year' => fake()->numberBetween(2000, (int) date('Y')),
            'mileage' => fake()->numberBetween(0, 400000),
            'price_cents' => fake()->numberBetween(100000, 5000000),
            'fuel_type' => FuelType::Petrol,
            'transmission' => Transmission::Manual,
            'body_type' => BodyType::Hatchback,
            'condition' => VehicleCondition::Used,
            'description' => fake()->paragraph(),
            'region' => Region::Vilnius,
            'contact_phone' => '+37060000000',
        ];
    }
}
