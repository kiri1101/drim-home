<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the available user roles in the system.
 */
enum UserRole: string
{
    case Renter = 'renter';
    case Agent = 'agent';
    case Admin = 'admin';

    /**
     * Get the human-readable label for this role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Renter => 'Renter',
            self::Agent => 'Agent',
            self::Admin => 'Admin',
        };
    }
}
