<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RenterSituation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\RenterSituation>
 */
class RenterSituationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'situation' => fake()->randomElement(RenterSituation::cases()),
            'current_city' => fake()->city(),
            'current_neighborhood' => fake()->streetName(),
            'current_property_type' => fake()->randomElement(['room', 'studio', 'apartment', 'house']),
            'current_rent' => fake()->randomFloat(2, 20000, 200000),
            'current_rent_currency' => 'XAF',
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'completed_at' => now(),
        ]);
    }

    public function currentlyRenting(): static
    {
        return $this->state(fn () => [
            'situation' => RenterSituation::CurrentlyRenting,
        ]);
    }

    public function firstRental(): static
    {
        return $this->state(fn () => [
            'situation' => RenterSituation::FirstRental,
            'current_city' => null,
            'current_neighborhood' => null,
            'current_property_type' => null,
            'current_rent' => null,
        ]);
    }

    public function searchingForOther(): static
    {
        return $this->state(fn () => [
            'situation' => RenterSituation::SearchingForOther,
            'searching_for' => fake()->randomElement(['child', 'family', 'friend', 'other']),
        ]);
    }
}
