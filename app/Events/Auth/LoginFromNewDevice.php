<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired by {@see AuthService::login()} the first time a user
 * authenticates from a device whose name has no existing token. The deferred D1
 * security signal: Phase 10 turns it into a "new login from a new device"
 * notification.
 */
class LoginFromNewDevice
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $deviceName,
    ) {}
}
