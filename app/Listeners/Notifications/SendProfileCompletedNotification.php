<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\ProfileCompleted;
use App\Notifications\ProfileCompletedNotification;

class SendProfileCompletedNotification
{
    public function handle(ProfileCompleted $event): void
    {
        $event->user->notify(new ProfileCompletedNotification);
    }
}
