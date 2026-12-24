<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Renter = 'renter';
    case Agent = 'agent';
    case Admin = 'admin';

    case SuperAdmin = 'superadmin';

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
