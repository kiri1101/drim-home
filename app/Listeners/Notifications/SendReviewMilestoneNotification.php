<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\ReviewSubmitted;
use App\Notifications\ReviewMilestoneNotification;
use App\Services\Notification\NotificationDispatcher;

class SendReviewMilestoneNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    /**
     * Only the milestone review earns the reward, so only it warrants a
     * notification. Mirrors the threshold gate in the grant-issuing listener.
     */
    public function handle(ReviewSubmitted $event): void
    {
        if ($event->reviewerReviewCount !== 5) {
            return;
        }

        $this->dispatcher->send(
            $event->reviewer,
            new ReviewMilestoneNotification($event->reviewerReviewCount),
        );
    }
}
