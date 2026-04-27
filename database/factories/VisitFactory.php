<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EscrowStatus;
use App\Enums\VisitStatus;
use App\Models\Currency;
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
            'currency_id' => Currency::firstWhere('iso_code', 'XAF')?->id,
            'status' => VisitStatus::PENDING,
            'escrow_status' => EscrowStatus::PAID,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::PENDING,
            'escrow_status' => EscrowStatus::PAID,
        ]);
    }

    public function scheduled(): static
    {
        $scheduledAt = now()->addDays(2);

        return $this->state(fn () => [
            'status' => VisitStatus::SCHEDULED,
            'escrow_status' => EscrowStatus::PAID,
            'scheduled_at' => $scheduledAt,
            'escrow_deadline_at' => $scheduledAt->copy()->addHours(48),
        ]);
    }

    public function agentConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'escrow_status' => EscrowStatus::CONFIRMED,
            'agent_confirmed_at' => now(),
        ]);
    }

    public function renterConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'escrow_status' => EscrowStatus::CONFIRMED,
            'renter_confirmed_at' => now(),
        ]);
    }

    public function bothConfirmed(): static
    {
        return $this->scheduled()->state(fn () => [
            'status' => VisitStatus::COMPLETED,
            'escrow_status' => EscrowStatus::COMPLETED,
            'agent_confirmed_at' => now(),
            'renter_confirmed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::CANCELLED,
            'escrow_status' => EscrowStatus::CANCELLED,
        ]);
    }

    public function disputed(): static
    {
        return $this->state(fn () => [
            'status' => VisitStatus::DISPUTED,
            'escrow_status' => EscrowStatus::DISPUTED,
        ]);
    }

    public function pastDeadline(): static
    {
        $scheduledAt = now()->subHours(50);

        return $this->state(fn () => [
            'status' => VisitStatus::SCHEDULED,
            'escrow_status' => EscrowStatus::PAID,
            'scheduled_at' => $scheduledAt,
            'escrow_deadline_at' => $scheduledAt->copy()->addHours(48),
        ]);
    }

    public function pastDeadlineAgentConfirmed(): static
    {
        return $this->pastDeadline()->state(fn () => [
            'escrow_status' => EscrowStatus::CONFIRMED,
            'agent_confirmed_at' => now()->subHours(24),
        ]);
    }
}
