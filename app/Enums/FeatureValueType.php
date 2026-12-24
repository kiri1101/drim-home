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

    public function validationRule(): array
    {
        return match ($this) {
            self::BOOL => ['boolean'],
            self::INT => ['integer', 'min:-1'],
            self::STRING => ['string', 'max:1000'],
        };
    }

    public function serialize(bool|int|string $value): string
    {
        return json_encode(match ($this) {
            self::BOOL => (bool) $value,
            self::INT => (int) $value,
            self::STRING => (string) $value,
        }, JSON_THROW_ON_ERROR);
    }
}
