<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * The planner needs real statistics to have a real opinion. Against an empty
 * table every candidate index costs within a rounding error of every other and
 * the winner is decided by cost-model noise — which is how an earlier version of
 * this assertion went red on CI and green locally for no reason that mattered.
 */
function seedFeedRowsForPlanner(): void
{
    $user = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $user->id]);
    $currencyId = Currency::query()->firstWhere('iso_code', 'XAF')?->id;

    /** @var list<int> $countryIds */
    $countryIds = Country::query()->orderBy('id')->limit(4)->pluck('id')->all();

    $rows = [];

    for ($i = 0; $i < 600; $i++) {
        $rows[] = [
            'uuid' => (string) Str::uuid(),
            'property_id' => $property->id,
            'user_id' => $user->id,
            'type' => $i % 5 === 0 ? MarketActivityType::SALE->value : MarketActivityType::RENT->value,
            'price' => 100000 + $i,
            'visit_fee' => 3000,
            'currency_id' => $currencyId,
            'country_id' => $countryIds[$i % count($countryIds)],
            'status' => MarketActivityStatus::ACTIVE->value,
            'available_from' => now()->addDays($i % 90),
            'created_at' => now()->subMinutes($i),
            'updated_at' => now(),
        ];
    }

    DB::table('market_activities')->insert($rows);
    DB::statement('ANALYZE market_activities');
}

it('indexes available_from, which is an allowed sort', function (): void {
    $matching = array_filter(
        indexDefinitionsFor('market_activities'),
        fn (string $definition): bool => str_contains($definition, '(available_from)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('carries no duplicate index on media mediable lookups', function (): void {
    $mediableIndexes = array_filter(
        indexDefinitionsFor('media'),
        fn (string $definition): bool => str_contains($definition, '(mediable_type, mediable_id)')
            && ! str_contains($definition, 'WHERE'),
    );

    // Two identical indexes cost a write on every media insert and buy nothing.
    expect($mediableIndexes)->toHaveCount(1);
});

it('serves the available_from sort from an index without sorting', function (): void {
    seedFeedRowsForPlanner();

    DB::statement('SET LOCAL enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT * FROM market_activities
         WHERE status = 'active'
         ORDER BY available_from DESC
         LIMIT 15"
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->not->toContain('Sort Key');
});
