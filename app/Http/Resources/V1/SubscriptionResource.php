<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function __construct(User $user, public readonly PlanAudience $audience)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        $gate = app(FeatureGateService::class);
        $user = $this->resource;

        $effectivePlan = $gate->effectivePlan($user, $this->audience);
        $paidPlan = $gate->paidPlan($user, $this->audience);

        return [
            'audience' => [
                'value' => $this->audience->value,
                'label' => $this->audience->label(),
            ],
            'effective_plan' => $effectivePlan !== null ? new PublicPlanResource($this->loadPlanRelations($effectivePlan)) : null,
            'effective_until' => $gate->effectiveUntil($user, $this->audience),
            'is_in_grace_period' => $gate->isInGracePeriod($user, $this->audience),
            'grace_until' => $gate->graceUntil($user, $this->audience),
            'paid_plan' => $paidPlan !== null ? new PublicPlanResource($this->loadPlanRelations($paidPlan)) : null,
        ];
    }

    private function loadPlanRelations(Plan $plan): Plan
    {
        return $plan->loadMissing(['features', 'currency']);
    }
}
