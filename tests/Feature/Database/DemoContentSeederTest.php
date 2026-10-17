<?php

declare(strict_types=1);

use App\Enums\MediaType;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingQuotaService;
use Database\Seeders\AmenityCategorySeeder;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\Support\DemoPhotoPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function seedDemoReferenceData(): void
{
    test()->seed(LocationSeeder::class);
    test()->seed(AmenityCategorySeeder::class);
    test()->seed(AmenitySeeder::class);
}

/**
 * Run the demo seeder at a given size.
 */
function seedDemoCatalogue(int $count): DemoContentSeeder
{
    $seeder = new DemoContentSeeder;
    $seeder->setCount($count);
    $seeder->run();

    return $seeder;
}

/**
 * Every listing field a fixture would capture, ordered by uuid so row order cannot hide a diff.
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
            'properties.bedrooms',
            'properties.created_at as property_created_at',
            'market_activities.available_from',
            'market_activities.created_at',
            'market_activities.price',
            'market_activities.type',
        ])
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

/**
 * Every media field a fixture would capture. Parents are identified through the
 * url, which embeds the property or profile uuid; numeric ids are left out
 * because they keep counting across runs.
 *
 * @return array<int, array<string, mixed>>
 */
function demoMediaProjection(): array
{
    return DB::table('media')
        ->orderBy('uuid')
        ->get(['uuid', 'mediable_type', 'type', 'url', 'mime_type', 'size', 'alt_text', 'is_primary', 'order', 'width', 'height', 'processed_at', 'pool_key'])
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

/**
 * Every agent and profile field a fixture would capture.
 *
 * @return array<int, array<string, mixed>>
 */
function demoAgentProjection(): array
{
    return DB::table('users')
        ->join('profiles', 'profiles.user_id', '=', 'users.id')
        ->leftJoin('media as avatars', 'avatars.id', '=', 'profiles.avatar_media_id')
        ->leftJoin('trust_scores', 'trust_scores.user_id', '=', 'users.id')
        ->where('users.email', 'like', '%@demo.drymhome.test')
        ->orderBy('users.uuid')
        ->get([
            'users.uuid',
            'users.first_name',
            'users.last_name',
            'users.email',
            'users.created_at',
            'profiles.uuid as profile_uuid',
            'profiles.agency_name',
            'profiles.bio',
            'profiles.publishing_enabled_at',
            'avatars.uuid as avatar_uuid',
            'trust_scores.score',
            'trust_scores.total_reviews',
            'trust_scores.avg_rating',
        ])
        ->map(fn (object $row): array => (array) $row)
        ->all();
}

it('reproduces listings, media and agents exactly on repeated runs', function (): void {
    seedDemoReferenceData();

    $seeder = seedDemoCatalogue(20);

    $first = [demoContentProjection(), demoMediaProjection(), demoAgentProjection()];

    // Anchored to the seeder's frozen clock (2026-10-05), not the real one:
    // faker's own 'now' ignores Carbon, so this fails the moment available_from
    // is left to faker. Three of the twenty have no date and three are past.
    $availableFrom = collect($first[0])->pluck('available_from');
    $dates = $availableFrom->filter()->map(fn (mixed $date): string => substr((string) $date, 0, 10));

    expect($availableFrom->filter(fn (mixed $date): bool => $date === null))->toHaveCount(3)
        ->and($dates->min())->toBe('2026-09-15')
        ->and($dates->max())->toBe('2026-10-23');

    // A later day must not move anything: faker's own 'now' is the real clock.
    $this->travelTo(now()->addDays(40));

    DB::table('market_activities')->delete();
    DB::table('media')->delete();
    DB::table('properties')->delete();
    // The agents go too, so the second run creates them again instead of
    // reusing the first run's rows — otherwise their fields compare equal by
    // construction.
    $agentIds = DB::table('users')->where('email', 'like', '%@demo.drymhome.test')->pluck('id');
    foreach (['role_user', 'identity_verifications', 'trust_scores'] as $restrictingTable) {
        DB::table($restrictingTable)->whereIn('user_id', $agentIds)->delete();
    }
    DB::table('users')->whereIn('id', $agentIds)->delete();

    $seeder->run();

    expect($first[0])->toHaveCount(20)
        ->and($first[1])->not->toBeEmpty()
        ->and($first[2])->toHaveCount(25)
        ->and([demoContentProjection(), demoMediaProjection(), demoAgentProjection()])->toBe($first);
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

it('balances sale listings evenly across property types', function (): void {
    seedDemoReferenceData();
    // 392 = 8 whole periods of 49, the period of `intdiv($i, 7) % 7 === $i % 7`.
    seedDemoCatalogue(392);

    $salesPerType = DB::table('market_activities')
        ->join('properties', 'properties.id', '=', 'market_activities.property_id')
        ->where('market_activities.type', 'sale')
        ->groupBy('properties.property_type_id')
        ->selectRaw('properties.property_type_id, count(*) as sales')
        ->pluck('sales', 'property_type_id')
        ->all();

    // Property type rotates on `i % 7`; a sale rule that is a function of the
    // same residue puts every sale on one type, and a lopsided one still touches
    // all seven, so coverage alone proves nothing: every type gets exactly 8.
    expect($salesPerType)->toHaveCount(7)
        ->and(array_values($salesPerType))->each->toBe(8);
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

it('refuses to run in production and writes nothing', function (): void {
    // Reference data first. Without it the seeder still throws with the guard
    // deleted — "No neighbourhoods found" — and this test would pass for the
    // wrong reason. Production has neighbourhoods: LocationSeeder runs there.
    seedDemoReferenceData();
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => (new DemoContentSeeder)->run())
        ->toThrow(RuntimeException::class, 'must never run in production');

    expect(User::query()->count())->toBe(0)
        ->and(Property::query()->count())->toBe(0)
        ->and(MarketActivity::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0);
});

it('gives every seeded agent a profile that is cleared to publish', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(5);

    $agents = User::query()->where('email', 'like', '%@demo.drymhome.test')->with('profile')->get();

    expect($agents)->toHaveCount(25)
        ->and($agents->every(fn (User $agent): bool => $agent->profile !== null))->toBeTrue()
        ->and($agents->every(fn (User $agent): bool => $agent->profile?->publishing_enabled_at !== null))->toBeTrue();
});

it('refuses to reuse demo agents whose profiles were wiped, rather than seed invisible agents', function (): void {
    seedDemoReferenceData();
    $seeder = seedDemoCatalogue(5);

    // How the dev database came to hold 25 agents and no profiles:
    // profiles.avatar_media_id references media, so clearing the demo listings
    // with TRUNCATE … CASCADE empties profiles too and leaves the users.
    DB::statement('TRUNCATE market_activities, media, properties CASCADE');

    expect(DB::table('profiles')->count())->toBe(0)
        ->and(User::query()->where('email', 'like', '%@demo.drymhome.test')->count())->toBe(25);

    expect(fn () => $seeder->run())->toThrow(RuntimeException::class, 'Demo agents without a profile');

    expect(MarketActivity::query()->count())->toBe(0)
        ->and(DB::table('profiles')->count())->toBe(0);
});

it('makes every seeded agent publicly visible', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(25);

    $agents = User::query()->where('email', 'like', '%@demo.drymhome.test')->orderBy('id')->get();

    expect($agents)->toHaveCount(25);

    foreach ($agents as $agent) {
        $this->getJson("/api/v1/agents/{$agent->uuid}")->assertOk();
        $this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk()->assertJsonCount(1, 'data');
    }
});

it('entitles seeded agents to every listing they hold', function (): void {
    Notification::fake();
    seedDemoReferenceData();

    // 60 listings over 25 agents: ten agents hold three, above the free plan's two.
    seedDemoCatalogue(60);

    expect(app(ListingQuotaService::class)->sweepOverLimitAgents())->toBe(0)
        ->and(MarketActivity::query()->where('status', 'active')->count())->toBe(60);
});

it('seeds processed photos whose variants are the servable image', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(20);

    $photos = Media::query()->where('mediable_type', Property::class)->where('type', MediaType::IMAGE)->get();
    $videos = Media::query()->where('mediable_type', Property::class)->where('type', MediaType::VIDEO)->get();

    expect($photos)->not->toBeEmpty()
        ->and($photos->every(fn (Media $photo): bool => $photo->variantUrls() !== []))->toBeTrue()
        ->and($photos->every(fn (Media $photo): bool => str_starts_with($photo->url, 'properties/')))->toBeTrue()
        ->and($videos)->not->toBeEmpty()
        ->and($videos->every(fn (Media $video): bool => $video->variantUrls() === []))->toBeTrue();

    $listing = MarketActivity::query()->orderBy('created_at', 'desc')->firstOrFail();
    $payload = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk()->json('data.property.media');

    expect($payload)->not->toBeEmpty()
        ->each(fn ($media) => $media->variants->not->toBeEmpty());
});

it('puts some covers away from the first upload', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(20);

    $covers = Media::query()->where('mediable_type', Property::class)->where('is_primary', true)->get();

    expect($covers)->toHaveCount(20)
        ->and($covers->contains(fn (Media $cover): bool => $cover->order !== 0))->toBeTrue();
});

it('leaves a few agents without a trust score, so listings carry trust: null', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(20);

    $users = collect($this->getJson('/api/v1/listings?per_page=50')->assertOk()->json('data'))->pluck('user');

    expect($users)->toHaveCount(20)
        ->and($users->every(fn (array $user): bool => array_key_exists('trust', $user)))->toBeTrue()
        ->and($users->contains(fn (array $user): bool => $user['trust'] === null))->toBeTrue()
        ->and($users->contains(fn (array $user): bool => $user['trust'] !== null))->toBeTrue();
});

it('seeds the listing shapes the client has to render', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(60);

    $availableFrom = MarketActivity::query()->pluck('available_from');

    expect($availableFrom->contains(fn (mixed $date): bool => $date === null))->toBeTrue()
        ->and($availableFrom->contains(fn (mixed $date): bool => $date !== null && $date->toDateString() < '2026-10-05'))->toBeTrue();

    $nonResidentialBedrooms = DB::table('properties')
        ->join('property_types', 'property_types.id', '=', 'properties.property_type_id')
        ->whereIn('property_types.name', ['Land', 'Commercial', 'Industrial'])
        ->pluck('properties.bedrooms');

    expect($nonResidentialBedrooms)->not->toBeEmpty()
        ->and($nonResidentialBedrooms->unique()->values()->all())->toBe([0]);

    $amenitiesPerProperty = DB::table('properties')
        ->leftJoin('amenity_property', 'amenity_property.property_id', '=', 'properties.id')
        ->groupBy('properties.id')
        ->selectRaw('COUNT(amenity_property.amenity_id) AS c')
        ->pluck('c')
        ->map(fn (mixed $count): int => (int) $count)
        ->unique();

    // Every amenity reachable by a filter, and properties that differ in how many they have.
    expect(DB::table('amenity_property')->distinct()->count('amenity_id'))->toBe(DB::table('amenities')->count())
        ->and($amenitiesPerProperty->count())->toBeGreaterThan(3);

    $scores = DB::table('trust_scores')->pluck('score')->map(fn (mixed $score): string => (string) $score);

    expect($scores->contains(fn (string $score): bool => ! str_ends_with($score, '.00')))->toBeTrue();
});

it('writes its copy in French, with typographic apostrophes', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(49);

    $titles = Property::query()->pluck('title');

    expect($titles)->each->toMatch('/^(Chambre|Studio|Appartement|Maison|Terrain|Local commercial|Entrepôt) à /u');

    $copy = $titles
        ->merge(Property::query()->pluck('description'))
        ->merge(Media::query()->pluck('alt_text'))
        ->merge(DB::table('profiles')->whereNotNull('bio')->pluck('bio'))
        ->merge(DB::table('profiles')->whereNotNull('agency_name')->pluck('agency_name'))
        ->filter();

    // Faker's Latin, and the ASCII apostrophe the copy gate forbids.
    $latin = '/\b(lorem|ipsum|dolor|amet|consectetur|voluptas|voluptatem|quia|sed|aut|eius|nesciunt)\b/iu';

    foreach ($copy as $text) {
        expect(preg_match($latin, $text))->toBe(0, "Latin placeholder in: {$text}")
            ->and(preg_match("/\p{L}'\p{L}/u", $text))->toBe(0, "ASCII apostrophe in: {$text}");
    }
});

it('pools every demo photo and creates no avatar', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(20);

    $photos = Media::query()->where('mediable_type', Property::class)->where('type', MediaType::IMAGE)->get();
    $videos = Media::query()->where('mediable_type', Property::class)->where('type', MediaType::VIDEO)->get();

    expect($photos)->not->toBeEmpty()
        ->and($photos->every(fn (Media $photo): bool => $photo->pool_key !== null
            && $photo->width === DemoPhotoPool::photos()[$photo->pool_key]['width']
            && $photo->height === DemoPhotoPool::photos()[$photo->pool_key]['height']))->toBeTrue()
        ->and($videos->every(fn (Media $video): bool => $video->pool_key === null))->toBeTrue()
        ->and(Media::query()->where('mediable_type', Profile::class)->count())->toBe(0)
        ->and(DB::table('profiles')->whereNotNull('avatar_media_id')->count())->toBe(0);
});

it('never repeats a photo in a gallery while its category still has an unused one', function (): void {
    seedDemoReferenceData();
    seedDemoCatalogue(28);

    $pool = DemoPhotoPool::photos();
    $sizes = array_count_values(array_column($pool, 'category'));
    $industrialGalleries = 0;

    $photos = Media::query()->where('mediable_type', Property::class)->whereNotNull('pool_key')->get(['mediable_id', 'pool_key']);
    foreach ($photos->groupBy('mediable_id') as $property => $gallery) {
        foreach ($gallery->groupBy(fn (Media $photo): string => $pool[$photo->pool_key]['category']) as $category => $slots) {
            expect($slots->pluck('pool_key')->unique()->count())
                ->toBe(min($slots->count(), $sizes[$category]), "property {$property}: {$category}");
            $industrialGalleries += $category === 'industrial' && $slots->count() > 2 ? 1 : 0;
        }
    }

    // Every slot of an Industrial listing draws from one 6-photo category: the case a bad step breaks.
    expect($industrialGalleries)->toBeGreaterThan(0);
});
