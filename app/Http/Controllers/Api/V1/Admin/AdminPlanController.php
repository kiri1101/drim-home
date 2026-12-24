<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePlanFeatureRequest;
use App\Http\Resources\V1\PlanResource;
use App\Models\Feature;
use App\Models\Plan;
use App\Services\Audit\AuditService;
use App\Services\Subscription\FeatureGateService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AdminPlanController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private FeatureGateService $featureGate,
    ) {}

    #[Endpoint(title: 'List every plan with its currency and feature values')]
    public function index(): JsonResponse
    {
        $plans = Plan::query()
            ->with(['currency', 'features'])
            ->orderBy('audience')
            ->orderBy('tier_rank')
            ->get();

        return response()->json([
            'data' => PlanResource::collection($plans),
        ]);
    }

    #[Endpoint(title: 'Set the value of one feature on one plan')]
    public function updateFeature(UpdatePlanFeatureRequest $request, Plan $plan, Feature $feature): JsonResponse
    {
        $previous = $plan->features()->where('slug', $feature->slug)->first()?->pivot?->value;
        $value = $feature->value_type->serialize($request->validated()['value']);

        $plan->features()->syncWithoutDetaching([
            $feature->id => ['value' => $value],
        ]);

        $this->featureGate->flush();

        $this->audit->record(
            $request->user(),
            AuditAction::PlanFeatureUpdated->value,
            $plan,
            [
                'plan' => $plan->slug,
                'feature' => $feature->slug,
                'from' => $previous === null ? null : json_decode($previous, true, flags: JSON_THROW_ON_ERROR),
                'to' => json_decode($value, true, flags: JSON_THROW_ON_ERROR),
            ],
        );

        return response()->json([
            'data' => new PlanResource($plan->fresh()->load(['currency', 'features'])),
            'message' => 'Plan feature updated.',
        ]);
    }
}
