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
    /**
     * Seeds the canonical launch-time campaigns. Both renter and agent audiences
     * receive parallel campaigns so the launch growth lever covers both sides.
     *
     * - `launch-promo-{audience}` — INACTIVE by default. Flip `is_active=true` and set
     *   `ends_at` from the admin dashboard (or via tinker) to start the launch window.
     *   Grants expire on `ends_at` thanks to `grant_until_campaign_end=true`.
     * - `signup-trial-{audience}` — ACTIVE. Every new signup gets 30 days of Premium.
     *   The continuous knob that survives the launch promo.
     * - `verified-identity-bonus-{audience}` — ACTIVE. Verifying ID adds another 30 days.
     *   The KYC synergy from Phase 14 — friction becomes an unlock, not a tax.
     * - `referral-{audience}` — ACTIVE. Inviter and invitee each get 30 days. Viral lever.
     */
    public function run(): void
    {
        $premiumByAudience = [
            'agent' => Plan::query()->where('slug', 'agent-premium')->first(),
            'renter' => Plan::query()->where('slug', 'renter-premium')->first(),
        ];

        foreach ($premiumByAudience as $audience => $plan) {
            if ($plan === null) {
                throw new RuntimeException("PlanSeeder must run before PromotionalCampaignSeeder ({$audience}-premium plan missing).");
            }
        }

        $campaigns = [];

        foreach ($premiumByAudience as $audience => $plan) {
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
                'is_active' => true,
            ];

            $campaigns[] = [
                'slug' => "verified-identity-bonus-{$audience}",
                'name' => ucfirst($audience).' Identity-Verified Bonus',
                'type' => CampaignType::ACTION_EARNED,
                'plan_id' => $plan->id,
                'config' => ['trigger' => 'identity_verified', 'days' => 30],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => true,
            ];

            $campaigns[] = [
                'slug' => "referral-{$audience}",
                'name' => ucfirst($audience).' Referral',
                'type' => CampaignType::REFERRAL,
                'plan_id' => $plan->id,
                'config' => ['days_inviter' => 30, 'days_invitee' => 30],
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => true,
            ];
        }

        foreach ($campaigns as $campaign) {
            /*
             * Split by owner, the rule from #105 — and this was the worst of the
             * three seeders it applies to, because its admin editor already
             * existed. `updateOrCreate` rewrote the **entire row** on every run,
             * including the four columns `PATCH /admin/campaigns/{campaign}`
             * edits.
             *
             * The concrete failure: `launch-promo-*` ships inactive and is
             * *started* by flipping `is_active`. Any deploy that seeded therefore
             * switched a running promotional campaign back off — no error, no log
             * line, and diagnosed weeks later as "conversions dropped".
             *
             * Seeder-owned (identity, corrected every run): slug, name, type,
             * plan_id. UpdateCampaignRequest states outright that type, plan and
             * slug are not editable, so there is no contest over them.
             *
             * Admin-owned (written on create only): is_active, starts_at,
             * ends_at, config.
             *
             * The cost, taken knowingly: a config key added to this seeder later
             * will not reach environments that already have the row. That is the
             * right trade — an operator's tuning surviving a deploy matters more
             * than a new default arriving automatically, and the admin API is
             * audited where a silent seeder rewrite is not.
             */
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
