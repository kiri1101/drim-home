<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Admin\UserModerationService;

/**
 * Defines the available user roles in the system.
 */
enum UserRole: string
{
    case Renter = 'renter';
    case Agent = 'agent';
    case Admin = 'admin';

    /**
     * The owner. Does everything Admin does, plus manages admin accounts, and is
     * the only audience for the audit log.
     *
     * Never assignable through the API — see {@see UserModerationService}.
     * The only way to hold it is `php artisan superadmin:designate`, which needs
     * shell access to the server.
     */
    case SuperAdmin = 'superadmin';

    /**
     * Get the human-readable label for this role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Renter => 'Renter',
            self::Agent => 'Agent',
            self::Admin => 'Admin',
            self::SuperAdmin => 'Super Admin',
        };
    }
}
