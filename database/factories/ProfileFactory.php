<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'active_name' => ProfileActiveName::PERSONAL,
            'status' => ProfileStatus::ACTIVE,
            'tz' => 'Africa/Douala',
        ];
    }
}
