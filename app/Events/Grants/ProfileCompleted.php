<?php

declare(strict_types=1);

namespace App\Events\Grants;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a user's profile crosses the "completed" threshold (bio, avatar,
 * and business_phone all present). Drives the `profile_completed`
 * action-earned grant trigger.
 */
class ProfileCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly User $user) {}
}
