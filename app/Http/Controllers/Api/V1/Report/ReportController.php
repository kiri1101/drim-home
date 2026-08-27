<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Report;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ListReportsRequest;
use App\Http\Requests\Report\ReviewReportRequest;
use App\Http\Requests\Report\SubmitReportRequest;
use App\Http\Resources\V1\ReportResource;
use App\Models\Report;
use App\Services\Report\ReportService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private ReportService $reportService,
    ) {}

    /**
     * Submit a report. Idempotent on (reporter, target) — second submission
     * returns the existing row rather than creating a duplicate, so the
     * frontend can safely retry without dedupe logic.
     */
    public function store(SubmitReportRequest $request): JsonResponse
    {
        $target = $request->resolveTarget();

        if ($target === null) {
            return response()->json([
                'message' => 'The reported target could not be found.',
                'code' => 'REPORT_TARGET_NOT_FOUND',
            ], Response::HTTP_NOT_FOUND);
        }

        $report = $this->reportService->submit(
            $request->user(),
            $target,
            $request->reason(),
            $request->validated('details'),
        );

        return response()->json([
            'data' => new ReportResource($report->load(['reporter', 'reportable'])),
        ], Response::HTTP_CREATED);
    }

    /**
     * Admin: list reports filtered by status (default: pending).
     */
    public function index(ListReportsRequest $request): JsonResponse
    {
        $status = $request->validated('status', ReportStatus::PENDING->value);
        $perPage = (int) $request->validated('per_page', 15);

        $reports = Report::query()
            ->with(['reporter', 'reviewer', 'reportable'])
            ->where('status', $status)
            ->latest()
            ->paginate($perPage);

        return response()->json(
            ReportResource::collection($reports)->response()->getData(true),
        );
    }

    /**
     * Admin: resolve a pending report. Upheld → reports_against++ on the
     * target user (or listing owner) + recompute. Dismissed → audit row
     * stamped, no reputation effect.
     */
    public function review(ReviewReportRequest $request, Report $report): JsonResponse
    {
        $report = $this->reportService->review(
            $report,
            $request->user(),
            $request->status(),
            $request->validated('notes'),
            $request->freezePublishing(),
        );

        return response()->json([
            'data' => new ReportResource($report->load(['reporter', 'reviewer', 'reportable'])),
            'message' => 'Report resolved.',
        ]);
    }
}
