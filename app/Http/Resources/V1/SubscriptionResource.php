<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Soft-paywall view of a user's subscription state for a single audience.
 *
 * `effective_plan` is the plan that currently grants access — either through an
 * active subscription/grant or through the grace window after expiry.
 * `is_in_grace_period` disambiguates the two. `paid_plan` exposes the active
 * paid subscription separately so the UI can distinguish "Premium because they
 * paid" from "Premium because of a launch grant".
 *
 * Both plans use PublicPlanResource, not the admin-shaped PlanResource (#141):
 * My plan must list only entitlements the code enforces, exactly as pricing
 * does since #130. The admin view keeps every seeded feature, because that is
 * what an admin configures.
 */
class SubscriptionResource extends JsonResource
{
    public function __construct(User $user, public readonly PlanAudience $audience)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $gate = app(FeatureGateService::class);
        /** @var User $user */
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
