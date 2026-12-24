<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\User;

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
