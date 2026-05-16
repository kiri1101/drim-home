<?php

declare(strict_types=1);

namespace App\Events\Grants;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a user submits a review. The `reviews_count_5` action-earned
 * trigger checks the submitter's running review count and grants once they
 * reach the configured threshold.
 */
class ReviewSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $reviewer,
        public readonly int $reviewerReviewCount,
    ) {}
}
