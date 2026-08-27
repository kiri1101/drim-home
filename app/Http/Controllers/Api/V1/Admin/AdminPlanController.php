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
use App\Services\Listing\ListingQuotaService;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Http\JsonResponse;

/**
 * Read and edit what each plan entitles its subscribers to.
 *
 * Plan feature values were seed-only until now: changing an allowance meant a
 * deploy or a tinker session. That was tolerable while nothing enforced them,
 * and stopped being tolerable once {@see ListingQuotaService}
 * turned `max_active_listings` into a rule agents actually hit.
 */
class AdminPlanController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private FeatureGateService $featureGate,
    ) {}

    /**
     * Every plan with its currency and its feature values.
     */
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

    /**
     * Set one feature's value on one plan, creating the pivot row when the plan
     * did not previously carry the feature (which is how a feature is granted to
     * a tier that never had it).
     *
     * The gate is flushed because it memoizes `{plan}:{feature}` for the life of
     * the request; a caller later in this same request would otherwise read the
     * pre-write value.
     */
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
                // Decoded rather than raw JSON text: the trail is read by humans
                // during an incident, and `"true"` vs `true` is exactly the kind
                // of ambiguity that wastes their time.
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
