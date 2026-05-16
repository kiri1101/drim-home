<?php

declare(strict_types=1);

namespace App\Enums;

enum FeatureValueType: string
{
    case BOOL = 'bool';
    case INT = 'int';
    case STRING = 'string';

    public function label(): string
    {
        return match ($this) {
            self::BOOL => 'Boolean',
            self::INT => 'Integer',
            self::STRING => 'String',
        };
    }
}
