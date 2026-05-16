<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\User;

/**
 * Thin user-scoped facade over FeatureGateService — exists so call sites read as
 * `FeatureGateService::for($user)->can('heatmaps')` instead of passing the user
 * to every method.
 */
class FeatureGate
{
    public function __construct(
        private readonly FeatureGateService $service,
        private readonly User $user,
    ) {}

    public function plan(PlanAudience $audience): ?Plan
    {
        return $this->service->effectivePlan($this->user, $audience);
    }

    public function can(string $featureSlug, ?PlanAudience $audience = null): bool
    {
        $audience ??= $this->defaultAudience();

        return $this->service->can($this->user, $audience, $featureSlug);
    }

    public function limit(string $featureSlug, ?PlanAudience $audience = null): int
    {
        $audience ??= $this->defaultAudience();

        return $this->service->limit($this->user, $audience, $featureSlug);
    }

    /**
     * Most feature checks know which audience they live in (e.g. listing-quota
     * checks are inherently agent-scoped). When the call site does not specify
     * one, fall back to whichever audience the user has the highest active tier
     * in, then renter, then agent — so a user with no subscription still gets
     * a deterministic answer.
     */
    private function defaultAudience(): PlanAudience
    {
        $agentPlan = $this->service->effectivePlan($this->user, PlanAudience::AGENT);
        $renterPlan = $this->service->effectivePlan($this->user, PlanAudience::RENTER);

        if ($agentPlan && $renterPlan) {
            return $agentPlan->tier_rank >= $renterPlan->tier_rank
                ? PlanAudience::AGENT
                : PlanAudience::RENTER;
        }

        if ($agentPlan) {
            return PlanAudience::AGENT;
        }

        return PlanAudience::RENTER;
    }
}
