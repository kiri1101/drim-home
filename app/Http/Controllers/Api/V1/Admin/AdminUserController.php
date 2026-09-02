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
use Illuminate\Http\JsonResponse;

class AdminUserController extends Controller
{
    public function __construct(private UserModerationService $moderation) {}

    /**
     * Paginated user directory with search (name/email/phone) and filters by
     * role, profile status, and identity-verification state.
     */
    public function index(ListUsersRequest $request): JsonResponse
    {
        $perPage = (int) $request->validated('per_page', 15);

        $users = User::query()
            /*
             * subscriptions.plan and grants.plan are loaded because
             * AdminUserResource resolves each agent's listing allowance, which
             * walks the effective-plan chain. withCount saves a second query per
             * row on top of that (#102).
             */
            ->with(['roles', 'profile', 'trustScore', 'subscriptions.plan', 'grants.plan'])
            ->withCount(['marketActivities as active_listings_count' => fn ($q) => $q->where('status', MarketActivityStatus::ACTIVE->value)])
            ->when($request->validated('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'ilike', "%{$search}%")
                        ->orWhere('last_name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%");
                });
            })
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

    /**
     * Full detail for one user, including trust breakdown and subscriptions.
     */
    public function show(User $user): JsonResponse
    {
        $user->load(['roles', 'profile.country', 'trustScore', 'subscriptions.plan']);

        return response()->json([
            'data' => new AdminUserResource($user),
        ]);
    }

    public function suspend(SuspendUserRequest $request, User $user): JsonResponse
    {
        $user = $this->moderation->suspend($user, $request->user(), $request->validated('reason'));

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Account suspended.',
        ]);
    }

    public function reactivate(User $user): JsonResponse
    {
        $user = $this->moderation->reactivate($user, request()->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Account reactivated.',
        ]);
    }

    public function assignRole(AssignRoleRequest $request, User $user): JsonResponse
    {
        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();
        $user = $this->moderation->assignRole($user, $role, $request->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Role assigned.',
        ]);
    }

    public function stripRole(User $user, Role $role): JsonResponse
    {
        $user = $this->moderation->stripRole($user, $role, request()->user());

        return response()->json([
            'data' => new AdminUserResource($user->load(['roles', 'profile'])),
            'message' => 'Role removed.',
        ]);
    }
}
