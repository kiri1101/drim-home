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

    /**
     * Laravel validation rules for an incoming plan_feature value of this type.
     *
     * INT is floored at -1 rather than 0: -1 is the system-wide "unlimited"
     * sentinel (see PlanSeeder's paid tiers), so it is the smallest value with a
     * meaning. Anything below it would be stored happily and then read by
     * ListingQuotaService as a limit no agent can be under, blocking publishing
     * entirely with nothing to explain why.
     *
     * @return list<string>
     */
    public function validationRule(): array
    {
        return match ($this) {
            self::BOOL => ['boolean'],
            self::INT => ['integer', 'min:-1'],
            self::STRING => ['string', 'max:1000'],
        };
    }

    /**
     * Normalize a validated value to the JSON text stored in `plan_feature.value`.
     *
     * The pivot has always held JSON (PlanSeeder json_encodes on the way in,
     * PlanResource and FeatureGateService json_decode on the way out), so the
     * admin write has to produce the same representation rather than a bare
     * string — otherwise `json_decode` throws on the next read.
     */
    public function serialize(bool|int|string $value): string
    {
        return json_encode(match ($this) {
            self::BOOL => (bool) $value,
            self::INT => (int) $value,
            self::STRING => (string) $value,
        }, JSON_THROW_ON_ERROR);
    }
}
