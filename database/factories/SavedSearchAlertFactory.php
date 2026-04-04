<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SavedSearchAlert;
use App\Models\SearchPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedSearchAlert>
 */
class SavedSearchAlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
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
