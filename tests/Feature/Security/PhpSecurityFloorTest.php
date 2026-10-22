<?php

declare(strict_types=1);

use App\Services\Security\PhpSecurityFloor;

/*
 * php2shell (#248): CVE-2026-109618 and CVE-2026-109619 let anyone run code on
 * a PHP server without signing in. Only PHP 8.5.12, 8.4.27, 8.3.36 and later
 * fix them, so the deploy guard refuses an older build of each minor version.
 * The command exits non-zero in this suite whatever happens (Scramble is
 * installed), so each test pins its own line, and runs as the PHP it names
 * rather than whichever one runs the suite.
 */

function runningPhp(string $version): void
{
    app()->instance(PhpSecurityFloor::class, new PhpSecurityFloor($version));
}

it('fails on a php build without the php2shell fixes', function (string $version, string $fixed): void {
    runningPhp($version);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain("[FAIL] PHP {$version} lacks the fixes for CVE-2026-109618 and CVE-2026-109619 (unauthenticated remote code execution): upgrade to {$fixed} or later")
        ->assertFailed();
})->with([
    'the last 8.4 before the fix' => ['8.4.26', '8.4.27'],
    'the dev PC on 2026-10-22' => ['8.4.19', '8.4.27'],
    'the last 8.3 before the fix' => ['8.3.35', '8.3.36'],
    'the last 8.5 before the fix' => ['8.5.11', '8.5.12'],
    'a release candidate of the fixed 8.4, which may predate the fix' => ['8.4.27RC1', '8.4.27'],
    'a distribution build of a vulnerable 8.4' => ['8.4.26-1+ubuntu24.04.1+deb.sury.org+1', '8.4.27'],
]);

it('passes the php check on a build with the fixes', function (string $version): void {
    runningPhp($version);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain("[PASS] PHP {$version} has the security fixes this guard knows of.");
})->with([
    'the fixed 8.4' => '8.4.27',
    'a later 8.4' => '8.4.30',
    'the fixed 8.3' => '8.3.36',
    'the fixed 8.5' => '8.5.12',
    'a distribution build of the fixed 8.4' => '8.4.27-1+ubuntu24.04.1+deb.sury.org+1',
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

/*
 * composer.json's floor is the first line of defence: Composer refuses to
 * install, and the autoloader refuses to run, on an older PHP, on every
 * machine. It must never fall behind the guard's fixed 8.4 release, so the
 * next PHP security release raises both.
 */
it('keeps composer\'s php floor at or above the guard\'s fixed 8.4 release', function (): void {
    $constraint = json_decode((string) file_get_contents(base_path('composer.json')), true)['require']['php'];
    $floor = PhpSecurityFloor::FIXED_RELEASES['8.4'];

    expect($constraint)->toMatch('/^\^\d+\.\d+\.\d+$/')
        ->and(version_compare(ltrim($constraint, '^'), $floor, '>='))
        ->toBeTrue("composer.json requires php {$constraint}, below the guard's fixed 8.4 release {$floor}.");
});
