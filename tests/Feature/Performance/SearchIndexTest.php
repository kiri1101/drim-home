<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function seedListingsForPlanner(): void
{
    $user = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $user->id]);
    $currencyId = Currency::query()->firstWhere('iso_code', 'XAF')?->id;

    $countryIds = Country::query()->orderBy('id')->limit(4)->pluck('id')->all();
    $statuses = [
        MarketActivityStatus::ACTIVE->value,
        MarketActivityStatus::DRAFT->value,
        MarketActivityStatus::ARCHIVED->value,
    ];

    $rows = [];

    for ($i = 0; $i < 600; $i++) {
        $rows[] = [
            'uuid' => (string) Str::uuid(),
            'property_id' => $property->id,
            'user_id' => $user->id,
            'type' => MarketActivityType::RENT->value,
            'price' => 100000,
            'visit_fee' => 3000,
            'currency_id' => $currencyId,
            'country_id' => $countryIds[$i % count($countryIds)],
            'status' => $statuses[$i % count($statuses)],
            'created_at' => now()->subMinutes($i),
            'updated_at' => now(),
        ];
    }

    DB::table('market_activities')->insert($rows);
    DB::statement('ANALYZE market_activities');
}

it('indexes market_activities on country_id, status and created_at in that order', function () {
    $matching = array_filter(
        indexDefinitionsFor('market_activities'),
        fn (string $definition): bool => str_contains($definition, '(country_id, status, created_at)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('serves the geo-fenced browse from the composite index with at most an incremental sort', function () {
    seedListingsForPlanner();

    DB::statement('SET LOCAL enable_seqscan = off');
    DB::statement('SET LOCAL enable_sort = off');

    $countryId = Country::query()->orderBy('id')->value('id');

    DB::enableQueryLog();
    app(ListingService::class)->search([], $countryId);
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    $page = collect($log)->first(
        fn (array $entry): bool => str_starts_with($entry['query'], 'select * from "market_activities"')
            && str_contains($entry['query'], 'limit 15'),
    );

    expect($page)->not->toBeNull();

    $sql = DB::connection()->getQueryGrammar()->substituteBindingsIntoRawSql($page['query'], $page['bindings']);

    expect($sql)->toContain('order by "created_at" desc, "id" desc');

    $plan = collect(DB::select("EXPLAIN {$sql}"))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('market_activities_country_id_status_created_at_index')
        ->and($plan)->not->toContain('Seq Scan');

    if (str_contains($plan, 'Sort Key')) {
        expect($plan)->toContain('Presorted Key: created_at');
    }
});
