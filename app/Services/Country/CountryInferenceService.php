<?php

declare(strict_types=1);

namespace App\Services\Country;

use App\Models\Country;
use GeoIp2\Database\Reader;
use Illuminate\Contracts\Foundation\Application;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;
use RuntimeException;
use Throwable;

/**
 * Resolves a Country from any combination of explicit ISO code, phone number,
 * and request IP at registration time.
 *
 * Resolution order (first hit wins):
 *   1. Explicit `country_iso_code` from the client — trusts the user
 *   2. Phone + phone_code parsed via libphonenumber — high confidence
 *   3. Request IP resolved via MaxMind GeoIP2 — country-level, VPN-prone
 *   4. Platform default (CM) — silent fallback so registration never fails
 *
 * The Reader is resolved lazily so a missing .mmdb file degrades gracefully
 * to the next signal instead of throwing — phone-only signups must keep working
 * even before `php artisan geoip:update` has been run on a fresh deploy.
 */
class CountryInferenceService
{
    public function __construct(
        private Application $app,
    ) {}

    /**
     * Run the full inference chain and return both the resolved country and
     * the signal that produced it.
     */
    public function infer(
        ?string $explicitIsoCode,
        ?string $phone,
        ?string $phoneCode,
        ?string $ip,
    ): CountryInferenceResult {
        if (($country = $this->resolveExplicit($explicitIsoCode)) !== null) {
            return new CountryInferenceResult($country, 'explicit');
        }

        if (($country = $this->inferFromPhone($phone, $phoneCode)) !== null) {
            return new CountryInferenceResult($country, 'phone');
        }

        if (($country = $this->inferFromIp($ip)) !== null) {
            return new CountryInferenceResult($country, 'ip');
        }

        $default = Country::where('iso_code', 'CM')->where('is_active', true)->first();

        if (! $default instanceof Country) {
            throw new RuntimeException(
                'Default registration country (CM) is not available — reference data must be seeded.',
            );
        }

        return new CountryInferenceResult($default, 'default');
    }

    /**
     * Parse a phone number using libphonenumber and map its region code to an
     * active Country row. Returns null when the number is unparseable, invalid,
     * or maps to a region we don't operate in.
     */
    public function inferFromPhone(?string $phone, ?string $phoneCode = null): ?Country
    {
        $normalized = $this->normalizePhone($phone, $phoneCode);

        if ($normalized === null) {
            return null;
        }

        try {
            $util = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($normalized, null);
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isValidNumber($parsed)) {
            return null;
        }

        $regionCode = $util->getRegionCodeForNumber($parsed);

        if ($regionCode === null || $regionCode === '') {
            return null;
        }

        return Country::where('iso_code', strtoupper($regionCode))
            ->where('is_active', true)
            ->first();
    }

    /**
     * Look up the request IP in the GeoLite2-Country database and map the
     * returned ISO code to an active Country row.
     */
    public function inferFromIp(?string $ip): ?Country
    {
        if (! is_string($ip) || trim($ip) === '') {
            return null;
        }

        try {
            $reader = $this->app->make(Reader::class);
        } catch (Throwable) {
            return null;
        }

        try {
            $record = $reader->country($ip);
        } catch (Throwable) {
            return null;
        }

        $iso = $record->country->isoCode;

        if ($iso === null || $iso === '') {
            return null;
        }

        return Country::where('iso_code', strtoupper($iso))
            ->where('is_active', true)
            ->first();
    }

    /**
     * Resolve an explicit ISO code from the request to an active Country, or
     * null if it's empty or doesn't match an active country.
     */
    private function resolveExplicit(?string $isoCode): ?Country
    {
        if ($isoCode === null) {
            return null;
        }

        $trimmed = trim($isoCode);

        if ($trimmed === '') {
            return null;
        }

        return Country::where('iso_code', strtoupper($trimmed))
            ->where('is_active', true)
            ->first();
    }

    /**
     * Build a libphonenumber-parseable string from the phone / phone_code pair.
     *
     * Accepts the four shapes we see from the frontend:
     *   - phone = '+237699999999', phone_code = null   → '+237699999999'
     *   - phone = '699999999',     phone_code = '+237' → '+237699999999'
     *   - phone = '699999999',     phone_code = '237'  → '+237699999999'
     *   - phone = '699999999',     phone_code = null   → null (can't infer)
     */
    private function normalizePhone(?string $phone, ?string $phoneCode): ?string
    {
        $phone = trim((string) $phone);
        $phoneCode = trim((string) $phoneCode);

        if ($phone === '') {
            return null;
        }

        // Reject phones with no digits at all — libphonenumber will happily
        // parse "+237not-a-phone" as a bare country code with an empty NSN and
        // hand back the matching region, which is the wrong answer here.
        if (preg_match('/\d/', $phone) !== 1) {
            return null;
        }

        if (str_starts_with($phone, '+')) {
            return $phone;
        }

        if ($phoneCode === '') {
            return null;
        }

        if (! str_starts_with($phoneCode, '+')) {
            $phoneCode = '+'.ltrim($phoneCode, '+');
        }

        return $phoneCode.$phone;
    }
}
