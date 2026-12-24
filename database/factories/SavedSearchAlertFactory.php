<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SearchPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavedSearchAlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'search_preference_id' => SearchPreference::factory(),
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
