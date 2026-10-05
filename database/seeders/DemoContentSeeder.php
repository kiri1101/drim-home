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
use App\Models\Role;
use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
 *   "now" would rewrite every line on every reseed and bury the signal. All
 *   three are pinned here.
 * - **Skewed.** Listings cluster in a few popular neighbourhoods, as a real
 *   catalogue does. Selectivity drives PostgreSQL's plan choice, so uniformly
 *   distributed data would validate a plan production never runs.
 *
 * Determinism is keyed per entity rather than per run. Every agent and every
 * listing owns a fixed block of uuids and its own faker seed, so a re-run that
 * finds an agent already present, or a run at a different `--count`, leaves the
 * surviving rows byte-identical instead of shifting everything after them.
 */
class DemoContentSeeder extends Seeder
{
    private const DEFAULT_COUNT = 5000;

    /** Share of listings landing in the busiest neighbourhoods. */
    private const HOT_SHARE = 0.6;

    private const AGENT_COUNT = 25;

    private const FAKER_SEED = 20261005;

    /** Fixed instant so `created_at` and relative dates do not drift between runs. */
    private const FROZEN_NOW = '2026-10-05 12:00:00';

    /** Uuids reserved per agent or listing; comfortably above the ~15 a listing consumes. */
    private const UUID_BLOCK = 1000;

    private int $count = self::DEFAULT_COUNT;

    private int $uuidCursor = 0;

    public function setCount(int $count): void
    {
        $this->count = $count;
    }

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoContentSeeder must never run in production.');
        }

        $this->ensureReferenceData();

        Carbon::setTestNow(Carbon::parse(self::FROZEN_NOW));
        Str::createUuidsUsing(
            fn (): UuidInterface => Uuid::uuid5(Uuid::NAMESPACE_OID, 'drymhome-demo-'.$this->uuidCursor++),
        );

        try {
            $this->seedCatalogue();
        } finally {
            Str::createUuidsNormally();
            Carbon::setTestNow();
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

        if (Location::query()->whereNotNull('parent_id')->doesntExist()) {
            throw new RuntimeException('No neighbourhoods found. Run LocationSeeder before DemoContentSeeder.');
        }
    }

    private function seedCatalogue(): void
    {
        $neighbourhoods = Location::query()->whereNotNull('parent_id')->orderBy('id')->get();
        $propertyTypes = PropertyType::query()->orderBy('id')->get();
        $amenities = Amenity::query()->orderBy('id')->pluck('id')->all();

        $hot = $neighbourhoods->take(4);
        $rest = $neighbourhoods->slice(4)->values();

        $agents = $this->seedAgents(self::AGENT_COUNT);

        for ($i = 0; $i < $this->count; $i++) {
            $this->pin(self::AGENT_COUNT + 1 + $i);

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

            foreach (range(0, 2 + ($i % 10)) as $position) {
                Media::factory()->create([
                    'mediable_type' => Property::class,
                    'mediable_id' => $property->id,
                    'is_primary' => $position === 0,
                    'order' => $position,
                ]);
            }

            $isSale = $i % 5 === 0;

            MarketActivity::factory()->create([
                'property_id' => $property->id,
                'user_id' => $agent->id,
                'type' => $isSale ? MarketActivityType::SALE : MarketActivityType::RENT,
                'price' => $isSale ? 15_000_000 + ($i % 80) * 1_000_000 : 50_000 + ($i % 20) * 10_000,
                'status' => MarketActivityStatus::ACTIVE,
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
