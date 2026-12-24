<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\LocationType;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class NeighbourhoodReference implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $exists = is_string($value) && Str::isUuid($value) && Location::query()
            ->where('uuid', $value)
            ->where('type', LocationType::Neighborhood)
            ->exists();

        if (! $exists) {
            $fail('validation.neighbourhood_reference')->translate();
        }
    }
}
