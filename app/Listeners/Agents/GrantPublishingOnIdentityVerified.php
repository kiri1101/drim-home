<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\UserRole;
use App\Events\Grants\IdentityVerified;
use App\Models\User;

/**
 * Clears an agent to publish once an admin approves their identity.
 *
 * Hung off the existing `IdentityVerified` event rather than called from
 * `VerificationService::approve()` directly, which is the convention every other
 * consequence of approval already follows (grant issuance, the in-app
 * notification). The approval path stays unaware of what it triggers, so future
 * consequences can be added without touching it.
 *
 * Scoped to the agent role deliberately. Renters verify their identity too — it
 * is what gates booking a visit — and most verifications on the platform will be
 * theirs. Granting publishing rights to every verified user would hand the
 * capability to exactly the people it was built to keep it from.
 */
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

    /**
     * Idempotent: re-approving an already-cleared agent must not move the
     * timestamp, which is the record of when clearance was first given.
     *
     * forceFill because `publishing_enabled_at` is not mass-assignable — it gates
     * a capability, so it follows the SEC-11 rule and is written only by the code
     * authorised to grant it.
     */
    private function enablePublishing(User $user): void
    {
        $profile = $user->profile;

        if ($profile === null || $profile->publishing_enabled_at !== null) {
            return;
        }

        $profile->forceFill(['publishing_enabled_at' => now()])->save();
    }
}
