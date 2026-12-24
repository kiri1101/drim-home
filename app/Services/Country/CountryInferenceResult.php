<?php

declare(strict_types=1);

namespace App\Services\Country;

use App\Models\Country;

final readonly class CountryInferenceResult
{
    public function __construct(
        public Country $country,
        public string $source,
    ) {}

    public function requiresConfirmation(): bool
    {
        return $this->source === 'ip';
    }
}
