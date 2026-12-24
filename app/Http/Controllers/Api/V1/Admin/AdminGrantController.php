<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IssueGrantRequest;
use App\Http\Resources\V1\GrantResource;
use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Subscription\GrantService;
use Dedoc\Scramble\Attributes\Endpoint;
use Symfony\Component\HttpFoundation\Response;

class AdminGrantController extends Controller
{
    public function __construct(
        private GrantService $grants,
        private AuditService $audit,
    ) {}

    #[Endpoint(title: 'Issue a free plan grant to a user')]
    public function store(IssueGrantRequest $request): Response
    {
        $user = User::query()->where('uuid', $request->validated('user'))->firstOrFail();
        $plan = Plan::query()->where('uuid', $request->validated('plan'))->firstOrFail();
        $days = (int) $request->validated('days');
        $reason = $request->validated('reason');

        $grant = $this->grants->issueManual($user, $plan, $days, $reason, $request->user());

        $this->audit->record($request->user(), AuditAction::GrantIssued->value, $user, [
            'plan' => $plan->slug,
            'days' => $days,
            'reason' => $reason,
        ]);

        return response()->json([
            'data' => new GrantResource($grant->load('plan')),
            'message' => 'Grant issued.',
        ], Response::HTTP_CREATED);
    }

    #[Endpoint(title: 'List a user\'s grants')]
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
