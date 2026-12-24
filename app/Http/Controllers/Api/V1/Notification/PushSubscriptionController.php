<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\StorePushSubscriptionRequest;
use App\Models\PushSubscription;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PushSubscriptionController extends Controller
{
    #[Endpoint(title: 'Register a browser for push notifications')]
    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint' => $request->validated('endpoint')],
            [
                'user_id' => $request->user()->id,
                'public_key' => $request->validated('public_key'),
                'auth_token' => $request->validated('auth_token'),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512) ?: null,
                'last_used_at' => now(),
            ],
        );

        return response()->json([
            'data' => ['id' => $subscription->uuid],
            'message' => 'Notifications enabled on this device.',
        ], Response::HTTP_CREATED);
    }

    #[Endpoint(title: 'Remove a browser from push notifications')]
    public function destroy(Request $request): Response
    {
        $endpoint = (string) $request->input('endpoint');

        if ($endpoint !== '') {
            $request->user()->pushSubscriptions()->where('endpoint', $endpoint)->delete();
        }

        return response()->noContent();
    }
}
