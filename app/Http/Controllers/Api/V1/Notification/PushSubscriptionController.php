<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\StorePushSubscriptionRequest;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where a browser registers and withdraws its push endpoint (#115).
 */
class PushSubscriptionController extends Controller
{
    /**
     * Register this browser, or move an existing endpoint to this user.
     *
     * Keyed on the endpoint rather than the user, for two reasons that both bite
     * in practice: a browser re-subscribes on every service worker update, and
     * inserting each time would give a daily user a duplicate notification per
     * update; and on a shared device the endpoint must follow whoever signed in
     * last, or it keeps delivering the previous user's notifications.
     */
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

    /**
     * Withdraw this browser.
     *
     * Scoped to the caller's own subscriptions and returns 204 either way. A 404
     * for someone else's endpoint would confirm that endpoint exists — telling a
     * caller something true about another user's device.
     */
    public function destroy(Request $request): Response
    {
        $endpoint = (string) $request->input('endpoint');

        if ($endpoint !== '') {
            $request->user()->pushSubscriptions()->where('endpoint', $endpoint)->delete();
        }

        return response()->noContent();
    }
}
