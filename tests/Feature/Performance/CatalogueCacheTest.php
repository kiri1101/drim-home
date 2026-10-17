<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\MarketActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
 * The public catalogue is cached in Laravel (Phase C1, spec §2). These tests
 * count queries rather than time requests: a count is the same on every
 * machine, while a timing on a CI runner is noise.
 *
 * They run on Redis, the store production uses. The array store keeps PHP
 * objects in memory, so a payload that is not a plain array would pass there
 * and break in production (serializable_classes=false).
 */

beforeEach(function (): void {
    config(['cache.default' => 'redis']);
    Cache::flush();
});

/**
 * Every SQL statement a request runs.
 *
 * @return list<string>
 */
function sqlDuring(Closure $request): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return array_values($queries);
}

/**
 * The statements that read the catalogue's own tables. Validation's indexed
 * existence checks on locations, property types and amenities still run on a
 * cache hit, so they are left out.
 *
 * @param  list<string>  $queries
 * @return list<string>
 */
function catalogueReads(array $queries): array
{
    return array_values(array_filter(
        $queries,
        static fn (string $sql): bool => (bool) preg_match('/"(market_activities|properties|media)"/', $sql),
    ));
}

it('serves a repeated feed, map, tree and reference list without a single query', function (string $url): void {
    MarketActivity::factory()->active()->count(3)->create();
    Amenity::factory()->create();

    $first = $this->getJson($url)->assertOk()->json();

    expect(sqlDuring(fn () => $this->getJson($url)->assertOk()->assertExactJson($first)))->toBe([]);
})->with([
    'feed' => '/api/v1/listings?type=rent',
    'map' => '/api/v1/listings/map?type=rent',
    'tree' => '/api/v1/locations/tree',
    'property types' => '/api/v1/property-types',
    'amenities' => '/api/v1/amenities',
]);

it('serves a repeated listing with only its route-binding query', function (): void {
    $listing = MarketActivity::factory()->active()->create();
    $url = "/api/v1/listings/{$listing->uuid}";

    $first = $this->getJson($url)->assertOk()->json();
    $queries = sqlDuring(fn () => $this->getJson($url)->assertOk()->assertExactJson($first));

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toContain('"market_activities"');
});

it('answers 404 at once for a cached listing that leaves the market', function (): void {
    $listing = MarketActivity::factory()->active()->create();
    $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    // Raw, so no model event empties the cache: only the binding can notice.
    DB::table('market_activities')->where('id', $listing->id)->update(['status' => MarketActivityStatus::ARCHIVED->value]);

    $this->getJson("/api/v1/listings/{$listing->uuid}")->assertNotFound();
});

it('keeps each fenced country apart', function (): void {
    $gabon = Country::where('iso_code', 'GA')->firstOrFail();
    $inCameroon = MarketActivity::factory()->active()->create();
    $inGabon = MarketActivity::factory()->active()->inCountry($gabon)->create();

    $cameroonian = User::factory()->create();
    $gabonese = User::factory()->create();
    $gabonese->profile->forceFill(['country_id' => $gabon->id])->save();

    $idsSeenBy = function (User $user): array {
        Sanctum::actingAs($user);

        return array_column($this->getJson('/api/v1/listings')->assertOk()->json('data'), 'id');
    };

    expect($idsSeenBy($cameroonian))->toBe([$inCameroon->uuid])
        ->and($idsSeenBy($gabonese))->toBe([$inGabon->uuid]);
});

it('shares one entry between the spellings of one search', function (): void {
    [$pool, $parking] = Amenity::factory()->count(2)->create()->all();
    MarketActivity::factory()->active()->create();

    $this->getJson("/api/v1/listings?type=rent&amenity_ids[]={$pool->uuid}&amenity_ids[]={$parking->uuid}")->assertOk();

    foreach ([
        "/api/v1/listings?amenity_ids[]={$parking->uuid}&amenity_ids[]={$pool->uuid}&type=rent",
        "/api/v1/listings?type=rent&amenity_ids[]={$pool->uuid}&amenity_ids[]={$parking->uuid}&page=1",
        "/api/v1/listings?type=rent&amenity_ids[]={$pool->uuid}&amenity_ids[]={$parking->uuid}&page=abc",
        "/api/v1/listings?type=rent&amenity_ids[]={$pool->uuid}&amenity_ids[]={$parking->uuid}&page=0",
    ] as $spelling) {
        expect(catalogueReads(sqlDuring(fn () => $this->getJson($spelling)->assertOk())))
            ->toBe([], "{$spelling} missed the cache");
    }
});

it('caches the first five pages of a feed and no deeper', function (): void {
    MarketActivity::factory()->active()->count(7)->create();

    foreach ([5 => true, 6 => false] as $page => $cached) {
        $url = "/api/v1/listings?type=rent&per_page=1&page={$page}";
        $this->getJson($url)->assertOk();

        $reads = catalogueReads(sqlDuring(fn () => $this->getJson($url)->assertOk()));

        $cached
            ? expect($reads)->toBe([], "page {$page} should be cached")
            : expect($reads)->not->toBe([], "page {$page} should not be cached");
    }
});

it('caches nothing when the lifetime is zero', function (): void {
    config(['catalogue.cache.ttl' => 0]);
    MarketActivity::factory()->active()->create();

    $this->getJson('/api/v1/listings')->assertOk();

    expect(catalogueReads(sqlDuring(fn () => $this->getJson('/api/v1/listings')->assertOk())))->not->toBe([]);
});

it('builds listing payloads only from resources that never read the viewer', function (string $resource): void {
    $source = (string) file_get_contents(app_path("Http/Resources/V1/{$resource}.php"));

    expect($source)->not->toMatch(
        '/\$request->user\(|auth\(|Auth::|Gate::|->can\(/',
        "{$resource} reads the signed-in user: one cached entry would show one viewer's state to another",
    );
})->with([
    'MarketActivityResource', 'PropertyResource', 'PublicUserResource', 'MediaResource', 'LocationResource',
    'PropertyTypeResource', 'AmenityResource', 'AmenityCategoryResource', 'CurrencyResource',
]);
