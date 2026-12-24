<?php

declare(strict_types=1);

namespace App\Enums;

enum SettingValueType: string
{
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Float = 'float';
    case String = 'string';

    public function label(): string
    {
        return match ($this) {
            self::Integer => 'Integer',
            self::Boolean => 'Boolean',
            self::Float => 'Float',
            self::String => 'String',
        };
    }

    public function validationRule(): string
    {
        return match ($this) {
            self::Integer => 'integer',
            self::Boolean => 'boolean',
            self::Float => 'numeric',
            self::String => 'string',
        };
    }

    public function serialize(int|float|bool|string $value): string
    {
        return match ($this) {
            self::Boolean => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    public function cast(string $value): int|float|bool|string
    {
        return match ($this) {
            self::Integer => (int) $value,
            self::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            self::Float => (float) $value,
            self::String => $value,
        };
    }
}
