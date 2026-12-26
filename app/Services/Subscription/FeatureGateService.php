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

class FeatureGateService
{
    private array $resolutionCache = [];

    private array $paidPlanCache = [];

    private array $featureCache = [];

    public function for(User $user): FeatureGate
    {
        return new FeatureGate($this, $user);
    }

    public function effectivePlan(User $user, PlanAudience $audience, ?Carbon $at = null): ?Plan
    {
        return $this->resolve($user, $audience, $at)['plan'];
    }

    public function effectiveUntil(User $user, PlanAudience $audience, ?Carbon $at = null): ?Carbon
    {
        $resolution = $this->resolve($user, $audience, $at);

        if ($resolution['plan'] === null) {
            return null;
        }

        return $resolution['in_grace'] ? $resolution['grace_until'] : $resolution['ends_at'];
    }

    public function isInGracePeriod(User $user, PlanAudience $audience, ?Carbon $at = null): bool
    {
        return $this->resolve($user, $audience, $at)['in_grace'];
    }

    public function graceUntil(User $user, PlanAudience $audience, ?Carbon $at = null): ?Carbon
    {
        return $this->resolve($user, $audience, $at)['grace_until'];
    }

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

    private function resolve(User $user, PlanAudience $audience, ?Carbon $at): array
    {
        $at ??= Carbon::now();
        $key = "{$user->id}:{$audience->value}";

        if (array_key_exists($key, $this->resolutionCache)) {
            return $this->resolutionCache[$key];
        }

        $active = $this->resolveActive($user, $audience, $at);

        if ($active !== null && $active['plan']->tier_rank > 0) {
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

        if ($active !== null) {
            return $this->resolutionCache[$key] = [
                'plan' => $active['plan'],
                'ends_at' => $active['ends_at'],
                'in_grace' => false,
                'grace_until' => null,
            ];
        }

        return $this->resolutionCache[$key] = [
            'plan' => null,
            'ends_at' => null,
            'in_grace' => false,
            'grace_until' => null,
        ];
    }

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
            ->where('user_grants.expires_at', '>', $at)
            ->where('plans.audience', $audience->value)
            ->whereNull('plans.deleted_at')
            ->whereNull('user_grants.deleted_at')
            ->orderByDesc('plans.tier_rank')
            ->orderByDesc('user_grants.expires_at')
            ->with('plan')
            ->first();

        if ($grant !== null) {
            $candidates[] = ['plan' => $grant->plan, 'ends_at' => $grant->expires_at];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => [$b['plan']->tier_rank, $b['ends_at']->getTimestamp()] <=> [$a['plan']->tier_rank, $a['ends_at']->getTimestamp()]);

        return $candidates[0];
    }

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
            ->where('plans.tier_rank', '>', 0)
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
            ->where('plans.tier_rank', '>', 0)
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
