<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Visit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visit\BookVisitRequest;
use App\Http\Requests\Visit\ConfirmVisitRequest;
use App\Http\Requests\Visit\ListVisitRequest;
use App\Http\Resources\V1\VisitResource;
use App\Models\Visit;
use App\Services\Visit\BookingPaymentService;
use App\Services\Visit\VisitService;
use Illuminate\Http\JsonResponse;

class VisitController extends Controller
{
    public function __construct(
        private VisitService $visitService,
        private BookingPaymentService $bookingPaymentService,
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
     * Book a new visit on a listing.
     *
     * Response envelope is `{data: {visit, payment?}}` for both payment paths.
     * `payment` is null on the wallet path and `{url, transaction_uuid,
     * expires_at}` on the gateway path.
     */
    public function store(BookVisitRequest $request): JsonResponse
    {
        $result = $this->bookingPaymentService->book($request->user(), $request->validated());

        return response()->json([
            'data' => [
                'visit' => new VisitResource($result['visit']),
                'payment' => $result['payment'],
            ],
            'message' => 'Visit booked successfully.',
        ], 201);
    }

    /**
     * Show a single visit.
     */
    public function show(Visit $visit): JsonResponse
    {
        $userId = request()->user()->id;

        if ($visit->renter_id !== $userId && $visit->agent_id !== $userId) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $visit->load(['marketActivity', 'renter', 'agent']);

        return response()->json([
            'data' => new VisitResource($visit),
        ]);
    }

    /**
     * Confirm attendance at a visit.
     */
    public function confirm(ConfirmVisitRequest $request, Visit $visit): JsonResponse
    {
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
        $visit = $this->visitService->cancel($visit, request()->user());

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
        $visit = $this->visitService->dispute($visit, request()->user());

        return response()->json([
            'data' => new VisitResource($visit),
            'message' => 'Visit disputed.',
        ]);
    }
}
