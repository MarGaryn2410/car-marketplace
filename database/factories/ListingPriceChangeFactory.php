<?php

namespace Database\Factories;

use App\Models\Listing;
use App\Models\ListingPriceChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ListingPriceChange>
 */
class ListingPriceChangeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'listing_id' => Listing::factory(),
            'price_cents' => fn (array $attributes): int => Listing::findOrFail($attributes['listing_id'])->price_cents,
            'recorded_at' => now(),
        ];
    }
}
