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

class CountryInferenceService
{
    public function __construct(
        private Application $app,
    ) {}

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

    private function normalizePhone(?string $phone, ?string $phoneCode): ?string
    {
        $phone = trim((string) $phone);
        $phoneCode = trim((string) $phoneCode);

        if ($phone === '') {
            return null;
        }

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
