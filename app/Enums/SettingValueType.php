<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\PlatformSetting;

/**
 * The storage/cast contract for a {@see PlatformSetting}. Values
 * live in a single text column; this enum knows how to validate incoming input,
 * serialize it to text for storage, and cast it back to its native PHP type on
 * read. Only `Integer` is used at launch; the rest are headroom for future
 * tunables.
 */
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

    /**
     * Laravel validation rule for an incoming override value of this type.
     */
    public function validationRule(): string
    {
        return match ($this) {
            self::Integer => 'integer',
            self::Boolean => 'boolean',
            self::Float => 'numeric',
            self::String => 'string',
        };
    }

    /**
     * Normalize a validated value to its text representation for storage.
     */
    public function serialize(int|float|bool|string $value): string
    {
        return match ($this) {
            self::Boolean => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /**
     * Cast a stored text value back to its native PHP type.
     */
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
