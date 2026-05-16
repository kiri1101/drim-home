<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Resolves what a user can do based on their currently effective plan.
 *
 * Per-instance memoization keeps repeated `can()`/`limit()`/`effectivePlan()` calls
 * within a single request from re-querying the database. The service is registered
 * as a singleton in the container, so all callers in a request share the same cache.
 */
class FeatureGateService
{
    /**
     * Memoized plan resolutions, keyed "{user_id}:{audience}".
     *
     * @var array<string, ?Plan>
     */
    private array $planCache = [];

    /**
     * Memoized feature values per plan id, keyed "{plan_id}:{feature_slug}".
     *
     * @var array<string, mixed>
     */
    private array $featureCache = [];

    public function for(User $user): FeatureGate
    {
        return new FeatureGate($this, $user);
    }

    /**
     * Highest-tier active plan for the user in the given audience, or null
     * when the user has no active paid subscription (Phase 11.2 baseline —
     * grants are folded in by Phase 11.3).
     */
    public function effectivePlan(User $user, PlanAudience $audience, ?Carbon $at = null): ?Plan
    {
        $at ??= Carbon::now();
        $key = "{$user->id}:{$audience->value}";

        if (array_key_exists($key, $this->planCache)) {
            return $this->planCache[$key];
        }

        $plan = $this->resolveBestPaidPlan($user, $audience, $at);

        return $this->planCache[$key] = $plan;
    }

    /**
     * Resolves whether the user's effective plan grants the given feature.
     *
     * Bool features → returns the stored boolean. Non-bool features →
     * returns true when the plan declares any value for the feature.
     * No active plan → false.
     */
    public function can(User $user, PlanAudience $audience, string $featureSlug): bool
    {
        $value = $this->featureValue($user, $audience, $featureSlug);

        if ($value === null) {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        return true;
    }

    /**
     * Numeric limit for the feature. `-1` is the "unlimited" sentinel.
     * Returns 0 when the user has no active plan or the plan does not
     * declare the feature.
     */
    public function limit(User $user, PlanAudience $audience, string $featureSlug): int
    {
        $value = $this->featureValue($user, $audience, $featureSlug);

        if ($value === null) {
            return 0;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }

    public function flush(): void
    {
        $this->planCache = [];
        $this->featureCache = [];
    }

    private function featureValue(User $user, PlanAudience $audience, string $featureSlug): mixed
    {
        $plan = $this->effectivePlan($user, $audience);

        if ($plan === null) {
            return null;
        }

        $key = "{$plan->id}:{$featureSlug}";

        if (array_key_exists($key, $this->featureCache)) {
            return $this->featureCache[$key];
        }

        $pivot = $plan->features()
            ->where('slug', $featureSlug)
            ->first()
            ?->pivot
            ?->value;

        return $this->featureCache[$key] = $pivot === null
            ? null
            : json_decode($pivot, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Pulls the highest-tier plan from the union of (active paid subscriptions,
     * active grants) for the given audience. Grants and paid subs are equal
     * peers — whichever yields the higher tier_rank wins.
     */
    private function resolveBestPaidPlan(User $user, PlanAudience $audience, Carbon $at): ?Plan
    {
        $fromSubscriptions = Plan::query()
            ->join('user_subscriptions', 'user_subscriptions.plan_id', '=', 'plans.id')
            ->where('user_subscriptions.user_id', $user->id)
            ->where('user_subscriptions.status', 'active')
            ->where('user_subscriptions.ends_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_subscriptions.deleted_at')
            ->select('plans.*');

        $fromGrants = Plan::query()
            ->join('user_grants', 'user_grants.plan_id', '=', 'plans.id')
            ->where('user_grants.user_id', $user->id)
            ->where('user_grants.expires_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_grants.deleted_at')
            ->select('plans.*');

        return $fromSubscriptions
            ->union($fromGrants)
            ->orderByDesc('tier_rank')
            ->first();
    }
}
