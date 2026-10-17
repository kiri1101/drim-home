<?php

declare(strict_types=1);

use App\Models\MarketActivity;
use App\Models\User;
use Database\Seeders\AmenityCategorySeeder;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Every refusal below runs with the reference data present, so that without
 * the command's own check the seeder would succeed — and the test can only
 * pass because the check refused, not because something further down threw.
 */
beforeEach(function (): void {
    $this->seed([LocationSeeder::class, AmenityCategorySeeder::class, AmenitySeeder::class]);
    // demo:seed builds the photo pool; keep it off the real disk and skip real encoding.
    Storage::fake('public');
    fakeImageProcessor();
});

it('refuses to run in production and writes nothing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('demo:seed', ['--count' => 1])
        ->expectsOutputToContain('must never run in production')
        ->assertExitCode(Command::FAILURE);

    expect(User::query()->count())->toBe(0)
        ->and(MarketActivity::query()->count())->toBe(0);
});

it('rejects a count that is not a positive whole number', function (string $count): void {
    $this->artisan('demo:seed', ['--count' => $count])
        ->expectsOutputToContain('--count must be a whole number of at least 1')
        ->assertExitCode(Command::INVALID);

    expect(User::query()->count())->toBe(0)
        ->and(MarketActivity::query()->count())->toBe(0);
})->with([
    'zero' => '0',
    'negative' => '-5',
    'non-numeric' => 'abc',
    'decimal' => '2.5',
]);

it('seeds the requested number of listings', function (): void {
    $this->artisan('demo:seed', ['--count' => 3])
        ->expectsOutputToContain('Seeded 3 listings.')
        ->expectsOutputToContain('Demo photo pool ready')
        ->assertExitCode(Command::SUCCESS);

    expect(MarketActivity::query()->count())->toBe(3);
});
