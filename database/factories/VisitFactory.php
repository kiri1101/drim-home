<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class VisitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'market_activity_id' => MarketActivity::factory(),
            'renter_id' => User::factory(),
            'agent_id' => User::factory(),
            'scheduled_at' => fake()->dateTimeBetween('+1 day', '+7 days'),
            'visit_fee' => 3000.00,
            'status' => VisitStatus::PENDING,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::PENDING,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::SCHEDULED,
            'scheduled_at' => now()->addDays(2),
        ]);
    }

    public function agentConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'scheduled_at' => now()->subHours(2),
            'agent_confirmed_at' => now()->subHour(),
        ]);
    }

    public function renterConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'scheduled_at' => now()->subHours(2),
            'renter_confirmed_at' => now()->subHour(),
        ]);
    }

    public function bothConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'status' => VisitStatus::COMPLETED,
            'scheduled_at' => now()->subHours(2),
            'agent_confirmed_at' => now()->subHour(),
            'renter_confirmed_at' => now()->subHour(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::CANCELLED,
        ]);
    }

    public function disputed(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::DISPUTED,
        ]);
    }
}
