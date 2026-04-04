<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'type' => LocationType::Neighborhood,
            'name' => fake()->unique()->streetName(),
            'lat' => fake()->latitude(3.8, 4.1),
            'long' => fake()->longitude(9.6, 9.9),
        ];
    }

    public function country(): static
    {
        return $this->state(fn () => [
            'type' => LocationType::Country,
            'name' => fake()->country(),
            'lat' => null,
            'long' => null,
        ]);
    }

    public function city(?Location $parent = null): static
    {
        return $this->state(fn () => [
            'type' => LocationType::City,
            'name' => fake()->city(),
            'parent_id' => $parent?->id,
        ]);
    }

    public function area(?Location $parent = null): static
    {
        return $this->state(fn () => [
            'type' => LocationType::Area,
            'name' => fake()->streetName(),
            'parent_id' => $parent?->id,
        ]);
    }

    public function neighborhood(?Location $parent = null): static
    {
        return $this->state(fn () => [
            'type' => LocationType::Neighborhood,
            'parent_id' => $parent?->id,
        ]);
    }
}
