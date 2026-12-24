<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class RoleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'label' => fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
        ];
    }

    public function renter(): static
    {
        return $this->state([
            'name' => 'renter',
            'label' => 'Renter',
            'description' => 'A user looking for properties to rent.',
        ]);
    }

    public function agent(): static
    {
        return $this->state([
            'name' => 'agent',
            'label' => 'Agent',
            'description' => 'A property agent who lists and manages properties.',
        ]);
    }

    public function admin(): static
    {
        return $this->state([
            'name' => 'admin',
            'label' => 'Admin',
            'description' => 'Platform administrator with full access.',
        ]);
    }
}
