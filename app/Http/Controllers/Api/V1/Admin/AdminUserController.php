<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MarketActivityStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignRoleRequest;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Http\Resources\V1\AdminUserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UserModerationService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AdminUserController extends Controller
{
    public function __construct(private UserModerationService $moderation) {}

    #[Endpoint(title: 'Search and filter users')]
    public function index(ListUsersRequest $request): JsonResponse
    {
        $perPage = (int) $request->validated('per_page', 15);

        $users = User::query()
            ->with(['roles', 'profile', 'trustScore', 'subscriptions.plan', 'grants.plan'])
            ->withCount(['marketActivities as active_listings_count' => fn ($q) => $q->where('status', MarketActivityStatus::ACTIVE->value)])
            ->when($request->validated('search'), fn ($query, $search) => $query->search($search))
            ->when($request->validated('role'), fn ($query, $role) => $query->whereHas('roles', fn ($q) => $q->where('name', $role)))
            ->when($request->validated('status'), fn ($query, $status) => $query->whereHas('profile', fn ($q) => $q->where('status', $status)))
            ->when($request->has('verified'), function ($query) use ($request) {
                $verified = $request->boolean('verified');
                $constraint = fn ($q) => $q->where('status', VerificationStatus::APPROVED);

                $verified
                    ? $query->whereHas('identityVerifications', $constraint)
                    : $query->whereDoesntHave('identityVerifications', $constraint);
            })
            ->latest()
            ->paginate($perPage);

        return response()->json(
            AdminUserResource::collection($users)->response()->getData(true),
        );
    }

    #[Endpoint(title: 'Show a user with trust breakdown and subscriptions')]
    public function show(User $user): JsonResponse
    {
        $user->load(['roles', 'profile.country', 'trustScore', 'subscriptions.plan']);

        return response()->json([
            'data' => new AdminUserResource($user),
        ]);
    }

    #[Endpoint(title: 'Suspend a user')]
    public function suspend(SuspendUserRequest $request, User $user): JsonResponse
    {
        $user = $this->moderation->suspend($user, $request->user(), $request->validated('reason'));

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Account suspended.',
        ]);
    }

    #[Endpoint(title: 'Reactivate a user')]
    public function reactivate(User $user): JsonResponse
    {
        $user = $this->moderation->reactivate($user, request()->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Account reactivated.',
        ]);
    }

    #[Endpoint(title: 'Give a user a role')]
    public function assignRole(AssignRoleRequest $request, User $user): JsonResponse
    {
        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();
        $user = $this->moderation->assignRole($user, $role, $request->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Role assigned.',
        ]);
    }

    #[Endpoint(title: 'Remove a role from a user')]
    public function stripRole(User $user, Role $role): JsonResponse
    {
        $user = $this->moderation->stripRole($user, $role, request()->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Role removed.',
        ]);
    }
}
