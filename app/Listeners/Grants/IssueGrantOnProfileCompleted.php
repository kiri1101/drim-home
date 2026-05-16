<?php

declare(strict_types=1);

namespace App\Listeners\Grants;

use App\Events\Grants\ProfileCompleted;
use App\Services\Subscription\GrantService;

class IssueGrantOnProfileCompleted
{
    public function __construct(private GrantService $grantService) {}

    public function handle(ProfileCompleted $event): void
    {
        $this->grantService->issueForAction($event->user, 'profile_completed');
    }
}
