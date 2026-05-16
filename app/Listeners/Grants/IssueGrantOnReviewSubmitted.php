<?php

declare(strict_types=1);

namespace App\Listeners\Grants;

use App\Events\Grants\ReviewSubmitted;
use App\Services\Subscription\GrantService;

class IssueGrantOnReviewSubmitted
{
    public function __construct(private GrantService $grantService) {}

    public function handle(ReviewSubmitted $event): void
    {
        if ($event->reviewerReviewCount !== 5) {
            return;
        }

        $this->grantService->issueForAction($event->reviewer, 'reviews_count_5');
    }
}
