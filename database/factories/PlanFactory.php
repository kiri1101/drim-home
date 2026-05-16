<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BillingPeriod;
use App\Enums\PlanAudience;
use App\Models\Currency;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = Str::slug(fake()->unique()->words(3, true));

        return [
            'slug' => $slug,
            'name' => Str::headline($slug),
            'audience' => fake()->randomElement(PlanAudience::cases()),
            'tier_rank' => fake()->numberBetween(0, 9),
            'price' => fake()->randomFloat(2, 0, 50000),
            'currency_id' => Currency::query()->where('iso_code', 'XAF')->value('id')
                ?? Currency::factory()->state(['iso_code' => 'XAF']),
            'billing_period' => BillingPeriod::MONTHLY,
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }

    public function forAgents(int $tierRank = 0): static
    {
        return $this->state(['audience' => PlanAudience::AGENT, 'tier_rank' => $tierRank]);
    }

    public function forRenters(int $tierRank = 0): static
    {
        return $this->state(['audience' => PlanAudience::RENTER, 'tier_rank' => $tierRank]);
    }
}
