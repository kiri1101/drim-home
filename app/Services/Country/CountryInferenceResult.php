<?php

declare(strict_types=1);

namespace App\Services\Country;

use App\Models\Country;

/**
 * Outcome of a country inference attempt.
 *
 * `source` records which signal produced the answer:
 *   - 'explicit' — client passed a valid country_iso_code
 *   - 'phone'    — parsed from phone + phone_code via libphonenumber
 *   - 'ip'       — resolved from request IP via MaxMind GeoIP2
 *   - 'default'  — none of the above worked; fell back to the platform default (CM)
 *
 * Only the 'ip' source warrants a UI confirmation step. Explicit and phone-derived
 * answers are high-confidence; the 'default' fallback is intentionally silent and
 * should be invisible to the user (they'll see CM pre-selected and can change it).
 */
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
