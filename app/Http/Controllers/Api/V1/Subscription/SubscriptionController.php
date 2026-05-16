<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\ShowCurrentSubscriptionRequest;
use App\Http\Requests\Subscription\SubscribeRequest;
use App\Http\Resources\V1\SubscriptionResource;
use App\Models\Plan;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
    public function __construct(
        private PaymentService $paymentService,
    ) {}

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

    /**
     * Start a CinetPay subscription charge for the given plan. Returns the
     * gateway redirect URL the frontend should open in-window; on success the
     * webhook will activate `user_subscriptions` idempotently.
     *
     * Plans that are inactive or priced at zero are rejected: free plans
     * exist as the resolver's null-state baseline, not as something a user
     * can deliberately pay for.
     */
    public function subscribe(SubscribeRequest $request, Plan $plan): JsonResponse
    {
        if (! $plan->is_active) {
            return response()->json([
                'message' => 'This plan is not available for subscription.',
                'code' => 'PLAN_NOT_AVAILABLE',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((float) $plan->price <= 0) {
            return response()->json([
                'message' => 'Free plans do not require a subscription.',
                'code' => 'PLAN_NOT_PURCHASABLE',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $payload = $this->paymentService->initializeSubscriptionCharge(
            $request->user(),
            $plan,
            ['return_url' => $request->validated('return_url')],
        );

        return response()->json([
            'data' => $payload,
        ], Response::HTTP_ACCEPTED);
    }
}
