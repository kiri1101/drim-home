<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AmenityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class AmenityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'amenity_category_id' => AmenityCategory::factory(),
            'name' => fake()->unique()->word(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }
}
