<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevokePublishingRequest;
use App\Http\Resources\V1\AdminUserResource;
use App\Http\Resources\V1\VisitResource;
use App\Models\User;
use App\Services\Admin\AgentPublishingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAgentPublishingController extends Controller
{
    public function __construct(private AgentPublishingService $publishing) {}

    /**
     * Withdraw an agent's publishing rights.
     *
     * The response carries the agent's upcoming visits, because an admin acting on
     * a fraud report should not have to go looking to discover that renters are
     * due to meet this agent in the next few days. They are reported, never
     * cancelled — see the service for why.
     */
    public function revoke(RevokePublishingRequest $request, User $user): JsonResponse
    {
        $result = $this->publishing->revoke(
            $user,
            $request->user(),
            $request->validated('reason'),
            $request->boolean('take_down_listings'),
        );

        return response()->json([
            'data' => new AdminUserResource($user->fresh()->load(['roles', 'profile'])),
            'listings_taken_down' => $result['listings_taken_down'],
            'upcoming_visits' => VisitResource::collection($result['upcoming_visits']),
            'upcoming_visit_count' => $result['upcoming_visit_count'],
            'message' => 'Publishing access withdrawn.',
        ]);
    }

    /**
     * Give publishing rights back. Does not republish anything that was pulled.
     */
    public function restore(Request $request, User $user): JsonResponse
    {
        $user = $this->publishing->restore($user, $request->user(), $request->input('reason'));

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Publishing access restored. Listings that were returned to draft are not republished automatically.',
        ]);
    }
}
