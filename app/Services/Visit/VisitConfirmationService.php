<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\VisitStatus;
use App\Events\Visit\VisitNoShow;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Services\Review\TrustScoreService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9.1 — no-show penalty mechanic.
 *
 * Drives the platform's reputation response to visits that aged past their
 * scheduled time without confirmation. Replaces escrow's role of deciding
 * who "wins" when a visit doesn't go as planned: now the unconfirmed party
 * absorbs a no-show count on their trust score and the visit is marked
 * EXPIRED. Scanning lives in the scheduled command; the policy lives here.
 */
class VisitConfirmationService
{
    /** Rows read per scan iteration. Bounds peak memory on a backlog. */
    private const SCAN_CHUNK_SIZE = 200;

    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    /**
     * Scan SCHEDULED visits whose grace window has closed and apply no-show
     * penalties. Returns the number of visits processed so the calling
     * command can surface a count.
     *
     * Penalty rules:
     *   - Only renter confirmed → agent no-showed.
     *   - Only agent confirmed → renter no-showed.
     *   - Neither confirmed    → renter no-showed (the renter booked the
     *     slot; absent any signal we hold them responsible).
     *   - Both confirmed → handled by the existing confirm() flow, never
     *     reaches this service.
     */
    public function processOverdue(?Carbon $at = null): int
    {
        $at ??= Carbon::now();
        $graceHours = (int) platform_setting('visits.confirmation_grace_hours', 24);
        $cutoff = $at->copy()->subHours($graceHours);

        $processed = 0;

        /*
         * Chunked rather than ->get() (audit MED-3): a backlog — the scheduler
         * paused, or a spike in bookings — would otherwise pull an unbounded
         * result set into memory.
         *
         * chunkById, not chunk: penalize() transitions each row out of
         * SCHEDULED and therefore out of this result set. Offset pagination
         * would skip rows as the set shrinks under it, whereas an id cursor is
         * unaffected.
         */
        Visit::query()
            ->where('status', VisitStatus::SCHEDULED->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $cutoff)
            ->chunkById(self::SCAN_CHUNK_SIZE, function ($visits) use (&$processed): void {
                foreach ($visits as $visit) {
                    $this->penalize($visit);
                    $processed++;
                }
            });

        return $processed;
    }

    /**
     * Apply the no-show penalty + state transition for a single visit. Public
     * so future flows (e.g. an admin "force-expire" action) can reuse it.
     */
    public function penalize(Visit $visit): void
    {
        $offender = DB::transaction(function () use ($visit): ?User {
            /** @var Visit $locked */
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->first();

            // Defend against double-processing inside concurrent command runs.
            if ($locked->status !== VisitStatus::SCHEDULED) {
                return null;
            }

            $offenderId = $this->resolveOffender($locked);

            // Ensure the trust_scores row exists (new users may not have
            // hit the recompute pipeline yet) before incrementing.
            TrustScore::query()->firstOrCreate(
                ['user_id' => $offenderId],
                [
                    'score' => config('trust.base_score'),
                    'total_reviews' => 0,
                    'disputes_won' => 0,
                    'disputes_lost' => 0,
                    'reports_against' => 0,
                    'no_show_count' => 0,
                ],
            );

            TrustScore::query()
                ->where('user_id', $offenderId)
                ->increment('no_show_count');

            $locked->update(['status' => VisitStatus::EXPIRED]);

            $this->trustScoreService->recompute($offenderId);

            return User::query()->whereKey($offenderId)->first();
        }, attempts: 3);

        /*
         * Dispatched after the transaction commits, not inside it (audit
         * MED-3). The listener writes a notification row synchronously by
         * design (see the Phase 10 entry in devLog), so firing it while the
         * lockForUpdate was still held meant the visit row stayed locked for
         * the duration of that write — and would stay locked for the duration
         * of any slower listener added later.
         *
         * Null offender means the row was already processed by a concurrent
         * run and the transaction short-circuited; nothing to announce.
         */
        if ($offender !== null) {
            VisitNoShow::dispatch($visit->refresh(), $offender);
        }
    }

    /**
     * Returns the user id of the party who failed to show. See class docblock
     * for the rule table.
     */
    private function resolveOffender(Visit $visit): int
    {
        $renterConfirmed = $visit->renter_confirmed_at !== null;
        $agentConfirmed = $visit->agent_confirmed_at !== null;

        if ($renterConfirmed && ! $agentConfirmed) {
            return $visit->agent_id;
        }

        if ($agentConfirmed && ! $renterConfirmed) {
            return $visit->renter_id;
        }

        // Neither confirmed — the renter booked it, the renter holds the bag.
        return $visit->renter_id;
    }
}
