<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GrantSource;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserGrant>
 */
class UserGrantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $granted = now();

        return [
            'user_id' => User::factory(),
            'plan_id' => Plan::factory(),
            'campaign_id' => null,
            'source' => GrantSource::SIGNUP,
            'granted_at' => $granted,
            'expires_at' => (clone $granted)->addDays(30),
            'reason' => null,
            'granted_by' => null,
            'inviter_id' => null,
            'referred_user_id' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'granted_at' => now()->subDays(60),
            'expires_at' => now()->subDays(30),
        ]);
    }
}
