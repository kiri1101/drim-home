<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\UserRole;
use App\Events\Grants\IdentityVerified;
use App\Models\User;

class GrantPublishingOnIdentityVerified
{
    public function handle(IdentityVerified $event): void
    {
        $user = $event->user;

        if (! $user->hasRole(UserRole::Agent->value)) {
            return;
        }

        $this->enablePublishing($user);
    }

    private function enablePublishing(User $user): void
    {
        $profile = $user->profile;

        if ($profile === null || $profile->publishing_enabled_at !== null) {
            return;
        }

        $profile->forceFill(['publishing_enabled_at' => now()])->save();
    }
}
