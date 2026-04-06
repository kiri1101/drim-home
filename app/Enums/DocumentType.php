<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentType: string
{
    case CNI = 'cni';
    case PASSPORT = 'passport';

    public function label(): string
    {
        return match ($this) {
            self::CNI => 'National ID Card (CNI)',
            self::PASSPORT => 'Passport',
        };
    }
}
