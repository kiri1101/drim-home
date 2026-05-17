<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'reportable_type' => User::class,
            'reportable_id' => User::factory(),
            'reason' => ReportReason::SCAM,
            'details' => fake()->sentence(),
            'status' => ReportStatus::PENDING,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'resolution_notes' => null,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => [
            'reportable_type' => User::class,
            'reportable_id' => $user->id,
        ]);
    }

    public function forListing(MarketActivity $listing): static
    {
        return $this->state(fn () => [
            'reportable_type' => MarketActivity::class,
            'reportable_id' => $listing->id,
        ]);
    }

    public function upheld(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::UPHELD,
            'reviewed_at' => now(),
        ]);
    }

    public function dismissed(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::DISMISSED,
            'reviewed_at' => now(),
        ]);
    }
}
