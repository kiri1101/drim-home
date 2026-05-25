<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use Illuminate\Support\Carbon;

/**
 * Resolves what a user can do based on their currently effective plan.
 *
 * Per-instance memoization keeps repeated `can()`/`limit()`/`effectivePlan()` calls
 * within a single request from re-querying the database. The service is registered
 * as a singleton in the container, so all callers in a request share the same cache.
 *
 * Phase 11.4 extends resolution to cover the soft-paywall grace window: once a
 * grant or paid subscription expires, the previous plan stays effective for
 * `platform_setting('subscription.grace_days')` more days. During grace, `can()`/`limit()`
 * answer as if the plan were still live, but `isInGracePeriod()` flips so callers
 * (notably SubscriptionResource) can surface an upgrade banner.
 */
class FeatureGateService
{
    /**
     * Memoized plan resolutions, keyed "{user_id}:{audience}".
     *
     * @var array<string, array{plan: ?Plan, ends_at: ?Carbon, in_grace: bool, grace_until: ?Carbon}>
     */
    private array $resolutionCache = [];

    /**
     * Memoized paid-only plan lookups, keyed "{user_id}:{audience}".
     *
     * @var array<string, ?Plan>
     */
    private array $paidPlanCache = [];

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
     * Highest-tier plan currently granting access — either via an active
     * subscription/grant, or, when none is active, the most recently expired
     * record within the grace window. Returns null only when the user has
     * never had a plan in this audience (or every prior record has aged out
     * of grace).
     */
    public function effectivePlan(User $user, PlanAudience $audience, ?Carbon $at = null): ?Plan
    {
        return $this->resolve($user, $audience, $at)['plan'];
    }

    /**
     * When access is set to lapse. During an active plan, the underlying
     * subscription/grant's `ends_at`/`expires_at`. During grace, `grace_until`.
     * Null when the user has no effective plan.
     */
    public function effectiveUntil(User $user, PlanAudience $audience, ?Carbon $at = null): ?Carbon
    {
        $resolution = $this->resolve($user, $audience, $at);

        if ($resolution['plan'] === null) {
            return null;
        }

        return $resolution['in_grace'] ? $resolution['grace_until'] : $resolution['ends_at'];
    }

    /**
     * True when the user's most recent subscription/grant has expired but
     * the configured grace window has not yet closed.
     */
    public function isInGracePeriod(User $user, PlanAudience $audience, ?Carbon $at = null): bool
    {
        return $this->resolve($user, $audience, $at)['in_grace'];
    }

    /**
     * Timestamp at which grace-window access lapses. Only populated while
     * the user is in grace; null while a plan is still active or once grace
     * has closed.
     */
    public function graceUntil(User $user, PlanAudience $audience, ?Carbon $at = null): ?Carbon
    {
        return $this->resolve($user, $audience, $at)['grace_until'];
    }

    /**
     * Highest-tier active *paid* subscription plan, ignoring grants and grace.
     * Drives the SubscriptionResource `paid_plan` field so the frontend can tell
     * "Premium because they paid" from "Premium because of a launch grant".
     */
    public function paidPlan(User $user, PlanAudience $audience, ?Carbon $at = null): ?Plan
    {
        $at ??= Carbon::now();
        $key = "{$user->id}:{$audience->value}";

        if (array_key_exists($key, $this->paidPlanCache)) {
            return $this->paidPlanCache[$key];
        }

        $plan = Plan::query()
            ->select('plans.*')
            ->join('user_subscriptions', 'user_subscriptions.plan_id', '=', 'plans.id')
            ->where('user_subscriptions.user_id', $user->id)
            ->where('user_subscriptions.status', SubscriptionStatus::ACTIVE->value)
            ->where('user_subscriptions.ends_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_subscriptions.deleted_at')
            ->orderByDesc('plans.tier_rank')
            ->first();

        return $this->paidPlanCache[$key] = $plan;
    }

    /**
     * Resolves whether the user's effective plan grants the given feature.
     *
     * Bool features → returns the stored boolean. Non-bool features →
     * returns true when the plan declares any value for the feature.
     * No effective plan → false.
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
     * Returns 0 when the user has no effective plan or the plan does not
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
        $this->resolutionCache = [];
        $this->paidPlanCache = [];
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
     * @return array{plan: ?Plan, ends_at: ?Carbon, in_grace: bool, grace_until: ?Carbon}
     */
    private function resolve(User $user, PlanAudience $audience, ?Carbon $at): array
    {
        $at ??= Carbon::now();
        $key = "{$user->id}:{$audience->value}";

        if (array_key_exists($key, $this->resolutionCache)) {
            return $this->resolutionCache[$key];
        }

        $active = $this->resolveActive($user, $audience, $at);

        if ($active !== null) {
            return $this->resolutionCache[$key] = [
                'plan' => $active['plan'],
                'ends_at' => $active['ends_at'],
                'in_grace' => false,
                'grace_until' => null,
            ];
        }

        $graceDays = (int) platform_setting('subscription.grace_days', 7);
        $cutoff = $at->copy()->subDays($graceDays);
        $grace = $this->resolveMostRecentlyExpired($user, $audience, $cutoff, $at);

        if ($grace !== null) {
            return $this->resolutionCache[$key] = [
                'plan' => $grace['plan'],
                'ends_at' => $grace['ends_at'],
                'in_grace' => true,
                'grace_until' => $grace['ends_at']->copy()->addDays($graceDays),
            ];
        }

        return $this->resolutionCache[$key] = [
            'plan' => null,
            'ends_at' => null,
            'in_grace' => false,
            'grace_until' => null,
        ];
    }

    /**
     * Pulls the highest-tier currently-active plan from subscriptions + grants.
     * Each table is queried independently (instead of a SQL UNION) so we can
     * return both the resolved plan and the underlying record's expiry.
     *
     * @return array{plan: Plan, ends_at: Carbon}|null
     */
    private function resolveActive(User $user, PlanAudience $audience, Carbon $at): ?array
    {
        $candidates = [];

        $sub = UserSubscription::query()
            ->select('user_subscriptions.*')
            ->join('plans', 'plans.id', '=', 'user_subscriptions.plan_id')
            ->where('user_subscriptions.user_id', $user->id)
            ->where('user_subscriptions.status', SubscriptionStatus::ACTIVE->value)
            ->where('user_subscriptions.ends_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_subscriptions.deleted_at')
            ->orderByDesc('plans.tier_rank')
            ->with('plan')
            ->first();

        if ($sub !== null) {
            $candidates[] = ['plan' => $sub->plan, 'ends_at' => $sub->ends_at];
        }

        $grant = UserGrant::query()
            ->select('user_grants.*')
            ->join('plans', 'plans.id', '=', 'user_grants.plan_id')
            ->where('user_grants.user_id', $user->id)
            ->where('user_grants.expires_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_grants.deleted_at')
            ->orderByDesc('plans.tier_rank')
            ->with('plan')
            ->first();

        if ($grant !== null) {
            $candidates[] = ['plan' => $grant->plan, 'ends_at' => $grant->expires_at];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => $b['plan']->tier_rank <=> $a['plan']->tier_rank);

        return $candidates[0];
    }

    /**
     * Finds the subscription/grant whose expiry is the most recent past timestamp
     * still inside the grace window. When both a sub and a grant fall in the
     * window, the one with the later expiry wins — that was the user's most
     * recent live access.
     *
     * @return array{plan: Plan, ends_at: Carbon}|null
     */
    private function resolveMostRecentlyExpired(User $user, PlanAudience $audience, Carbon $cutoff, Carbon $at): ?array
    {
        $candidates = [];

        $sub = UserSubscription::query()
            ->select('user_subscriptions.*')
            ->join('plans', 'plans.id', '=', 'user_subscriptions.plan_id')
            ->where('user_subscriptions.user_id', $user->id)
            ->where('user_subscriptions.ends_at', '<=', $at)
            ->where('user_subscriptions.ends_at', '>', $cutoff)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_subscriptions.deleted_at')
            ->orderByDesc('user_subscriptions.ends_at')
            ->with('plan')
            ->first();

        if ($sub !== null) {
            $candidates[] = ['plan' => $sub->plan, 'ends_at' => $sub->ends_at];
        }

        $grant = UserGrant::query()
            ->select('user_grants.*')
            ->join('plans', 'plans.id', '=', 'user_grants.plan_id')
            ->where('user_grants.user_id', $user->id)
            ->where('user_grants.expires_at', '<=', $at)
            ->where('user_grants.expires_at', '>', $cutoff)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_grants.deleted_at')
            ->orderByDesc('user_grants.expires_at')
            ->with('plan')
            ->first();

        if ($grant !== null) {
            $candidates[] = ['plan' => $grant->plan, 'ends_at' => $grant->expires_at];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => $b['ends_at']->getTimestamp() <=> $a['ends_at']->getTimestamp());

        return $candidates[0];
    }
}
