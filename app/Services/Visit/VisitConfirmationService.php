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

class VisitConfirmationService
{
    private const SCAN_CHUNK_SIZE = 200;

    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    public function processOverdue(?Carbon $at = null): int
    {
        $at ??= Carbon::now();
        $graceHours = (int) platform_setting('visits.confirmation_grace_hours', 24);
        $cutoff = $at->copy()->subHours($graceHours);

        $processed = 0;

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

    public function expireUnanswered(?Carbon $at = null): int
    {
        return Visit::query()
            ->where('status', VisitStatus::PENDING->value)
            ->where('scheduled_at', '<=', $at ?? Carbon::now())
            ->update(['status' => VisitStatus::EXPIRED->value]);
    }

    public function penalize(Visit $visit): void
    {
        $offender = DB::transaction(function () use ($visit): ?User {
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->first();

            if ($locked->status !== VisitStatus::SCHEDULED) {
                return null;
            }

            $offenderId = $this->resolveOffender($locked);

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

        if ($offender !== null) {
            VisitNoShow::dispatch($visit->refresh(), $offender);
        }
    }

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

        return $visit->renter_id;
    }
}
