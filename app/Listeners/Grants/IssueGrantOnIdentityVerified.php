<?php

declare(strict_types=1);

namespace App\Listeners\Grants;

use App\Events\Grants\IdentityVerified;
use App\Services\Subscription\GrantService;

class IssueGrantOnIdentityVerified
{
    public function __construct(private GrantService $grantService) {}

    public function handle(IdentityVerified $event): void
    {
        $this->grantService->issueForAction($event->user, 'identity_verified');
    }
}
