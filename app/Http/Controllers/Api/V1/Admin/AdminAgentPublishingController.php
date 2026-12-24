<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevokePublishingRequest;
use App\Http\Resources\V1\AdminUserResource;
use App\Http\Resources\V1\VisitResource;
use App\Models\User;
use App\Services\Admin\AgentPublishingService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAgentPublishingController extends Controller
{
    public function __construct(private AgentPublishingService $publishing) {}

    #[Endpoint(title: 'Withdraw an agent\'s publishing rights')]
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

    #[Endpoint(title: 'Restore an agent\'s publishing rights')]
    public function restore(Request $request, User $user): JsonResponse
    {
        $user = $this->publishing->restore($user, $request->user(), $request->input('reason'));

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Publishing access restored. Listings that were returned to draft are not republished automatically.',
        ]);
    }
}
