<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SearchUrgency;
use App\Models\SearchPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SearchPreference>
 */
class SearchPreferenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $minPrice = fake()->randomFloat(2, 20000, 100000);

        return [
            'user_id' => User::factory(),
            'min_price' => $minPrice,
            'max_price' => $minPrice + fake()->randomFloat(2, 10000, 100000),
            'min_rooms' => fake()->numberBetween(1, 5),
            'is_furnished' => fake()->optional()->boolean(),
            'urgency' => fake()->randomElement(SearchUrgency::cases()),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }

    public function urgent(): static
    {
        return $this->state(fn () => [
            'urgency' => SearchUrgency::Urgent,
        ]);
    }
}
