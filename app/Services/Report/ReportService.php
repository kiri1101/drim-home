<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Events\Reports\ReportResolved;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\TrustScore;
use App\Models\User;
use App\Services\Review\TrustScoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 9.3 — User-submitted reports.
 *
 * Submission is idempotent on (reporter, target) — the same user reporting
 * the same target twice returns the existing row rather than creating a
 * duplicate. Admin review either upholds (reputation penalty on the target)
 * or dismisses (no-op for now; chronic spam reporters can be addressed via
 * the existing admin role-strip path).
 */
class ReportService
{
    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    /**
     * Submit a new report. Idempotent on (reporter_id, reportable_*).
     *
     * Self-reports are blocked at the service layer — a user can't report
     * themselves or their own listings.
     */
    public function submit(User $reporter, Model $target, ReportReason $reason, ?string $details = null): Report
    {
        $this->assertTargetable($reporter, $target);

        $existing = $this->existingReport($reporter, $target);

        if ($existing !== null) {
            return $existing;
        }

        // The existence check above is the fast path; the (reporter, target)
        // unique constraint is the race backstop. A concurrent double-submit
        // loses the insert and returns the existing row rather than surfacing a
        // 500 to the client (the documented safe-retry contract).
        try {
            return Report::create([
                'reporter_id' => $reporter->id,
                'reportable_type' => $target::class,
                'reportable_id' => $target->getKey(),
                'reason' => $reason,
                'details' => $details,
                'status' => ReportStatus::PENDING,
            ]);
        } catch (UniqueConstraintViolationException) {
            /** @var Report */
            return $this->existingReport($reporter, $target);
        }
    }

    /**
     * The existing report by this reporter against this target, if any.
     */
    private function existingReport(User $reporter, Model $target): ?Report
    {
        return Report::query()
            ->where('reporter_id', $reporter->id)
            ->where('reportable_type', $target::class)
            ->where('reportable_id', $target->getKey())
            ->first();
    }

    /**
     * Admin reviews a pending report. Upheld → reports_against++ on the
     * target user (or listing owner) + trust recompute. Dismissed → audit
     * row updated, no reputation effect.
     */
    public function review(Report $report, User $admin, ReportStatus $outcome, ?string $notes = null): Report
    {
        if (! in_array($outcome, [ReportStatus::UPHELD, ReportStatus::DISMISSED], true)) {
            throw new BusinessRuleException("Cannot resolve a report to {$outcome->value} — only upheld or dismissed are accepted.", 'INVALID_REPORT_OUTCOME');
        }

        if ($report->status !== ReportStatus::PENDING) {
            throw new BusinessRuleException('Only pending reports can be reviewed.', 'REPORT_NOT_PENDING');
        }

        return DB::transaction(function () use ($report, $admin, $outcome, $notes): Report {
            /** @var Report $locked */
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->first();

            if ($locked->status !== ReportStatus::PENDING) {
                throw new BusinessRuleException('Only pending reports can be reviewed.', 'REPORT_NOT_PENDING');
            }

            if ($outcome === ReportStatus::UPHELD) {
                $targetUserId = $this->resolveTargetUserId($locked);
                $this->penalize($targetUserId);
                $this->trustScoreService->recompute($targetUserId);
            }

            $locked->update([
                'status' => $outcome,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'resolution_notes' => $notes,
            ]);

            ReportResolved::dispatch($locked->refresh(), $admin);

            return $locked->fresh();
        }, attempts: 3);
    }

    private function assertTargetable(User $reporter, Model $target): void
    {
        if ($target instanceof User && $target->id === $reporter->id) {
            throw new BusinessRuleException('You cannot report yourself.', 'CANNOT_REPORT_SELF');
        }

        if ($target instanceof MarketActivity && $target->user_id === $reporter->id) {
            throw new BusinessRuleException('You cannot report your own listing.', 'CANNOT_REPORT_OWN_LISTING');
        }
    }

    /**
     * Map a polymorphic target to the user whose reputation absorbs the
     * penalty. Users → themselves; listings → their owner.
     */
    private function resolveTargetUserId(Report $report): int
    {
        if ($report->reportable_type === User::class) {
            return (int) $report->reportable_id;
        }

        if ($report->reportable_type === MarketActivity::class) {
            $listing = MarketActivity::query()->whereKey($report->reportable_id)->firstOrFail();

            return $listing->user_id;
        }

        throw new RuntimeException("Unsupported reportable type {$report->reportable_type}.");
    }

    private function penalize(int $userId): void
    {
        TrustScore::query()->firstOrCreate(
            ['user_id' => $userId],
            [
                'score' => config('trust.base_score'),
                'total_reviews' => 0,
                'disputes_won' => 0,
                'disputes_lost' => 0,
                'reports_against' => 0,
                'no_show_count' => 0,
            ],
        );

        TrustScore::query()->where('user_id', $userId)->increment('reports_against');
    }
}
