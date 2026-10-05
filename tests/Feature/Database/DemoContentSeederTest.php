<?php

declare(strict_types=1);

use App\Models\MarketActivity;
use App\Models\User;
use Database\Seeders\AmenityCategorySeeder;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function seedDemoReferenceData(): void
{
    test()->seed(LocationSeeder::class);
    test()->seed(AmenityCategorySeeder::class);
    test()->seed(AmenitySeeder::class);
}

it('produces identical uuids on repeated runs so fixtures stay diffable', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(20);
    $seeder->run();

    $first = MarketActivity::query()->orderBy('id')->pluck('uuid')->all();

    DB::table('market_activities')->delete();
    DB::table('media')->delete();
    DB::table('properties')->delete();

    $seeder->run();
    $second = MarketActivity::query()->orderBy('id')->pluck('uuid')->all();

    expect($first)->toHaveCount(20)
        ->and($second)->toBe($first);
});

it('skews listings towards a few neighbourhoods rather than spreading them evenly', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(400);
    $seeder->run();

    $perLocation = DB::table('market_activities')
        ->join('properties', 'properties.id', '=', 'market_activities.property_id')
        ->selectRaw('properties.location_id, COUNT(*) as c')
        ->groupBy('properties.location_id')
        ->orderByDesc('c')
        ->pluck('c')
        ->all();

    // The busiest neighbourhood carries far more than an even share would give
    // it. Uniform data would validate a query plan the real catalogue never
    // produces, because selectivity is what drives the planner's choice.
    $evenShare = 400 / count($perLocation);

    expect($perLocation[0])->toBeGreaterThan($evenShare * 2);
});

it('seeds both rent and sale listings', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(100);
    $seeder->run();

    expect(MarketActivity::query()->where('type', 'rent')->count())->toBeGreaterThan(0)
        ->and(MarketActivity::query()->where('type', 'sale')->count())->toBeGreaterThan(0);
});

it('gives every seeded agent the agent role', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(5);
    $seeder->run();

    $agents = User::query()->where('email', 'like', '%@demo.drymhome.test')->get();

    expect($agents)->toHaveCount(25)
        ->and($agents->every(fn (User $agent): bool => $agent->hasRole('agent')))->toBeTrue();
});

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $seeder = new DemoContentSeeder;

    expect(fn () => $seeder->run())->toThrow(RuntimeException::class);
});
