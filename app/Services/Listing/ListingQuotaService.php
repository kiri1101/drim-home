<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\EnforcedFeature;
use App\Enums\MarketActivityStatus;
use App\Enums\PlanAudience;
use App\Exceptions\BusinessRuleException;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\ListingsUnpublishedNotification;
use App\Services\Media\MediaVisibilityService;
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
    private const FEATURE = EnforcedFeature::MAX_ACTIVE_LISTINGS->value;

    /**
     * Sentinel stored in `plan_feature.value` for the paid tiers.
     */
    private const UNLIMITED = -1;

    /** Agents read per sweep iteration. Bounds peak memory on a full-platform pass. */
    private const SWEEP_CHUNK_SIZE = 200;

    public function __construct(
        private FeatureGateService $featureGate,
        private ListingTakedownService $takedown,
        private MediaVisibilityService $mediaVisibility,
    ) {}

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
        return $this->limitFromPlan(
            $this->featureGate->effectivePlan($agent, PlanAudience::AGENT) ?? $this->freePlan(),
        );
    }

    /**
     * The free tier's allowance — what an agent drops to once every paid plan and
     * its grace window are behind them.
     */
    private function freePlanLimit(): int
    {
        return $this->limitFromPlan($this->freePlan());
    }

    /**
     * Read `max_active_listings` off a plan's pivot.
     *
     * Deliberately reads the pivot directly rather than going through
     * `FeatureGateService::limit()`: that resolves the *user's* effective plan,
     * whereas both callers here have already decided which plan they mean.
     */
    private function limitFromPlan(?Plan $plan): int
    {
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
     * Return every over-limit agent's live listings to draft, and tell them.
     *
     * **The condition is "active listings > current limit", not "plan expired".**
     * The over-limit state has two causes — a lapsed plan, and an admin lowering an
     * allowance through the plan-features API — and only the general form covers
     * both. Writing it as an expiry check would silently ignore half the cases.
     *
     * There is also no event to hang this on: a plan does not expire actively, it
     * stops being current (audit #51). `subscriptions:check-expiring` fires *before*
     * expiry as a reminder; nothing fires at expiry or at grace-close. Hence a
     * scheduled sweep.
     *
     * Naturally idempotent: after a sweep the agent's active count is 0, so the
     * condition cannot match again until they republish. Proven by test rather than
     * assumed.
     *
     * @return int the number of agents swept
     */
    public function sweepOverLimitAgents(): int
    {
        $swept = 0;

        /*
         * chunkById over agents, not listings — and it is load-bearing here rather
         * than habit. The filter is "has at least one active listing", and sweeping
         * an agent removes them from that set, so rows leave the result set as we
         * work. An offset-paginated `chunk()` would skip agents (the #32 lesson).
         */
        User::query()
            ->whereHas('marketActivities', fn ($q) => $q->where('status', MarketActivityStatus::ACTIVE->value))
            ->with('profile')
            ->chunkById(self::SWEEP_CHUNK_SIZE, function ($agents) use (&$swept): void {
                foreach ($agents as $agent) {
                    $swept += $this->sweepAgent($agent) ? 1 : 0;
                }

                /*
                 * FeatureGateService memoizes plan resolution per user and is a
                 * container singleton, so its cache is unbounded across a sweep of
                 * every agent on the platform. Flushing per chunk keeps peak memory
                 * proportional to the chunk rather than to the agent count.
                 */
                $this->featureGate->flush();
            });

        return $swept;
    }

    /**
     * @return bool whether this agent was over the limit and swept
     */
    private function sweepAgent(User $agent): bool
    {
        $limit = $this->limitFor($agent);

        if ($limit === self::UNLIMITED) {
            return false;
        }

        if ($this->activeListingCount($agent) <= $limit) {
            return false;
        }

        $uuids = $this->takedown->returnLiveListingsToDraft($agent);

        if ($uuids === []) {
            return false;
        }

        // The listings are off the market; the photos have to follow (#113).
        $this->mediaVisibility->syncForAgent($agent->id);

        $agent->notify(new ListingsUnpublishedNotification(count($uuids), $limit));

        return true;
    }

    /**
     * How many listings an agent would lose if their plan lapsed right now.
     *
     * Feeds the expiry reminder so the warning reaches only agents who would
     * actually lose something — a blanket warning is noise for the majority, who
     * are already inside the free allowance and lose nothing.
     */
    public function listingsAtRiskOnLapse(User $agent): int
    {
        $freeLimit = $this->freePlanLimit();

        if ($freeLimit === self::UNLIMITED) {
            return 0;
        }

        $active = $this->activeListingCount($agent);

        // All of them come down, not the excess — so the number at risk is the
        // full live count, not the overshoot.
        return $active > $freeLimit ? $active : 0;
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
