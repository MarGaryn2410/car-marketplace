<?php

namespace Database\Factories;

use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SearchHistory>
 */
class SearchHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'filters' => ['q' => fake()->unique()->bothify('car-########-????')],
            'filters_hash' => function (array $attributes): string {
                $filters = $attributes['filters'];
                ksort($filters);

                return hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
            },
            'last_searched_at' => now(),
        ];
    }
}
