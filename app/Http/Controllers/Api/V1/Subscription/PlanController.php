<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\ListPlansRequest;
use App\Http\Resources\V1\PublicPlanResource;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    /**
     * Plans on sale, for the public pricing page (#132). Public because the
     * page is visible to guests; the returned `id` is what
     * `POST /subscriptions/{plan}/subscribe` takes.
     *
     * Only active plans (#130 takes plans with no enforced entitlement off
     * sale), grouped by audience in tier order.
     */
    public function index(ListPlansRequest $request): JsonResponse
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->when($request->validated('audience'), fn ($query, string $audience) => $query->where('audience', $audience))
            ->with(['currency', 'features'])
            ->orderBy('audience')
            ->orderBy('tier_rank')
            ->get();

        return response()->json([
            'data' => PublicPlanResource::collection($plans),
        ]);
    }
}
