<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\ListPlansRequest;
use App\Http\Resources\V1\PublicPlanResource;
use App\Models\Plan;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    #[Endpoint(title: 'List the plans on sale')]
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
