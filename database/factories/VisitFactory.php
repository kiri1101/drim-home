<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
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

    /**
     * Accepted by the agent, visit still ahead. Accepting records no
     * attendance (#129), so neither confirmation is set.
     */
    public function scheduled(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::SCHEDULED,
            'scheduled_at' => now()->addDays(2),
        ]);
    }

    /**
     * Attendance can only be confirmed once the visit time has passed, so
     * the confirmed states below put the visit in the past. A confirmation
     * on a future visit is a state the API can't produce.
     */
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
