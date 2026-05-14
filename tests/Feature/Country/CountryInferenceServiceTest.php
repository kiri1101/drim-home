<?php

declare(strict_types=1);

use App\Models\Country;
use App\Services\Country\CountryInferenceService;
use GeoIp2\Database\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Stub the GeoIp2 Reader so tests don't need a real .mmdb on disk. The Reader
 * binding throws when the file is missing, so we replace the singleton with a
 * Mockery instance that returns whatever ISO code the test asks for.
 */
function stubGeoIpReader(?string $iso): void
{
    if ($iso === null) {
        app()->instance(Reader::class, new class
        {
            public function country(string $ip): mixed
            {
                throw new RuntimeException('GeoIP lookup failed in test');
            }
        });

        return;
    }

    app()->instance(Reader::class, new class($iso)
    {
        public function __construct(private string $iso) {}

        public function country(string $ip): object
        {
            $iso = $this->iso;

            return new class($iso)
            {
                public object $country;

                public function __construct(string $iso)
                {
                    $this->country = new class($iso)
                    {
                        public ?string $isoCode;

                        public function __construct(string $iso)
                        {
                            $this->isoCode = $iso;
                        }
                    };
                }
            };
        }
    });
}

it('returns explicit country when a valid iso code is provided', function () {
    $service = app(CountryInferenceService::class);

    $result = $service->infer('TD', null, null, null);

    expect($result->country->iso_code)->toBe('TD');
    expect($result->source)->toBe('explicit');
    expect($result->requiresConfirmation())->toBeFalse();
});

it('infers country from a national phone number plus country code', function () {
    $service = app(CountryInferenceService::class);

    $result = $service->infer(null, '699999999', '+237', null);

    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('phone');
    expect($result->requiresConfirmation())->toBeFalse();
});

it('infers country from an international-format phone number alone', function () {
    $service = app(CountryInferenceService::class);

    $result = $service->infer(null, '+237699999999', null, null);

    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('phone');
});

it('skips phone inference for an unparseable number', function () {
    $service = app(CountryInferenceService::class);

    expect($service->inferFromPhone('not-a-phone', '+237'))->toBeNull();
    expect($service->inferFromPhone('+', null))->toBeNull();
});

it('skips phone inference when the number maps to an inactive country', function () {
    $service = app(CountryInferenceService::class);

    // US is not in our active CEMAC seed — number is valid but country is inactive.
    expect($service->inferFromPhone('+14155552671', null))->toBeNull();
});

it('falls back to IP inference when phone is unavailable', function () {
    stubGeoIpReader('CM');
    $service = app(CountryInferenceService::class);

    $result = $service->infer(null, null, null, '1.2.3.4');

    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('ip');
    expect($result->requiresConfirmation())->toBeTrue();
});

it('returns null from IP path when the GeoIP reader throws', function () {
    stubGeoIpReader(null);
    $service = app(CountryInferenceService::class);

    expect($service->inferFromIp('1.2.3.4'))->toBeNull();
});

it('falls back to CM default when no signal produces a country', function () {
    stubGeoIpReader(null);
    $service = app(CountryInferenceService::class);

    $result = $service->infer(null, null, null, null);

    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('default');
    expect($result->requiresConfirmation())->toBeFalse();
});

it('prefers explicit country over phone and IP signals', function () {
    stubGeoIpReader('GA');
    $service = app(CountryInferenceService::class);

    $result = $service->infer('TD', '+237699999999', null, '1.2.3.4');

    expect($result->country->iso_code)->toBe('TD');
    expect($result->source)->toBe('explicit');
});

it('prefers phone over IP when both produce a country', function () {
    stubGeoIpReader('GA');
    $service = app(CountryInferenceService::class);

    $result = $service->infer(null, '+237699999999', null, '1.2.3.4');

    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('phone');
});

it('ignores an explicit code that does not match an active country', function () {
    Country::where('iso_code', 'TD')->update(['is_active' => false]);

    $service = app(CountryInferenceService::class);
    $result = $service->infer('TD', '+237699999999', null, null);

    // Explicit was ignored (inactive), phone took over.
    expect($result->country->iso_code)->toBe('CM');
    expect($result->source)->toBe('phone');
});
