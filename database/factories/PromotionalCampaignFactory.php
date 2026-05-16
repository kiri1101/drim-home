<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignType;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PromotionalCampaign>
 */
class PromotionalCampaignFactory extends Factory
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
            'type' => CampaignType::SIGNUP_TRIAL,
            'plan_id' => Plan::query()->where('slug', 'agent-premium')->value('id')
                ?? Plan::factory()->forAgents(2),
            'config' => ['days_from_signup' => 30],
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
            'created_by' => null,
        ];
    }

    public function launchPromo(?\DateTimeInterface $endsAt = null): static
    {
        return $this->state(fn () => [
            'type' => CampaignType::LAUNCH_PROMO,
            'config' => ['grant_until_campaign_end' => true],
            'starts_at' => now()->subDay(),
            'ends_at' => $endsAt ?? now()->addDays(90),
        ]);
    }

    public function signupTrial(int $days = 30): static
    {
        return $this->state(fn () => [
            'type' => CampaignType::SIGNUP_TRIAL,
            'config' => ['days_from_signup' => $days],
        ]);
    }

    public function actionEarned(string $trigger, int $days = 30): static
    {
        return $this->state(fn () => [
            'type' => CampaignType::ACTION_EARNED,
            'config' => ['trigger' => $trigger, 'days' => $days],
        ]);
    }

    public function referral(int $daysInviter = 30, int $daysInvitee = 30): static
    {
        return $this->state(fn () => [
            'type' => CampaignType::REFERRAL,
            'config' => ['days_inviter' => $daysInviter, 'days_invitee' => $daysInvitee],
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
