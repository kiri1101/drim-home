<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Enums\PlanAudience;
use App\Exceptions\BusinessRuleException;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\FeatureGateService;

/**
 * How many listings an agent may have live at once.
 *
 * Phase 11 built the whole entitlement system — `features`, `plan_feature` JSONB
 * values, tier resolution, grants, grace periods — and then nothing ever called
 * it. `FeatureGate::can()` and `::limit()` had zero call sites, so every paid tier
 * enforced exactly nothing and every agent had unlimited listings. This is the
 * call site.
 */
class ListingQuotaService
{
    private const FEATURE = 'max_active_listings';

    /**
     * Sentinel stored in `plan_feature.value` for the paid tiers.
     */
    private const UNLIMITED = -1;

    public function __construct(private FeatureGateService $featureGate) {}

    /**
     * @throws BusinessRuleException when publishing would exceed the agent's plan
     */
    public function assertCanPublish(User $agent): void
    {
        $limit = $this->limitFor($agent);

        if ($limit === self::UNLIMITED) {
            return;
        }

        $active = $this->activeListingCount($agent);

        if ($active >= $limit) {
            throw new BusinessRuleException(
                "Your plan allows {$limit} active listings and you have {$active}. Archive one, or upgrade your plan.",
                'LISTING_QUOTA_REACHED',
            );
        }
    }

    /**
     * The agent's live-listing allowance, with the free plan as the floor.
     *
     * `FeatureGateService::resolve()` returns null once a plan lapses and its grace
     * window closes, and `limit()` reports 0 for a null plan — so reading it
     * directly would mean an agent who never pays can publish **nothing**, while
     * `agent-free` sits in the database advertising five. The free tier is the
     * floor the paid tiers are measured against; without this it is unreachable
     * seeded data, which is the same defect this issue exists to fix one level up.
     *
     * Deliberately local rather than a change to `resolve()`: the Phase 11 soft
     * paywall contract (active → grace → null) is relied on elsewhere, notably by
     * `SubscriptionResource` to distinguish "paid" from "granted" from "in grace".
     * Widening it globally is a separate decision.
     *
     * Note what falls out of this for free: during grace the agent keeps the lapsed
     * plan's allowance, and when grace closes they drop to the free allowance —
     * listings already live stay live (nothing is retroactively unpublished), but
     * they cannot publish again until they are back under the limit.
     */
    public function limitFor(User $agent): int
    {
        $plan = $this->featureGate->effectivePlan($agent, PlanAudience::AGENT)
            ?? $this->freePlan();

        if ($plan === null) {
            return 0;
        }

        $value = $plan->features()
            ->where('slug', self::FEATURE)
            ->first()?->pivot?->value;

        if ($value === null) {
            return 0;
        }

        $decoded = json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);

        return is_numeric($decoded) ? (int) $decoded : 0;
    }

    public function activeListingCount(User $agent): int
    {
        return $agent->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->count();
    }

    /**
     * Tier 0 of the agent audience. Unique on (audience, tier_rank), so there is
     * exactly one.
     */
    private function freePlan(): ?Plan
    {
        return Plan::query()
            ->where('audience', PlanAudience::AGENT->value)
            ->where('tier_rank', 0)
            ->first();
    }
}
