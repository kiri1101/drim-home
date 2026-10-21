<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\LocationType;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * The uuid of a live neighbourhood in the reviewed list (#167).
 *
 * Agents pick their areas from that list. A city, a country, a neighbourhood
 * an admin removed, or a uuid nobody issued is refused; a place the list
 * lacks belongs in `zone_proposals` instead.
 */
class NeighbourhoodReference implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Checked first: PostgreSQL rejects a malformed value for a uuid column
        // with an error, not an empty result.
        $exists = is_string($value) && Str::isUuid($value) && Location::query()
            ->where('uuid', $value)
            ->where('type', LocationType::Neighborhood)
            ->exists();

        if (! $exists) {
            $fail('validation.neighbourhood_reference')->translate();
        }
    }
}
