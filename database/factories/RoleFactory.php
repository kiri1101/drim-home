<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'label' => fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
        ];
    }

    /**
     * Create a renter role.
     */
    public function renter(): static
    {
        return $this->state([
            'name' => 'renter',
            'label' => 'Renter',
            'description' => 'A user looking for properties to rent.',
        ]);
    }

    /**
     * Create an agent role.
     */
    public function agent(): static
    {
        return $this->state([
            'name' => 'agent',
            'label' => 'Agent',
            'description' => 'A property agent who lists and manages properties.',
        ]);
    }

    /**
     * Create an admin role.
     */
    public function admin(): static
    {
        return $this->state([
            'name' => 'admin',
            'label' => 'Admin',
            'description' => 'Platform administrator with full access.',
        ]);
    }
}
