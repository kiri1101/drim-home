<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Visit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visit\BookVisitRequest;
use App\Http\Requests\Visit\ConfirmVisitRequest;
use App\Http\Requests\Visit\ListVisitRequest;
use App\Http\Requests\Visit\ResolveDisputeRequest;
use App\Http\Resources\V1\VisitResource;
use App\Models\Visit;
use App\Services\Visit\VisitDisputeService;
use App\Services\Visit\VisitService;
use Illuminate\Http\JsonResponse;

class VisitController extends Controller
{
    public function __construct(
        private VisitService $visitService,
        private VisitDisputeService $disputeService,
    ) {}

    /**
     * List visits for the authenticated user.
     */
    public function index(ListVisitRequest $request): JsonResponse
    {
        $visits = $this->visitService->listForUser($request->user(), $request->validated());

        return response()->json(
            VisitResource::collection($visits)->response()->getData(true),
        );
    }

    /**
     * Book a new visit on a listing. Pure scheduling — no payment flow.
     */
    public function store(BookVisitRequest $request): JsonResponse
    {
        $visit = $this->visitService->book($request->user(), $request->validated());

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit booked successfully.',
        ], 201);
    }

    /**
     * Show a single visit.
     */
    public function show(Visit $visit): JsonResponse
    {
        $this->authorize('view', $visit);

        $visit->load([
            'marketActivity',
            'renter' => $this->visitService->renterWithTrustSignalsEagerLoader(),
            'agent',
        ]);

        return response()->json([
            'data' => new VisitResource($visit),
        ]);
    }

    /**
     * Agent accepts a visit request. Scheduling only: attendance is recorded
     * separately through confirm(), once the visit time has passed.
     */
    public function accept(Visit $visit): JsonResponse
    {
        $this->authorize('accept', $visit);

        $visit = $this->visitService->accept($visit);

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit accepted.',
        ]);
    }

    /**
     * Confirm attendance at a visit.
     */
    public function confirm(ConfirmVisitRequest $request, Visit $visit): JsonResponse
    {
        $this->authorize('confirm', $visit);

        $visit = $this->visitService->confirm($visit, $request->user(), $request->validated());

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit confirmed.',
        ]);
    }

    /**
     * Cancel a visit.
     */
    public function cancel(Visit $visit): JsonResponse
    {
        $this->authorize('cancel', $visit);

        $visit = $this->visitService->cancel($visit);

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit cancelled.',
        ]);
    }

    /**
     * Dispute a visit.
     */
    public function dispute(Visit $visit): JsonResponse
    {
        $this->authorize('dispute', $visit);

        $visit = $this->visitService->dispute($visit);

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit disputed.',
        ]);
    }

    /**
     * Admin: resolve a disputed visit. Symmetric reputation outcomes —
     * upheld penalises the agent, dismissed penalises the renter.
     */
    public function resolveDispute(ResolveDisputeRequest $request, Visit $visit): JsonResponse
    {
        $visit = $this->disputeService->resolve(
            $visit,
            $request->user(),
            $request->outcome(),
            $request->validated('notes'),
        );

        $visit->load([
            'marketActivity',
            'renter' => $this->visitService->renterWithTrustSignalsEagerLoader(),
            'agent',
        ]);

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Dispute resolved.',
        ]);
    }
}
