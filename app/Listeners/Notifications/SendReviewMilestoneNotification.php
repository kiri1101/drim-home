<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\ReviewSubmitted;
use App\Notifications\ReviewMilestoneNotification;
use App\Services\Notification\NotificationDispatcher;

class SendReviewMilestoneNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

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
