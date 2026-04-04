<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'location_id' => Location::factory(),
            'property_type_id' => PropertyType::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'bedrooms' => fake()->numberBetween(1, 5),
            'bathrooms' => fake()->numberBetween(1, 3),
            'toilets' => fake()->numberBetween(1, 3),
            'size' => fake()->randomFloat(2, 15, 300),
            'is_furnished' => fake()->boolean(30),
        ];
    }

    public function furnished(): static
    {
        return $this->state(fn () => [
            'is_furnished' => true,
        ]);
    }

    public function unfurnished(): static
    {
        return $this->state(fn () => [
            'is_furnished' => false,
        ]);
    }

    public function studio(): static
    {
        return $this->state(fn () => [
            'bedrooms' => 0,
            'bathrooms' => 1,
            'toilets' => 1,
            'size' => fake()->randomFloat(2, 15, 35),
        ]);
    }
}
