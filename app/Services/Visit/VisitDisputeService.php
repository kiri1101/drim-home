<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\DisputeOutcome;
use App\Enums\VisitStatus;
use App\Events\Visit\DisputeResolved;
use App\Exceptions\BusinessRuleException;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDisputeResolution;
use App\Services\Review\TrustScoreService;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9.2 — Admin dispute resolution.
 *
 * Resolves a DISPUTED visit into a final state. Reputation effects are
 * symmetric: upheld punishes the agent, dismissed punishes the renter
 * for raising a false dispute. Audit row in `visit_dispute_resolutions`
 * is the single source of truth on who decided and when; the unique
 * constraint on `visit_id` enforces "one resolution per visit, ever".
 */
class VisitDisputeService
{
    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    public function resolve(Visit $visit, User $admin, DisputeOutcome $outcome, ?string $notes = null): Visit
    {
        if ($visit->status !== VisitStatus::DISPUTED) {
            throw new BusinessRuleException('Only DISPUTED visits can be resolved.', 'VISIT_NOT_DISPUTED');
        }

        return DB::transaction(function () use ($visit, $admin, $outcome, $notes): Visit {
            /** @var Visit $locked */
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->first();

            if ($locked->status !== VisitStatus::DISPUTED) {
                throw new BusinessRuleException('Only DISPUTED visits can be resolved.', 'VISIT_NOT_DISPUTED');
            }

            $affectedUserId = $this->applyReputationPenalty($locked, $outcome);

            VisitDisputeResolution::create([
                'visit_id' => $locked->id,
                'admin_id' => $admin->id,
                'outcome' => $outcome,
                'notes' => $notes,
                'resolved_at' => now(),
            ]);

            $locked->update([
                'status' => match ($outcome) {
                    DisputeOutcome::UPHELD => VisitStatus::CANCELLED,
                    DisputeOutcome::DISMISSED => VisitStatus::COMPLETED,
                },
            ]);

            $this->trustScoreService->recompute($affectedUserId);

            DisputeResolved::dispatch($locked->refresh(), $outcome, $admin);

            return $locked->fresh([
                'marketActivity',
                'renter',
                'agent',
            ]);
        }, attempts: 3);
    }

    /**
     * Apply the reputation penalty for the given outcome. Returns the user id
     * whose trust score was touched so the caller can trigger a recompute.
     *
     * Upheld dispute → agent.disputes_lost++ (the renter "won" — they raised
     * a legitimate concern). Dismissed dispute → renter.reports_against++
     * (the renter raised a false claim — same penalty as a third-party report).
     */
    private function applyReputationPenalty(Visit $visit, DisputeOutcome $outcome): int
    {
        $userId = match ($outcome) {
            DisputeOutcome::UPHELD => $visit->agent_id,
            DisputeOutcome::DISMISSED => $visit->renter_id,
        };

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

        $column = match ($outcome) {
            DisputeOutcome::UPHELD => 'disputes_lost',
            DisputeOutcome::DISMISSED => 'reports_against',
        };

        TrustScore::query()->where('user_id', $userId)->increment($column);

        return $userId;
    }
}
