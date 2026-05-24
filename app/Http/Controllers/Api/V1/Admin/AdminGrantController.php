<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AdminActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IssueGrantRequest;
use App\Http\Resources\V1\GrantResource;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\AdminAuditService;
use App\Services\Subscription\GrantService;
use Symfony\Component\HttpFoundation\Response;

class AdminGrantController extends Controller
{
    public function __construct(
        private GrantService $grants,
        private AdminAuditService $audit,
    ) {}

    /**
     * Manually issue a free plan grant to a user (support/comp upgrades). The
     * reason is mandatory so the audit trail explains the freebie.
     */
    public function store(IssueGrantRequest $request): Response
    {
        $user = User::query()->where('uuid', $request->validated('user'))->firstOrFail();
        $plan = Plan::query()->where('uuid', $request->validated('plan'))->firstOrFail();
        $days = (int) $request->validated('days');
        $reason = $request->validated('reason');

        $grant = $this->grants->issueManual($user, $plan, $days, $reason, $request->user());

        $this->audit->record($request->user(), AdminActionType::GrantIssued->value, $user, [
            'plan' => $plan->slug,
            'days' => $days,
            'reason' => $reason,
        ]);

        return response()->json([
            'data' => new GrantResource($grant->load('plan')),
            'message' => 'Grant issued.',
        ], Response::HTTP_CREATED);
    }

    /**
     * List a user's grants, newest first.
     */
    public function forUser(User $user): Response
    {
        $grants = $user->grants()
            ->with(['plan', 'campaign'])
            ->latest('granted_at')
            ->paginate(15);

        return response()->json(
            GrantResource::collection($grants)->response()->getData(true),
        );
    }
}
