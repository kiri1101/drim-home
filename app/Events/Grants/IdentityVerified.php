<?php

declare(strict_types=1);

namespace App\Events\Grants;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a user's identity verification is approved. Drives the
 * `identity_verified` action-earned grant trigger.
 */
class IdentityVerified
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly User $user) {}
}
