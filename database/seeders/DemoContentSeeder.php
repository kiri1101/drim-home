<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\Role;
use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use RuntimeException;

/**
 * Demo catalogue for local development and for capturing Nuxt fixtures.
 *
 * Two properties matter as much as the content:
 *
 * - **Deterministic.** Fixtures are committed and must stay diffable, so a
 *   payload *shape* change is visible in review. Random uuids, faker output and
 *   "now" would rewrite every line on every reseed and bury the signal. Uuids
 *   and faker are pinned; Carbon's clock is frozen. Faker resolves relative
 *   dates such as 'now' through strtotime(), which ignores Carbon's frozen
 *   clock, so any date-like column must be set explicitly from Carbon rather
 *   than left to a factory's faker call.
 * - **Skewed.** Listings cluster in a few popular neighbourhoods, as a real
 *   catalogue does. Selectivity drives PostgreSQL's plan choice, so uniformly
 *   distributed data would validate a plan production never runs.
 *
 * Determinism is keyed per entity rather than per run. Every agent and every
 * listing owns a fixed block of uuids and its own faker seed, so a re-run that
 * finds an agent already present, or a run at a different `--count`, leaves the
 * surviving rows byte-identical instead of shifting everything after them.
 *
 * Because the output is deterministic, it cannot be layered over an existing
 * demo catalogue: the pinned uuids would collide. A second run refuses up front
 * and asks for a fresh database; the whole run is one transaction so a failure
 * leaves nothing behind.
 */
class DemoContentSeeder extends Seeder
{
    private const DEFAULT_COUNT = 5000;

    /**
     * Which of the four hot neighbourhoods each of the first six slots in every
     * block of ten listings lands in (60% of listings; the remaining four slots
     * spread over the other neighbourhoods). Interleaved rather than contiguous
     * so location is not correlated with recency.
     *
     * @var list<int>
     */
    private const HOT_PATTERN = [0, 1, 0, 2, 0, 3];

    private const AGENT_COUNT = 25;

    private const AGENT_EMAIL_DOMAIN_LIKE = '%@demo.drymhome.test';

    private const FAKER_SEED = 20261005;

    /** Fixed instant so `created_at` and relative dates do not drift between runs. */
    private const FROZEN_NOW = '2026-10-05 12:00:00';

    /** Uuids reserved per agent or listing; comfortably above the ~15 a listing consumes. */
    private const UUID_BLOCK = 1000;

    private int $count = self::DEFAULT_COUNT;

    private int $uuidCursor = 0;

    /**
     * Set how many listings to create.
     */
    public function setCount(int $count): void
    {
        $this->count = $count;
    }

    /**
     * Seed the demo catalogue.
     *
     * @throws RuntimeException in production, or when a demo catalogue already exists
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoContentSeeder must never run in production.');
        }

        if (Property::query()->whereHas('owner', fn (Builder $owners) => $owners->where('email', 'like', self::AGENT_EMAIL_DOMAIN_LIKE))->exists()) {
            throw new RuntimeException('Demo catalogue already present. Run `php artisan migrate:fresh --seed` first.');
        }

        $this->ensureReferenceData();

        $previousNow = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::parse(self::FROZEN_NOW));
        Str::createUuidsUsing(
            fn (): UuidInterface => Uuid::uuid5(Uuid::NAMESPACE_OID, 'drymhome-demo-'.$this->uuidCursor++),
        );

        try {
            DB::transaction(fn () => $this->seedCatalogue());
        } finally {
            Str::createUuidsNormally();
            Carbon::setTestNow($previousNow);
            // Faker's previous seed is unreadable, so hand back an unseeded generator.
            fake()->seed();
        }
    }

    /**
     * The demo data hangs off roles, property types and the location tree, none
     * of which a test or a fresh database is guaranteed to have.
     */
    private function ensureReferenceData(): void
    {
        if (Role::query()->doesntExist()) {
            $this->call(RoleSeeder::class);
        }

        if (PropertyType::query()->doesntExist()) {
            $this->call(PropertyTypeSeeder::class);
        }

        if (Location::query()->where('type', LocationType::Neighborhood)->doesntExist()) {
            throw new RuntimeException('No neighbourhoods found. Run LocationSeeder before DemoContentSeeder.');
        }
    }

    /**
     * Create the agents and the listings.
     */
    private function seedCatalogue(): void
    {
        $neighbourhoods = Location::query()->where('type', LocationType::Neighborhood)->orderBy('id')->get();
        $propertyTypes = PropertyType::query()->orderBy('id')->get();
        $amenities = Amenity::query()->orderBy('id')->pluck('id')->all();

        $hot = $neighbourhoods->take(4);
        $rest = $neighbourhoods->slice(4)->values();

        $agents = $this->seedAgents(self::AGENT_COUNT);

        for ($i = 0; $i < $this->count; $i++) {
            $this->pin(self::AGENT_COUNT + 1 + $i);

            $agent = $agents[$i % $agents->count()];

            $slot = $i % 10;
            $location = $slot < count(self::HOT_PATTERN)
                ? $hot[self::HOT_PATTERN[$slot] % $hot->count()]
                : $rest[(intdiv($i, 10) + $slot) % max(1, $rest->count())];

            $property = Property::factory()->create([
                'owner_id' => $agent->id,
                'location_id' => $location->id,
                'property_type_id' => $propertyTypes[$i % $propertyTypes->count()]->id,
            ]);

            $property->amenities()->attach(
                array_slice($amenities, $i % 3, 3),
            );

            foreach (range(0, 2 + ($i % 10)) as $position) {
                Media::factory()->create([
                    'mediable_type' => Property::class,
                    'mediable_id' => $property->id,
                    'is_primary' => $position === 0,
                    'order' => $position,
                ]);
            }

            $isSale = $i % 7 === 0;

            MarketActivity::factory()->create([
                'property_id' => $property->id,
                'user_id' => $agent->id,
                'type' => $isSale ? MarketActivityType::SALE : MarketActivityType::RENT,
                'price' => $isSale ? 15_000_000 + ($i % 80) * 1_000_000 : 50_000 + ($i % 20) * 10_000,
                'status' => MarketActivityStatus::ACTIVE,
                'available_from' => Carbon::now()->addDays(($i % 90) + 1)->toDateString(),
                'created_at' => Carbon::now()->subMinutes($i),
            ]);
        }
    }

    /**
     * Agents are looked up by a fixed email so a re-run reuses them instead of
     * colliding on their pinned uuids.
     *
     * @return Collection<int, User>
     */
    private function seedAgents(int $howMany): Collection
    {
        return collect(range(1, $howMany))->map(function (int $n): User {
            $this->pin($n);

            $email = "agent{$n}@demo.drymhome.test";

            $agent = User::query()->where('email', $email)->first()
                ?? User::factory()->create([
                    'email' => $email,
                    'phone' => sprintf('6%08d', $n),
                ]);

            $agent->assignRole('agent');

            TrustScore::query()->firstOrCreate(
                ['user_id' => $agent->id],
                ['score' => 60 + ($n % 40)],
            );

            return $agent;
        });
    }

    /**
     * Gives the entity about to be built its own uuid block and faker seed.
     */
    private function pin(int $slot): void
    {
        $this->uuidCursor = $slot * self::UUID_BLOCK;
        fake()->seed(self::FAKER_SEED + $slot);
    }
}
