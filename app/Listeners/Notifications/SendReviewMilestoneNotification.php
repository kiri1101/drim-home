<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\ReviewSubmitted;
use App\Notifications\ReviewMilestoneNotification;

class SendReviewMilestoneNotification
{
    /**
     * Only the milestone review earns the reward, so only it warrants a
     * notification. Mirrors the threshold gate in the grant-issuing listener.
     */
    public function handle(ReviewSubmitted $event): void
    {
        if ($event->reviewerReviewCount !== 5) {
            return;
        }

        $event->reviewer->notify(
            new ReviewMilestoneNotification($event->reviewerReviewCount),
        );
    }
}
