<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BillingPeriod;
use App\Enums\PlanAudience;
use App\Models\Currency;
use App\Models\Feature;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use RuntimeException;

class PlanSeeder extends Seeder
{
    /**
     * Tentative launch pricing — confirmed in plan/context.md (Agent: Free/Pro/Premium,
     * Renter: Free/Explorer/Premium). All values stored as DB records so they can be
     * adjusted from the admin dashboard without code changes.
     */
    public function run(): void
    {
        $xaf = Currency::query()->where('iso_code', 'XAF')->first();

        if ($xaf === null) {
            throw new RuntimeException('CurrencySeeder must run before PlanSeeder (XAF currency missing).');
        }

        $plans = [
            // Agents
            [
                'slug' => 'agent-free',
                'name' => 'Agent Free',
                'audience' => PlanAudience::AGENT,
                'tier_rank' => 0,
                'price' => 0,
                'description' => 'Verified profile, up to 5 active listings, basic messaging, accept bookings.',
                'features' => [
                    'max_active_listings' => 5,
                ],
            ],
            [
                'slug' => 'agent-pro',
                'name' => 'Agent Pro',
                'audience' => PlanAudience::AGENT,
                'tier_rank' => 1,
                'price' => 5000,
                'description' => 'Unlimited listings, lead management, analytics, response-time badge, zone coverage.',
                'features' => [
                    'max_active_listings' => -1, // -1 = unlimited
                    'listing_analytics' => true,
                    'lead_management' => true,
                    'response_time_badge' => true,
                    'zone_coverage_declaration' => true,
                ],
            ],
            [
                'slug' => 'agent-premium',
                'name' => 'Agent Premium',
                'audience' => PlanAudience::AGENT,
                'tier_rank' => 2,
                'price' => 10000,
                'description' => 'Everything in Pro + featured placement, search priority, CRM, monthly performance report.',
                'features' => [
                    'max_active_listings' => -1,
                    'listing_analytics' => true,
                    'lead_management' => true,
                    'response_time_badge' => true,
                    'zone_coverage_declaration' => true,
                    'featured_placement' => true,
                    'search_priority' => true,
                    'monthly_performance_report' => true,
                ],
            ],

            // Renters
            [
                'slug' => 'renter-free',
                'name' => 'Renter Free',
                'audience' => PlanAudience::RENTER,
                'tier_rank' => 0,
                'price' => 0,
                'description' => 'Browse listings, contact agents, book visits, basic search.',
                'features' => [],
            ],
            [
                'slug' => 'renter-explorer',
                'name' => 'Renter Explorer',
                'audience' => PlanAudience::RENTER,
                'tier_rank' => 1,
                'price' => 2500,
                'description' => 'Heatmaps, neighborhood scores, exit-review summaries, find-my-neighborhood.',
                'features' => [
                    'heatmaps' => true,
                    'neighborhood_scores' => true,
                    'exit_review_summaries' => true,
                    'find_my_neighborhood' => true,
                ],
            ],
            [
                'slug' => 'renter-premium',
                'name' => 'Renter Premium',
                'audience' => PlanAudience::RENTER,
                'tier_rank' => 2,
                'price' => 6000,
                'description' => 'Everything in Explorer + AI alerts, rent-trend analysis, commute overlays, priority alerts.',
                'features' => [
                    'heatmaps' => true,
                    'neighborhood_scores' => true,
                    'exit_review_summaries' => true,
                    'find_my_neighborhood' => true,
                    'ai_alerts' => true,
                    'rent_trend_analysis' => true,
                    'commute_overlays' => true,
                    'priority_alerts' => true,
                ],
            ],
        ];

        foreach ($plans as $row) {
            $features = $row['features'];
            unset($row['features']);

            $plan = Plan::updateOrCreate(
                ['slug' => $row['slug']],
                [
                    ...$row,
                    'currency_id' => $xaf->id,
                    'billing_period' => BillingPeriod::MONTHLY,
                    'is_active' => true,
                ],
            );

            $sync = [];

            foreach ($features as $featureSlug => $value) {
                $feature = Feature::query()->where('slug', $featureSlug)->first();

                if ($feature === null) {
                    throw new RuntimeException("Feature '{$featureSlug}' missing — FeatureSeeder must run before PlanSeeder.");
                }

                $sync[$feature->id] = ['value' => json_encode($value)];
            }

            $plan->features()->sync($sync);
        }
    }
}
