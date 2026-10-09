# Phase B Stage 1 — Backend Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the backend able to serve and seed everything the six approved Phase A screens need, so real API responses can be captured as Nuxt fixtures.

**Architecture:** One PR against `drim-home`. It wires up reference data that was never seeded, closes the trust-score gap the mockups exposed, trims the feed payload to what the tiles actually render, and adds a demo seeder whose volume and distribution make the query work measurable rather than assumed.

**Tech Stack:** PHP 8.4, Laravel 13.19, PostgreSQL, Pest v4, Laravel Pint.

**Spec:** `drim-home-fo/docs/superpowers/specs/2026-10-05-client-app-phase-b-design.md`

> **Plan location note:** the skill default is `docs/superpowers/plans/`. This repo's CLAUDE.md forbids creating new base folders without approval and `docs/` does not exist here, so the plan lives under the existing `plan/` folder instead.

## Global Constraints

- PHP 8.4 with `declare(strict_types=1);` in every new file.
- Explicit return types and parameter type hints on every method.
- Curly braces on all control structures, even single-line bodies.
- PHPDoc blocks over inline comments; array shapes documented in PHPDoc.
- Run `vendor/bin/pint --dirty --format agent` before every commit.
- Tests are Pest: `php artisan test --compact`, filtered with `--filter=`.
- **Every index migration uses `CREATE INDEX CONCURRENTLY`**, with `public $withinTransaction = false;`, and drops an invalid namesake before building. A failed concurrent build leaves an `indisvalid = false` index that `IF NOT EXISTS` still sees.
- **A seeder must never overwrite a column an admin can edit** (the rule from `#105`, where a seeder silently switched off a running campaign). Use `firstOrCreate`, or `updateOrCreate` whose update payload excludes admin-owned columns.
- `DemoContentSeeder` is dev-only and must refuse to run in production.
- Use `php artisan make:` for new files; pass `--no-interaction`.

## Review Focus

Five conditions the spec implies, that a reasonable person will hit, and that no task's happy path would otherwise exercise. Each has a test assigned to the task owning its code.

1. **An agent with no `TrustScore` row.** A newly approved agent has no score yet; `trust` must serialize as `null`, not 500 the whole feed. → Task 3.
2. **A property with zero media.** Publishing gates require photos, but drafts, archived listings and seeded edge cases exist; `limit(3)` and the photo count must both survive an empty collection. → Task 4.
3. **Concealed media.** The media pipeline sets `concealed_at` on moderated images. A concealed photo must not appear in the feed or count toward the tile ladder. → Task 4.
4. **A filter combination matching zero listings.** The empty-state screen is built entirely from this path: the count must be `0`, pagination meta must be coherent, and no exception may escape. → Task 5.
5. **`amenity_ids` containing more amenities than any property has.** The count-constrained `whereHas` must return nothing rather than everything. → Task 5.

## File Structure

| File | Responsibility |
|---|---|
| `database/seeders/AmenitySeeder.php` (create) | Seeds amenities under the three existing categories |
| `database/seeders/DatabaseSeeder.php` (modify) | Calls `LocationSeeder` and `AmenitySeeder` |
| `database/seeders/DemoContentSeeder.php` (create) | Dev-only demo catalogue; `--count`, skewed, deterministic |
| `app/Http/Resources/V1/PublicUserResource.php` (modify) | Adds `trust` from the loaded trust score |
| `app/Services/Listing/ListingService.php` (modify) | Feed query: one `whereHas`, lean eager loads, trust eager load |
| `database/migrations/*_phase_b_feed_indexes.php` (create) | Adds `available_from` index, drops the duplicate media index |
| `tests/Feature/Listing/ListingTrustPayloadTest.php` (create) | Trust on the listing payload, including the null case |
| `tests/Feature/Listing/ListingFeedPayloadTest.php` (create) | Feed payload leanness, media limit, concealed media, zero media |
| `tests/Feature/Listing/ListingSearchEdgeCaseTest.php` (create) | Zero-result and amenity-filter edge cases |
| `tests/Feature/Performance/FeedQueryPlanTest.php` (create) | Plan-shape assertion at seeded volume |
| `tests/Feature/Database/DemoContentSeederTest.php` (create) | Seeder determinism, skew, production refusal |

---

### Task 1: Seed the reference data the screens depend on

`LocationSeeder` builds the Cameroon → Douala → neighbourhood tree with coordinates and is called by nothing. Amenities have a category seeder but no seeder of their own, so the listing detail's amenity chips have no source.

**Files:**
- Create: `database/seeders/AmenitySeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/Database/ReferenceSeedTest.php`

**Interfaces:**
- Consumes: `AmenityCategory` (seeded by `AmenityCategorySeeder`), `Location`.
- Produces: a seeded location tree with `parent_id` relationships and non-null `lat`/`long` on neighbourhoods; amenities named exactly as the mockups use them.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

use App\Models\Amenity;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the Cameroon location tree with coordinates', function (): void {
    $this->seed(Database\Seeders\LocationSeeder::class);

    $douala = Location::query()->where('name', 'Douala')->first();

    expect($douala)->not->toBeNull()
        ->and($douala->type)->toBe('city')
        ->and($douala->lat)->not->toBeNull()
        ->and($douala->long)->not->toBeNull();

    $neighbourhoods = Location::query()->where('parent_id', $douala->id)->get();

    expect($neighbourhoods)->not->toBeEmpty()
        ->and($neighbourhoods->pluck('name'))->toContain('Makepe');
});

it('seeds amenities under existing categories without touching admin-owned flags', function (): void {
    $this->seed(Database\Seeders\AmenityCategorySeeder::class);
    $this->seed(Database\Seeders\AmenitySeeder::class);

    $amenity = Amenity::query()->where('name', 'Eau courante')->first();

    expect($amenity)->not->toBeNull()
        ->and($amenity->amenity_category_id)->not->toBeNull();

    // An admin disabled it; re-seeding must not switch it back on (#105).
    $amenity->update(['is_active' => false]);
    $this->seed(Database\Seeders\AmenitySeeder::class);

    expect($amenity->fresh()->is_active)->toBeFalse();
});
```

- [ ] **Step 2: Run the test and verify it fails**

Run: `php artisan test --compact --filter=ReferenceSeedTest`
Expected: FAIL — `AmenitySeeder` class not found.

- [ ] **Step 3: Create the amenity seeder**

```php
<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\AmenityCategory;
use Illuminate\Database\Seeder;

/**
 * Amenities as the client screens name them, in French, grouped under the
 * categories AmenityCategorySeeder creates.
 *
 * `firstOrCreate` rather than `updateOrCreate`: `is_active` is admin-editable,
 * and a seeder that rewrites it would switch an admin's decision back on at the
 * next deploy — the defect filed as #105.
 */
class AmenitySeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const AMENITIES = [
        'Utility' => ['Eau courante', 'Compteur prépayé', 'Groupe électrogène', 'Climatisation'],
        'Security' => ['Gardien', 'Portail automatique', 'Caméras'],
        'Luxury' => ['Piscine', 'Balcon', 'Parking', 'Ascenseur'],
    ];

    public function run(): void
    {
        foreach (self::AMENITIES as $categoryName => $names) {
            $category = AmenityCategory::query()->where('name', $categoryName)->first();

            if ($category === null) {
                continue;
            }

            foreach ($names as $name) {
                Amenity::firstOrCreate(
                    ['name' => $name],
                    ['amenity_category_id' => $category->id, 'is_active' => true],
                );
            }
        }
    }
}
```

- [ ] **Step 4: Wire both seeders into the base seed**

In `database/seeders/DatabaseSeeder.php`, inside the existing `$this->call([...])` array, add `LocationSeeder::class` directly after `PropertyTypeSeeder::class`, and `AmenitySeeder::class` directly after `AmenityCategorySeeder::class`:

```php
$this->call([
    RoleSeeder::class,
    PropertyTypeSeeder::class,
    LocationSeeder::class,
    AmenityCategorySeeder::class,
    AmenitySeeder::class,
    CurrencySeeder::class,
    // … the rest unchanged
]);
```

- [ ] **Step 5: Run the test and verify it passes**

Run: `php artisan test --compact --filter=ReferenceSeedTest`
Expected: PASS, both assertions.

- [ ] **Step 6: Run the full suite — wiring a new seeder into the base seed affects every test that seeds**

Run: `php artisan test --compact`
Expected: PASS. If a test asserts an exact `locations` or `amenities` count, update that test — the base seed legitimately has more rows now.

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add database/seeders tests/Feature/Database/ReferenceSeedTest.php
git commit -m "feat(seeders): seed the location tree and amenities

LocationSeeder built the Cameroon/Douala tree with coordinates and was
called by nothing. Amenities had a category seeder but none of their own,
so the listing detail's amenity chips had no source. Both are reference
data the client screens need: the map needs the coordinates and the empty
state needs the sibling tree.

AmenitySeeder uses firstOrCreate because is_active is admin-editable."
```

---

### Task 2: `DemoContentSeeder`

A dev-only catalogue big enough and skewed enough that the query work in Tasks 4–6 is measured rather than guessed.

**Files:**
- Create: `database/seeders/DemoContentSeeder.php`
- Test: `tests/Feature/Database/DemoContentSeederTest.php`

**Interfaces:**
- Consumes: `LocationSeeder` and `AmenitySeeder` output from Task 1; existing `UserFactory`, `ProfileFactory`, `PropertyFactory`, `MarketActivityFactory`, `MediaFactory`.
- Produces: a seeder accepting `--count` (default 5000), callable as `php artisan db:seed --class=DemoContentSeeder`, producing byte-identical output across runs.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

use App\Models\Location;
use App\Models\MarketActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('produces identical uuids on repeated runs so fixtures stay diffable', function (): void {
    $this->seed(Database\Seeders\LocationSeeder::class);
    $this->seed(Database\Seeders\AmenityCategorySeeder::class);
    $this->seed(Database\Seeders\AmenitySeeder::class);

    $seeder = new Database\Seeders\DemoContentSeeder();
    $seeder->setCount(20);
    $seeder->run();

    $first = MarketActivity::query()->orderBy('id')->pluck('uuid')->all();

    DB::table('market_activities')->delete();
    DB::table('properties')->delete();

    $seeder->run();
    $second = MarketActivity::query()->orderBy('id')->pluck('uuid')->all();

    expect($second)->toBe($first);
});

it('skews listings towards a few neighbourhoods rather than spreading them evenly', function (): void {
    $this->seed(Database\Seeders\LocationSeeder::class);
    $this->seed(Database\Seeders\AmenityCategorySeeder::class);
    $this->seed(Database\Seeders\AmenitySeeder::class);

    $seeder = new Database\Seeders\DemoContentSeeder();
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
    $this->seed(Database\Seeders\LocationSeeder::class);
    $this->seed(Database\Seeders\AmenityCategorySeeder::class);
    $this->seed(Database\Seeders\AmenitySeeder::class);

    $seeder = new Database\Seeders\DemoContentSeeder();
    $seeder->setCount(100);
    $seeder->run();

    expect(MarketActivity::query()->where('type', 'rent')->count())->toBeGreaterThan(0)
        ->and(MarketActivity::query()->where('type', 'sale')->count())->toBeGreaterThan(0);
});

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $seeder = new Database\Seeders\DemoContentSeeder();

    expect(fn () => $seeder->run())->toThrow(RuntimeException::class);
});
```

- [ ] **Step 2: Run the test and verify it fails**

Run: `php artisan test --compact --filter=DemoContentSeederTest`
Expected: FAIL — `DemoContentSeeder` class not found.

- [ ] **Step 3: Write the seeder**

```php
<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Demo catalogue for local development and for capturing Nuxt fixtures.
 *
 * Two properties matter as much as the content:
 *
 * - **Deterministic.** Fixtures are committed and must stay diffable, so a
 *   payload *shape* change is visible in review. Random uuids and faker output
 *   would rewrite every line on every reseed and bury the signal. Both are
 *   pinned here.
 * - **Skewed.** Listings cluster in a few popular neighbourhoods, as a real
 *   catalogue does. Selectivity drives PostgreSQL's plan choice, so uniformly
 *   distributed data would validate a plan production never runs.
 */
class DemoContentSeeder extends Seeder
{
    private const DEFAULT_COUNT = 5000;

    /** Share of listings landing in the busiest neighbourhoods. */
    private const HOT_SHARE = 0.6;

    private int $count = self::DEFAULT_COUNT;

    public function setCount(int $count): void
    {
        $this->count = $count;
    }

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoContentSeeder must never run in production.');
        }

        $sequence = 0;
        Str::createUuidsUsing(
            fn (): string => Uuid::uuid5(Uuid::NAMESPACE_OID, 'drymhome-demo-'.$sequence++)->toString(),
        );
        fake()->seed(20261005);

        try {
            $this->seedCatalogue();
        } finally {
            Str::createUuidsNormally();
        }
    }

    private function seedCatalogue(): void
    {
        $neighbourhoods = Location::query()->whereNotNull('parent_id')->orderBy('id')->get();
        $propertyTypes = PropertyType::query()->orderBy('id')->get();
        $amenities = Amenity::query()->orderBy('id')->pluck('id')->all();

        $hot = $neighbourhoods->take(4);
        $rest = $neighbourhoods->slice(4);

        $agents = $this->seedAgents(25);

        for ($i = 0; $i < $this->count; $i++) {
            $agent = $agents[$i % $agents->count()];

            $location = $i < (int) ($this->count * self::HOT_SHARE)
                ? $hot[$i % $hot->count()]
                : $rest[$i % max(1, $rest->count())];

            $property = Property::factory()->create([
                'owner_id' => $agent->id,
                'location_id' => $location->id,
                'property_type_id' => $propertyTypes[$i % $propertyTypes->count()]->id,
            ]);

            $property->amenities()->attach(
                array_slice($amenities, $i % 3, 3),
            );

            Media::factory()->count(3 + ($i % 10))->create([
                'mediable_type' => Property::class,
                'mediable_id' => $property->id,
            ]);

            $isSale = $i % 5 === 0;

            MarketActivity::factory()->create([
                'property_id' => $property->id,
                'user_id' => $agent->id,
                'type' => $isSale ? MarketActivityType::SALE : MarketActivityType::RENT,
                'price' => $isSale ? 15_000_000 + ($i % 80) * 1_000_000 : 50_000 + ($i % 20) * 10_000,
                'status' => MarketActivityStatus::ACTIVE,
            ]);
        }
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function seedAgents(int $howMany): \Illuminate\Support\Collection
    {
        return collect(range(1, $howMany))->map(function (int $n): User {
            $agent = User::factory()->has(\App\Models\Profile::factory())->create();

            TrustScore::factory()->create([
                'user_id' => $agent->id,
                'score' => 60 + ($n % 40),
            ]);

            return $agent;
        });
    }
}
```

- [ ] **Step 4: Add the artisan command that carries `--count`**

`php artisan db:seed` defines its own options and rejects unknown ones, so `--count` cannot be passed through it. The seeder gets a dedicated command instead.

Remove this line from `run()`, which would throw on an undefined option:

```php
$this->count = (int) ($this->command?->option('count') ?? $this->count);
```

Create the command:

```bash
php artisan make:command SeedDemoContent --no-interaction
```

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\DemoContentSeeder;
use Illuminate\Console\Command;

/**
 * Seeds the demo catalogue at a chosen size.
 *
 * Volume is an option rather than a constant because the point of this data is
 * to make query plans measurable: 5,000 is the realistic launch catalogue, and
 * re-running at 50,000 is how the plan-shape assertion gets checked against a
 * volume where PostgreSQL may legitimately choose differently.
 */
class SeedDemoContent extends Command
{
    protected $signature = 'demo:seed {--count=5000 : How many listings to create}';

    protected $description = 'Seed the dev-only demo catalogue';

    public function handle(DemoContentSeeder $seeder): int
    {
        if (app()->environment('production')) {
            $this->error('demo:seed must never run in production.');

            return self::FAILURE;
        }

        $seeder->setCount((int) $this->option('count'));
        $seeder->setCommand($this);
        $seeder->run();

        $this->info("Seeded {$this->option('count')} listings.");

        return self::SUCCESS;
    }
}
```

Verify both paths work:

```bash
php artisan demo:seed --count=50 --no-interaction
php artisan demo:seed --no-interaction
```

Expected: 50 listings, then 5000.

- [ ] **Step 5: Run the tests and verify they pass**

Run: `php artisan test --compact --filter=DemoContentSeederTest`
Expected: PASS, all four.

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add database/seeders/DemoContentSeeder.php tests/Feature/Database/DemoContentSeederTest.php
git commit -m "feat(seeders): dev-only demo catalogue with deterministic, skewed data

Volume is a parameter because query work validated against forty rows is
validated against nothing. Distribution is skewed because selectivity is
what drives PostgreSQL's plan choice, so uniform data would validate a
plan the real catalogue never produces.

UUIDs and faker are pinned so regenerating fixtures produces no diff
unless a payload shape actually changed."
```

---

### Task 3: Agent trust on the listing payload

Every feed tile shows *Confiance 92*. A listing embeds `PublicUserResource`, which has no trust score; only `PublicAgentResource` exposes one.

**Files:**
- Modify: `app/Http/Resources/V1/PublicUserResource.php`
- Modify: `app/Services/Listing/ListingService.php` (the `with([...])` in `search()`)
- Modify: `app/Http/Controllers/Api/V1/Listing/ListingController.php:69` (the `load([...])` in `show()`)
- Test: `tests/Feature/Listing/ListingTrustPayloadTest.php`

**Interfaces:**
- Consumes: `User::trustScore()` (`HasOne`), `TrustScore::$score`.
- Produces: `data[].user.trust` — `{score: int}` when a trust score exists, `null` when it does not. The Nuxt `ListingTile` reads `user.trust.score`.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('includes the agent trust score on each listing in the feed', function (): void {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 92]);
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $response = $this->getJson('/api/v1/listings');

    $response->assertOk()
        ->assertJsonPath('data.0.user.trust.score', 92);
});

it('returns a null trust score for an agent who has none yet', function (): void {
    $agent = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.user.trust', null);
});

it('loads trust scores without an N+1', function (): void {
    $agents = User::factory()->count(5)->create();

    foreach ($agents as $agent) {
        TrustScore::factory()->create(['user_id' => $agent->id]);
        $property = Property::factory()->create(['owner_id' => $agent->id]);
        MarketActivity::factory()->count(3)->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    DB::enableQueryLog();
    $this->getJson('/api/v1/listings')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // One query per eager-loaded relation plus the page and its count — never
    // one per listing. Fifteen listings must not cost fifteen trust lookups.
    expect($queries)->toBeLessThan(15);
});
```

- [ ] **Step 2: Run the test and verify it fails**

Run: `php artisan test --compact --filter=ListingTrustPayloadTest`
Expected: FAIL — `data.0.user.trust` missing.

- [ ] **Step 3: Add `trust` to the public user shape**

In `app/Http/Resources/V1/PublicUserResource.php`, inside the returned array after the `profile` key:

```php
'trust' => $this->whenLoaded('trustScore', fn (): ?array => $this->trustScore === null ? null : [
    'score' => (int) $this->trustScore->score,
]),
```

Add to the class PHPDoc, below the existing PII note:

```php
 * `trust` is present only when the caller eager-loads `trustScore`. The feed
 * relies on it, so ListingService::search() loads it; anything else embedding a
 * user without that relation simply omits the key.
```

- [ ] **Step 4: Eager-load the relation on both read paths**

In `app/Services/Listing/ListingService.php`, in `search()`, change the `with([...])` so `user` becomes `user.trustScore`.

In `app/Http/Controllers/Api/V1/Listing/ListingController.php:69`, change `'user'` to `'user.trustScore'` in the `load([...])` call.

- [ ] **Step 5: Run the tests and verify they pass**

Run: `php artisan test --compact --filter=ListingTrustPayloadTest`
Expected: PASS, all three.

- [ ] **Step 6: Run the full suite — `PublicUserResource` is embedded in many payloads**

Run: `php artisan test --compact`
Expected: PASS. Any test asserting an exact `user` object shape may need the new optional key; `whenLoaded` means it is absent unless loaded, so failures here indicate a payload that *does* load the relation.

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Resources/V1/PublicUserResource.php app/Services/Listing/ListingService.php app/Http/Controllers/Api/V1/Listing/ListingController.php tests/Feature/Listing/ListingTrustPayloadTest.php
git commit -m "feat(listings): expose agent trust score on the listing payload

Every feed tile shows a trust score and the payload could not supply one -
only the dedicated agent endpoint had it. Fetching per tile would be an
N+1 from the browser, so the relation is eager-loaded instead: one join,
asserted by a query-count test.

Null-safe: a newly approved agent has no score yet and serializes null."
```

---

### Task 4: Trim the feed payload to what the tiles render

The feed eager-loads `property.amenities`, which no tile displays, and all of `property.media`, where the tile needs at most three images and a count.

**Files:**
- Modify: `app/Services/Listing/ListingService.php` (`search()` eager loads)
- Test: `tests/Feature/Listing/ListingFeedPayloadTest.php`

**Interfaces:**
- Consumes: `Property::media()`, `Property::amenities()`, `Media::$concealed_at`.
- Produces: feed listings carry at most 3 media plus `property.media_count` (int). The listing *detail* endpoint is unchanged and still returns amenities and all media.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function activeListingWithMedia(int $mediaCount, ?int $concealed = 0): MarketActivity
{
    $agent = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    Media::factory()->count($mediaCount)->create([
        'mediable_type' => Property::class,
        'mediable_id' => $property->id,
    ]);

    if ($concealed > 0) {
        Media::factory()->count($concealed)->create([
            'mediable_type' => Property::class,
            'mediable_id' => $property->id,
            'concealed_at' => now(),
        ]);
    }

    return MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);
}

it('returns at most three media per listing in the feed', function (): void {
    activeListingWithMedia(12);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property.media'))->toHaveCount(3);
});

it('reports the full photo count so the tile ladder can choose a shape', function (): void {
    activeListingWithMedia(12);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.property.media_count', 12);
});

it('excludes concealed media from both the payload and the count', function (): void {
    activeListingWithMedia(4, concealed: 3);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property.media_count'))->toBe(4);

    foreach ($response->json('data.0.property.media') as $media) {
        expect($media)->not->toHaveKey('concealed_at');
    }
});

it('survives a listing whose property has no media at all', function (): void {
    activeListingWithMedia(0);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.property.media', [])
        ->assertJsonPath('data.0.property.media_count', 0);
});

it('does not ship amenities in the feed, which no tile renders', function (): void {
    activeListingWithMedia(3);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property'))->not->toHaveKey('amenities');
});

it('still returns amenities and all media on the detail endpoint', function (): void {
    $listing = activeListingWithMedia(12);

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    expect($response->json('data.property'))->toHaveKey('amenities')
        ->and($response->json('data.property.media'))->toHaveCount(12);
});
```

- [ ] **Step 2: Run the tests and verify they fail**

Run: `php artisan test --compact --filter=ListingFeedPayloadTest`
Expected: FAIL — twelve media returned, no `media_count`, `amenities` present.

- [ ] **Step 3: Narrow the feed's eager loads**

In `app/Services/Listing/ListingService.php`, replace the `with([...])` call in `search()`:

```php
$query = MarketActivity::query()
    ->where('status', MarketActivityStatus::ACTIVE)
    ->with([
        // The count belongs on the property, not the market activity:
        // `withCount` on a belongsTo counts the parent, not its media. It is
        // applied inside the property's own eager load for that reason.
        'property' => fn ($q) => $q->withCount([
            'media' => fn ($m) => $m->whereNull('concealed_at'),
        ]),
        'property.propertyType',
        'property.location',
        // The tile shows up to three images and a count — never the whole
        // gallery. Twelve photos across fifteen listings is 180 rows for data
        // the feed discards, and on mobile data that is bytes, not just time.
        'property.media' => fn ($q) => $q->whereNull('concealed_at')->orderBy('id')->limit(3),
        'user.trustScore',
        'currency',
        'country',
    ]);
```

Note: `amenities` is deliberately absent — the feed renders none, and the detail endpoint loads them separately.

- [ ] **Step 4: Expose the count on the property payload**

In `app/Http/Resources/V1/PropertyResource.php`, add after the `media` key:

```php
'media_count' => $this->when(
    $this->media_count !== null,
    fn (): int => (int) $this->media_count,
),
```

- [ ] **Step 5: Run the tests and verify they pass**

Run: `php artisan test --compact --filter=ListingFeedPayloadTest`
Expected: PASS, all six.

If `media_count` resolves as null, the count landed on the market activity rather than on the property. Verify where it actually is:

```bash
php artisan tinker --execute 'dump(App\Models\MarketActivity::with(["property" => fn($q) => $q->withCount("media")])->first()?->property?->media_count);'
```

Expected: an integer. If it is null, the closure is not reaching the property's eager load.

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Listing/ListingService.php app/Http/Resources/V1/PropertyResource.php tests/Feature/Listing/ListingFeedPayloadTest.php
git commit -m "perf(listings): feed returns only the media the tiles render

The feed eager-loaded every amenity, which no tile displays, and every
media row, where the tile ladder needs three images and a count. Twelve
photos across fifteen listings is 180 rows discarded on arrival.

Concealed media is excluded from both the payload and the count, so a
moderated photo cannot reappear through the feed or shift a tile's shape."
```

---

### Task 5: One property subquery, and the search edge cases

Four separate `whereHas('property', …)` calls become four correlated `EXISTS` subqueries against one table.

**Files:**
- Modify: `app/Services/Listing/ListingService.php` — **locate the five consecutive `whereHas('property', …)` blocks by content, not by line number.** Tasks 3 and 4 both edit this method before you, so any line number written here is already stale.
- Test: `tests/Feature/Listing/ListingSearchEdgeCaseTest.php`

**Interfaces:**
- Consumes: the validated filter array from `SearchListingRequest`.
- Produces: identical result sets to the current implementation — this is a rewrite with no behaviour change, which is what the tests pin.

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns an empty, coherent page when no listing matches', function (): void {
    $response = $this->getJson('/api/v1/listings?min_price=999999999')->assertOk();

    expect($response->json('data'))->toBe([])
        ->and($response->json('meta.total'))->toBe(0)
        ->and($response->json('meta.current_page'))->toBe(1);
});

it('matches only properties carrying every requested amenity', function (): void {
    $agent = User::factory()->create();
    $amenities = Amenity::factory()->count(3)->create();

    $hasTwo = Property::factory()->create(['owner_id' => $agent->id]);
    $hasTwo->amenities()->attach($amenities->take(2)->pluck('id'));
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $hasTwo->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $response = $this->getJson("/api/v1/listings?amenity_ids[]={$amenities[0]->uuid}&amenity_ids[]={$amenities[1]->uuid}&amenity_ids[]={$amenities[2]->uuid}")
        ->assertOk();

    // The property has two of the three requested amenities, so it must not
    // match. A count-constrained whereHas that compares wrongly returns every
    // property with *any* of them.
    expect($response->json('data'))->toBe([]);
});

it('combines property filters without losing any of them', function (): void {
    $agent = User::factory()->create();
    $location = Location::factory()->create();

    $wanted = Property::factory()->create([
        'owner_id' => $agent->id,
        'location_id' => $location->id,
        'bedrooms' => 2,
        'is_furnished' => true,
    ]);
    $wrongBedrooms = Property::factory()->create([
        'owner_id' => $agent->id,
        'location_id' => $location->id,
        'bedrooms' => 5,
        'is_furnished' => true,
    ]);

    foreach ([$wanted, $wrongBedrooms] as $property) {
        MarketActivity::factory()->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    $response = $this->getJson("/api/v1/listings?location_id={$location->uuid}&min_bedrooms=1&max_bedrooms=3&is_furnished=1")
        ->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.property.bedrooms'))->toBe(2);
});
```

- [ ] **Step 2: Run the tests and verify the combination test fails or passes for the wrong reason**

Run: `php artisan test --compact --filter=ListingSearchEdgeCaseTest`
Expected: these may pass against the current implementation. That is fine and intended — they are the safety net for Step 3's rewrite. Record the result; if any fails now, that is a pre-existing bug to report before refactoring.

- [ ] **Step 3: Collapse the property filters into one subquery**

In `app/Services/Listing/ListingService.php`, replace the five separate `whereHas('property', …)` blocks (lines 199–224) with a single one:

```php
/*
 * One correlated subquery, not five. Each whereHas emits its own
 * EXISTS (SELECT … FROM properties …); filtering on location, type,
 * bedrooms and furnished produced four passes over the same table.
 */
$propertyFilters = array_intersect_key($filters, array_flip([
    'location_id', 'property_type_id', 'min_bedrooms', 'max_bedrooms', 'is_furnished', 'amenity_ids',
]));

if ($propertyFilters !== []) {
    $query->whereHas('property', function ($q) use ($propertyFilters): void {
        if (isset($propertyFilters['location_id'])) {
            $q->where('location_id', $propertyFilters['location_id']);
        }

        if (isset($propertyFilters['property_type_id'])) {
            $q->where('property_type_id', $propertyFilters['property_type_id']);
        }

        if (isset($propertyFilters['min_bedrooms'])) {
            $q->where('bedrooms', '>=', $propertyFilters['min_bedrooms']);
        }

        if (isset($propertyFilters['max_bedrooms'])) {
            $q->where('bedrooms', '<=', $propertyFilters['max_bedrooms']);
        }

        if (isset($propertyFilters['is_furnished'])) {
            $q->where('is_furnished', $propertyFilters['is_furnished']);
        }

        if (! empty($propertyFilters['amenity_ids'])) {
            $amenityIds = $propertyFilters['amenity_ids'];
            $q->whereHas(
                'amenities',
                fn ($aq) => $aq->whereIn('amenities.id', $amenityIds),
                '>=',
                count($amenityIds),
            );
        }
    });
}
```

- [ ] **Step 4: Run the tests and verify they pass**

Run: `php artisan test --compact --filter=ListingSearchEdgeCaseTest`
Expected: PASS, all three, with the same results as Step 2 recorded.

- [ ] **Step 5: Run the whole listing suite — this is a refactor, so nothing may change**

Run: `php artisan test --compact --filter=Listing`
Expected: PASS, no change in any existing assertion.

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Listing/ListingService.php tests/Feature/Listing/ListingSearchEdgeCaseTest.php
git commit -m "perf(listings): one property subquery instead of four

Each whereHas('property') emitted its own correlated EXISTS, so filtering
on location, type, bedrooms and furnished made four passes over the same
table. Behaviour is unchanged - the edge-case tests were written first and
pass identically before and after.

Also pins the zero-result path the empty-state screen is built on, and the
count-constrained amenity filter, which returns everything rather than
nothing when compared wrongly."
```

---

### Task 6: Indexes and the plan-shape assertion

**Files:**
- Create: `database/migrations/2026_10_05_000000_phase_b_feed_indexes.php`
- Test: `tests/Feature/Performance/FeedQueryPlanTest.php`

**Interfaces:**
- Consumes: `indexDefinitionsFor(string $table): array` from `tests/Pest.php`.
- Produces: an index serving `available_from` ordering; removal of the duplicate media index.

- [ ] **Step 1: Write the failing test**

```php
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
```

- [ ] **Step 2: Run the tests and verify they fail**

Run: `php artisan test --compact --filter=FeedQueryPlanTest`
Expected: FAIL — no `available_from` index; two matching media indexes.

- [ ] **Step 3: Write the migration**

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase B feed indexes.
 *
 * `available_from` is one of three values SearchListingRequest accepts for
 * `sort_by` and had no index, so sorting by it sorted the whole filtered set.
 *
 * `media` carried two identical indexes on (mediable_type, mediable_id) —
 * `media_mediable_lookup_index` and `media_mediable_type_mediable_id_index`.
 * A duplicate costs a write on every media insert and serves no read the other
 * does not already serve.
 */
return new class extends Migration
{
    /**
     * CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        // A failed concurrent build leaves an index marked indisvalid = false:
        // ignored by the planner, still maintained on write, and still visible
        // to IF NOT EXISTS — so a plain retry would succeed without building.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS market_activities_available_from_index');
        DB::statement('CREATE INDEX CONCURRENTLY market_activities_available_from_index ON market_activities (available_from)');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_mediable_lookup_index');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS market_activities_available_from_index');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS media_mediable_lookup_index ON media (mediable_type, mediable_id)');
    }
};
```

- [ ] **Step 4: Run the migration and the tests**

```bash
php artisan migrate --no-interaction
php artisan test --compact --filter=FeedQueryPlanTest
```

Expected: PASS, all three.

- [ ] **Step 5: Run the schema sweep that guards index migrations**

Run: `php artisan test --compact --filter=Schema`
Expected: PASS, including `ConcurrentIndexMigrationTest`, which enforces that every new index migration uses CONCURRENTLY.

- [ ] **Step 6: Run the full suite**

Run: `php artisan test --compact`
Expected: PASS.

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add database/migrations tests/Feature/Performance/FeedQueryPlanTest.php
git commit -m "perf(db): index available_from, drop the duplicate media index

available_from is an allowed sort_by with no index, so sorting by it
sorted the whole filtered set. media carried two identical indexes on
(mediable_type, mediable_id), costing a write on every insert for a read
the other already served.

The plan assertion seeds 600 rows and ANALYZEs before asking, because
against an empty table the planner picks by cost-model noise - the failure
mode that made an earlier index test flake between CI and local."
```

---

### Task 7: Open the PR

- [ ] **Step 1: Confirm the whole suite is green on the branch**

Run: `php artisan test --compact`
Expected: PASS, with the count no lower than before this plan started.

- [ ] **Step 2: Verify the seeder end to end at volume**

```bash
php artisan migrate:fresh --seed --no-interaction
php artisan db:seed --class=DemoContentSeeder --no-interaction
php artisan tinker --execute 'dump(App\Models\MarketActivity::count(), App\Models\MarketActivity::where("type","sale")->count());'
```

Expected: 5000 listings, a non-zero sale count.

- [ ] **Step 3: Push and open the PR against `main`**

```bash
git push -u origin feat/phase-b-backend
gh pr create --base main --title "feat: Phase B Stage 1 — backend prerequisites for the client app" --body "$(cat <<'BODY'
## What

Everything the six approved client screens need from the backend, so real API responses can be captured as Nuxt fixtures.

- **Reference data.** `LocationSeeder` built the Cameroon/Douala tree with coordinates and was called by nothing; amenities had a category seeder but none of their own. Both are wired into the base seed — the map needs the coordinates, the empty state needs the sibling tree, the listing detail needs the amenities.
- **Agent trust on the listing payload.** Every feed tile shows a trust score and only the dedicated agent endpoint could supply one. Now eager-loaded: one join, pinned by a query-count test, null-safe for an agent who has no score yet.
- **A leaner feed.** The feed shipped every amenity (no tile renders them) and every media row (the tile needs three and a count). Concealed media is excluded from both the payload and the count.
- **One property subquery instead of four.** Each `whereHas('property')` emitted its own correlated `EXISTS`. Behaviour-preserving; the edge-case tests were written first and pass identically before and after.
- **Indexes.** `available_from` is an allowed `sort_by` and had none. `media` carried two identical indexes on `(mediable_type, mediable_id)`.
- **`DemoContentSeeder`** (dev-only, `php artisan demo:seed --count=`) with deterministic UUIDs and skewed neighbourhood distribution.

## Why the seeder is deterministic and skewed

Fixtures are committed and must stay diffable, so a payload *shape* change shows up in review rather than drowning in rewritten UUIDs. And selectivity is what drives PostgreSQL's plan choice — uniformly distributed data would validate a plan the real catalogue never produces.

## Why a plan assertion instead of a benchmark

Query plans do not degrade gradually; the planner changes strategy at a threshold and the cost steps. Timing at one volume says nothing about another. `FeedQueryPlanTest` seeds 600 rows, `ANALYZE`s, and asserts plan shape — which stays true at any row count.

Spec: `drim-home-fo/docs/superpowers/specs/2026-10-05-client-app-phase-b-design.md`

🤖 Generated with [Claude Code](https://claude.com/claude-code)
BODY
)"
```

- [ ] **Step 4: Confirm CI is green on the PR**

CI only runs on PRs based on `main`; retargeting a base does not re-trigger it — close and reopen the PR instead.

---

## Next plan

Stages 2 and 3 (fixture capture and the Nuxt app) get their own plan, written once this PR merges. They are deliberately not planned here: the fixtures are captured from the payloads this PR produces, so specifying Nuxt tasks now would mean guessing at JSON — the exact failure the captured-fixture decision exists to prevent.

Two spec items belong to that plan rather than this one, recorded here so they are not lost: rewriting `drim-home-fo/CLAUDE.md`, which still describes ocean blue, logo design and Etsy and would lead a future session to build the wrong product; and choosing the MapLibre tile source, whose only binding constraint is that the style URL be configuration rather than a literal.
