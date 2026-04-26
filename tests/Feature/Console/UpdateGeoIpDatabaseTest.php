<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->dbPath = storage_path('app/private/geoip_test/GeoLite2-Country.mmdb');
    $this->fixtureDir = storage_path('app/private/geoip_test_fixtures');

    config([
        'geoip.account_id' => '12345',
        'geoip.license_key' => 'test_key',
        'geoip.database_path' => $this->dbPath,
        'geoip.edition_id' => 'GeoLite2-Country',
    ]);

    @mkdir(dirname($this->dbPath), 0755, true);
    @mkdir($this->fixtureDir, 0755, true);
});

afterEach(function () {
    foreach ([dirname($this->dbPath), $this->fixtureDir] as $dir) {
        if (! is_dir($dir)) {
            continue;
        }

        $files = glob($dir.'/*') ?: [];
        foreach ($files as $f) {
            @is_dir($f) ? @rmdir($f) : @unlink($f);
        }
        @rmdir($dir);
    }
});

it('fails with FAILURE exit code when MaxMind credentials are missing', function () {
    config(['geoip.account_id' => '', 'geoip.license_key' => '']);

    $exit = $this->artisan('geoip:update')->run();

    expect($exit)->toBe(1);
});

it('downloads, extracts, and atomically installs the .mmdb', function () {
    $tarballBytes = makeFixtureTarball($this->fixtureDir);

    Http::fake([
        'download.maxmind.com/*' => Http::response($tarballBytes, 200),
    ]);

    $exit = $this->artisan('geoip:update')->run();

    expect($exit)->toBe(0)
        ->and(file_exists($this->dbPath))->toBeTrue()
        ->and(file_get_contents($this->dbPath))->toBe('MMDB-STUB-CONTENT');
});

it('fails cleanly on a non-200 response from MaxMind', function () {
    Http::fake([
        'download.maxmind.com/*' => Http::response('Unauthorized', 401),
    ]);

    $exit = $this->artisan('geoip:update')->run();

    expect($exit)->toBe(1)
        ->and(file_exists($this->dbPath))->toBeFalse();
});

/**
 * Build an in-memory .tar.gz containing a stub .mmdb file, return its raw bytes.
 * Simulates the structure MaxMind ships: GeoLite2-Country_YYYYMMDD/GeoLite2-Country.mmdb.
 */
function makeFixtureTarball(string $workDir): string
{
    $tarPath = $workDir.'/fixture.tar';
    $gzPath = $tarPath.'.gz';

    @unlink($tarPath);
    @unlink($gzPath);

    $phar = new PharData($tarPath);
    $phar->addFromString('GeoLite2-Country_20260426/GeoLite2-Country.mmdb', 'MMDB-STUB-CONTENT');
    $phar->addFromString('GeoLite2-Country_20260426/LICENSE.txt', 'License');
    $phar->compress(Phar::GZ);

    $bytes = file_get_contents($gzPath);
    unset($phar);

    @unlink($tarPath);
    @unlink($gzPath);

    return $bytes;
}
