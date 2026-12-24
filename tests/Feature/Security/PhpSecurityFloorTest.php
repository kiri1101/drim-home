<?php

declare(strict_types=1);

use App\Services\Security\PhpSecurityFloor;

function runningPhp(string $version): void
{
    app()->instance(PhpSecurityFloor::class, new PhpSecurityFloor($version));
}

it('fails on a php build without the latest security fixes', function (string $version, string $fixed): void {
    runningPhp($version);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain("[FAIL] PHP {$version} lacks the fixes for the PHP security releases of 17 December 2026: upgrade to {$fixed} or later")
        ->assertFailed();
})->with([
    'the last 8.4 before the fix' => ['8.4.28', '8.4.29'],
    'the php2shell fix of October 2026' => ['8.4.27', '8.4.29'],
    'the last 8.3 before the fix' => ['8.3.37', '8.3.38'],
    'the last 8.5 before the fix' => ['8.5.13', '8.5.14'],
    'a release candidate of the fixed 8.4, which may predate the fix' => ['8.4.29RC1', '8.4.29'],
    'a distribution build of a vulnerable 8.4' => ['8.4.28-1+ubuntu24.04.1+deb.sury.org+1', '8.4.29'],
]);

it('passes the php check on a build with the fixes', function (string $version): void {
    runningPhp($version);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain("[PASS] PHP {$version} has the security fixes this guard knows of.");
})->with([
    'the fixed 8.4' => '8.4.29',
    'a later 8.4' => '8.4.30',
    'the fixed 8.3' => '8.3.38',
    'the fixed 8.5' => '8.5.14',
    'a distribution build of the fixed 8.4' => '8.4.29-1+ubuntu24.04.1+deb.sury.org+1',
]);

it('fails on a php version it knows no fixed release for', function (string $version): void {
    runningPhp($version);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain("[FAIL] PHP {$version} is not a version this guard knows the fixed release of.")
        ->assertFailed();
})->with([
    'a newer minor version' => '8.6.0',
    'an older one' => '8.2.35',
    'not a version at all' => 'unknown',
]);

it('checks the php that runs the command', function (): void {
    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('PHP '.PHP_VERSION.' ');
});

it('keeps composer\'s php floor at or above the guard\'s fixed 8.4 release', function (): void {
    $constraint = json_decode((string) file_get_contents(base_path('composer.json')), true)['require']['php'];
    $floor = PhpSecurityFloor::FIXED_RELEASES['8.4'];

    expect($constraint)->toMatch('/^\^\d+\.\d+\.\d+$/')
        ->and(version_compare(ltrim($constraint, '^'), $floor, '>='))
        ->toBeTrue("composer.json requires php {$constraint}, below the guard's fixed 8.4 release {$floor}.");
});
