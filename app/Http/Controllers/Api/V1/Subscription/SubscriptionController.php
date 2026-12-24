<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\ShowCurrentSubscriptionRequest;
use App\Http\Requests\Subscription\SubscribeRequest;
use App\Http\Resources\V1\SubscriptionResource;
use App\Models\Plan;
use App\Services\Payment\PaymentService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
    public function __construct(
        private PaymentService $paymentService,
    ) {}

    #[Endpoint(title: 'Show the user\'s current subscription')]
    public function current(ShowCurrentSubscriptionRequest $request): JsonResponse
    {
        $resource = new SubscriptionResource($request->user(), $request->audience());

        return response()->json([
            'data' => $resource->toArray($request),
        ]);
    }

    #[Endpoint(title: 'Start a subscription payment')]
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
