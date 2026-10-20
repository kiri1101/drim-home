<?php

declare(strict_types=1);

namespace App\Services\Review;

use App\Models\Review;
use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TrustScoreService
{
    /**
     * Recompute the trust score for a given user.
     */
    public function recompute(int $userId): TrustScore
    {
        TrustScore::firstOrCreate(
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

        /*
         * Locked, with the counters read from the locked row (#238). The
         * counters move by atomic increments elsewhere, and a recompute that
         * read them first and wrote later could save a score missing an event
         * that landed in between, until the next recompute. Under the lock,
         * recomputes take turns, and a waiting one sees what the last committed.
         * The callers that hold other locks (report, visit) take this one last.
         */
        return DB::transaction(function () use ($userId): TrustScore {
            $trustScore = TrustScore::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();

            $reviewStats = Review::where('agent_id', $userId)
                ->where('is_visible', true)
                ->selectRaw('COUNT(*) as total, AVG(overall_rating) as avg_rating')
                ->first();

            $totalReviews = (int) $reviewStats->total;
            $avgRating = $totalReviews > 0 ? (float) $reviewStats->avg_rating : null;

            $weights = config('trust.weights');
            $score = (float) config('trust.base_score');

            if ($avgRating !== null) {
                $score += ($avgRating - $weights['rating_baseline']) * $weights['avg_rating'];
            }

            $score += $trustScore->disputes_won * $weights['disputes_won'];
            $score += $trustScore->disputes_lost * $weights['disputes_lost'];
            $score += $trustScore->reports_against * $weights['reports_against'];
            $score += $trustScore->no_show_count * $weights['no_show'];

            $score = max((float) config('trust.min_score'), min((float) config('trust.max_score'), $score));

            $trustScore->update([
                'score' => round($score, 2),
                'total_reviews' => $totalReviews,
                'avg_rating' => $avgRating !== null ? round($avgRating, 2) : null,
                'last_computed_at' => now(),
            ]);

            return $trustScore->refresh();
        });
    }

    /**
     * Get the trust score for a user, creating a default one if it doesn't exist.
     */
    public function getScore(User $user): TrustScore
    {
        return TrustScore::firstOrCreate(
            ['user_id' => $user->id],
            [
                'score' => config('trust.base_score'),
                'total_reviews' => 0,
                'disputes_won' => 0,
                'disputes_lost' => 0,
                'reports_against' => 0,
                'no_show_count' => 0,
            ],
        );
    }
}
