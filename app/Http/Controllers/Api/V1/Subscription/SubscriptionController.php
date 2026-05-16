<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\ShowCurrentSubscriptionRequest;
use App\Http\Resources\V1\SubscriptionResource;
use Illuminate\Http\JsonResponse;

class SubscriptionController extends Controller
{
    /**
     * Return the authenticated user's effective subscription state for the
     * requested audience — covers the soft paywall by surfacing
     * `is_in_grace_period` + `grace_until` alongside the active plan.
     */
    public function current(ShowCurrentSubscriptionRequest $request): JsonResponse
    {
        $resource = new SubscriptionResource($request->user(), $request->audience());

        return response()->json([
            'data' => $resource->toArray($request),
        ]);
    }
}
