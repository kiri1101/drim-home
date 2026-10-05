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

/**
 * Everything a fixture would capture, ordered by uuid so row order cannot hide a diff.
 *
 * @return array<int, array<string, mixed>>
 */
function demoContentProjection(): array
{
    return DB::table('market_activities')
        ->join('properties', 'properties.id', '=', 'market_activities.property_id')
        ->orderBy('market_activities.uuid')
        ->get([
            'market_activities.uuid',
            'properties.uuid as property_uuid',
            'properties.title',
            'properties.description',
            'properties.size',
            'properties.created_at as property_created_at',
            'market_activities.available_from',
            'market_activities.created_at',
            'market_activities.price',
        ])
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

it('reproduces uuids, faker content and dates exactly on repeated runs', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(20);
    $seeder->run();

    $first = demoContentProjection();

    // Anchored to the seeder's frozen clock, not the real one: faker's own 'now'
    // ignores Carbon, so this fails the moment available_from is left to faker.
    $availableFrom = collect($first)->pluck('available_from')->map(fn (mixed $date): string => substr((string) $date, 0, 10));

    expect($availableFrom->min())->toBe('2026-10-06')
        ->and($availableFrom->max())->toBeLessThanOrEqual('2027-01-03');

    // A later day must not move anything: faker's own 'now' is the real clock.
    $this->travelTo(now()->addDays(40));

    DB::table('market_activities')->delete();
    DB::table('media')->delete();
    DB::table('properties')->delete();

    $seeder->run();
    $second = demoContentProjection();

    expect($first)->toHaveCount(20)
        ->and($second)->toBe($first);
});

it('keeps the first listings identical when the count changes', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(10);
    $seeder->run();

    $small = demoContentProjection();

    DB::table('market_activities')->delete();
    DB::table('media')->delete();
    DB::table('properties')->delete();

    $seeder->setCount(30);
    $seeder->run();

    $large = collect(demoContentProjection())->keyBy('uuid');

    foreach ($small as $row) {
        expect($large[$row['uuid']])->toBe($row);
    }
});

it('refuses to layer onto an existing demo catalogue and leaves it untouched', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(5);
    $seeder->run();

    expect(fn () => $seeder->run())->toThrow(RuntimeException::class, 'Demo catalogue already present');
    expect(MarketActivity::query()->count())->toBe(5);
});

it('attaches listings to neighbourhoods only, never the city', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(60);
    $seeder->run();

    $nonNeighbourhood = DB::table('properties')
        ->join('locations', 'locations.id', '=', 'properties.location_id')
        ->where('locations.type', '!=', 'neighborhood')
        ->count();

    expect($nonNeighbourhood)->toBe(0);
});

it('skews listings towards a few neighbourhoods rather than spreading them evenly', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(400);
    $seeder->run();

    $perLocation = DB::table('properties')
        ->selectRaw('location_id, COUNT(*) as c')
        ->groupBy('location_id')
        ->orderByDesc('c')
        ->pluck('c')
        ->map(fn (mixed $count): int => (int) $count)
        ->all();

    // Uniform data would validate a query plan the real catalogue never
    // produces, because selectivity is what drives the planner's choice.
    $topFourShare = array_sum(array_slice($perLocation, 0, 4)) / 400;

    expect($topFourShare)->toBeGreaterThanOrEqual(0.5);
});

it('spreads sale listings across agents and away from recency', function (): void {
    seedDemoReferenceData();

    $seeder = new DemoContentSeeder;
    $seeder->setCount(400);
    $seeder->run();

    $agentsWithSales = MarketActivity::query()->where('type', 'sale')->distinct()->count('user_id');

    $hotInOldestHalf = DB::table('market_activities')
        ->join('properties', 'properties.id', '=', 'market_activities.property_id')
        ->orderBy('market_activities.created_at')
        ->limit(200)
        ->pluck('properties.location_id')
        ->countBy()
        ->sortDesc()
        ->first();

    expect($agentsWithSales)->toBeGreaterThan(20)
        ->and($hotInOldestHalf)->toBeGreaterThan(30);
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
