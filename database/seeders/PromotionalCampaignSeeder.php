<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CampaignType;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use Illuminate\Database\Seeder;
use RuntimeException;

class PromotionalCampaignSeeder extends Seeder
{
    public function run(): void
    {
        $trialPlanSlugs = [
            'agent' => 'agent-pro',
            'renter' => 'renter-premium',
        ];

        $onByDefault = [
            'agent' => true,
            'renter' => false,
        ];

        $trialPlanByAudience = [];

        foreach ($trialPlanSlugs as $audience => $slug) {
            $trialPlanByAudience[$audience] = Plan::query()->where('slug', $slug)->first()
                ?? throw new RuntimeException("PlanSeeder must run before PromotionalCampaignSeeder ({$slug} plan missing).");
        }

        $campaigns = [];

        foreach ($trialPlanByAudience as $audience => $plan) {
            $campaigns[] = [
                'slug' => "launch-promo-{$audience}",
                'name' => ucfirst($audience).' Launch Promo',
                'type' => CampaignType::LAUNCH_PROMO,
                'plan_id' => $plan->id,
                'config' => ['grant_until_campaign_end' => true],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => false,
            ];

            $campaigns[] = [
                'slug' => "signup-trial-{$audience}",
                'name' => ucfirst($audience).' Signup Trial',
                'type' => CampaignType::SIGNUP_TRIAL,
                'plan_id' => $plan->id,
                'config' => ['days_from_signup' => 30],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => $onByDefault[$audience],
            ];

            $campaigns[] = [
                'slug' => "verified-identity-bonus-{$audience}",
                'name' => ucfirst($audience).' Identity-Verified Bonus',
                'type' => CampaignType::ACTION_EARNED,
                'plan_id' => $plan->id,
                'config' => ['trigger' => 'identity_verified', 'days' => 30],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => $onByDefault[$audience],
            ];

            $campaigns[] = [
                'slug' => "referral-{$audience}",
                'name' => ucfirst($audience).' Referral',
                'type' => CampaignType::REFERRAL,
                'plan_id' => $plan->id,
                'config' => ['days_inviter' => 30, 'days_invitee' => 30],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => $onByDefault[$audience],
            ];
        }

        foreach ($campaigns as $campaign) {
            $record = PromotionalCampaign::query()->firstOrNew(['slug' => $campaign['slug']]);

            $record->name = $campaign['name'];
            $record->type = $campaign['type'];
            $record->plan_id = $campaign['plan_id'];

            if (! $record->exists) {
                $record->config = $campaign['config'];
                $record->starts_at = $campaign['starts_at'];
                $record->ends_at = $campaign['ends_at'];
                $record->is_active = $campaign['is_active'];
            }

            $record->save();
        }
    }
}
