<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Events\Grants\ReviewSubmitted;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app confirmation that the user hit the review-count milestone and a reward
 * grant was issued. Co-exists with the grant-issuing listener on the same event,
 * which gates on the same threshold so this only fires on the milestone review.
 * Dispatched from a listener on {@see ReviewSubmitted}.
 */
class ReviewMilestoneNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly int $reviewCount) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'review_milestone';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'review_count' => $this->reviewCount,
        ];
    }
}
