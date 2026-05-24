<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Events\Grants\IdentityVerified;
use App\Notifications\IdentityVerifiedNotification;

class SendIdentityVerifiedNotification
{
    public function handle(IdentityVerified $event): void
    {
        $event->user->notify(new IdentityVerifiedNotification);
    }
}
