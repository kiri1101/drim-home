<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketActivity>
 */
class MarketActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'type' => MarketActivityType::RENT,
            'price' => fake()->randomFloat(2, 25000, 500000),
            'currency' => 'XAF',
            'status' => MarketActivityStatus::DRAFT,
            'available_from' => fake()->dateTimeBetween('now', '+3 months'),
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::DRAFT,
        ]);
    }

    public function rented(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::RENTED,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::ARCHIVED,
        ]);
    }

    public function forSale(): static
    {
        return $this->state(fn () => [
            'type' => MarketActivityType::SALE,
            'price' => fake()->randomFloat(2, 5000000, 100000000),
        ]);
    }
}
