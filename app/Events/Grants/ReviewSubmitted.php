<?php

declare(strict_types=1);

namespace App\Events\Grants;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReviewSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $reviewer,
        public readonly int $reviewerReviewCount,
    ) {}
}
