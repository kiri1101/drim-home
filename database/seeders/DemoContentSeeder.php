<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\GrantSource;
use App\Enums\LocationType;
use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Amenity;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\Role;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Media\MediaPipeline;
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
 * Three properties matter as much as the content:
 *
 * - **Production-shaped.** Fixtures captured from this data type the frontend,
 *   so every row must look like one production would hold. Photos are
 *   *processed* images: `url` is the relative upload path, which
 *   {@see MediaPipeline} deletes after processing, so `variants` is the only
 *   servable image and a frontend built on `url` would break in production.
 *   Agents are verified, cleared to publish and entitled to unlimited listings,
 *   as a real agent with this many live listings would be. A minority of
 *   listings carry a video, a cover that is not the first upload, no
 *   availability date, and agents with no trust score yet — the shapes a
 *   frontend must render and that tidy demo data would otherwise never show.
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
 * An agent found from a previous run is reused **untouched**: verification,
 * publishing clearance, entitlement, profile details and trust score are
 * written when the agent is created and never again, because each of them is
 * something an admin can change (the #105 rule). The one thing a reused agent
 * must have is a profile; one without is refused rather than repaired (see
 * {@see self::assertReusableAgents()}).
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

    /**
     * The plan every demo agent is granted. Each agent holds count/25 live
     * listings — 200 at the default size — against the free plan's two, so
     * without it `listings:enforce-quota` would return the whole demo feed to
     * draft wherever the scheduler runs.
     */
    private const AGENT_PLAN_SLUG = 'agent-pro';

    /**
     * Agents seeded without a TrustScore row, so fixtures carry `trust: null`:
     * the real state of an agent nobody has reviewed yet.
     *
     * @var list<int>
     */
    private const AGENTS_WITHOUT_TRUST = [6, 13, 22];

    /** @var list<string> */
    private const AGENCY_NAMES = [
        'Wouri Immobilier',
        'Akwa Prestige Habitat',
        'Littoral Homes',
        'Bonapriso Résidences',
        'Douala Clés en Main',
        'Makepe Location Services',
        'Agence du Plateau',
    ];

    /** @var list<string> */
    private const BIOS = [
        'Agent immobilier à Douala depuis plus de dix ans, spécialisé dans les appartements meublés.',
        'Je vous accompagne de la première visite à la remise des clés, sans frais cachés.',
        'Location et vente de maisons familiales dans les quartiers résidentiels de Douala.',
        'Studios et chambres pour étudiants et jeunes actifs, visites possibles le week-end.',
        'Bureaux, commerces et entrepôts : je connais chaque zone d’activité de la ville.',
    ];

    /**
     * French nouns for the seeded property types. Titles are written in French
     * whatever language the reference data is in (#166).
     */
    private const TYPE_NOUNS = [
        'Room' => 'Chambre',
        'Studio' => 'Studio',
        'Apartment' => 'Appartement',
        'House' => 'Maison',
        'Land' => 'Terrain',
        'Commercial' => 'Local commercial',
        'Industrial' => 'Entrepôt',
    ];

    /** "What, and where" — the shape agents actually write. No elision traps: always "à". */
    private const TITLE_PATTERNS = [
        '%s à %s',
        '%s à %s, proche des commodités',
        '%s à %s, rue calme',
        '%s à %s, accès facile',
    ];

    private const RESIDENTIAL_SENTENCES = [
        'Lumineux et bien ventilé, avec de grandes ouvertures sur l’extérieur.',
        'Cuisine équipée et rangements dans chaque pièce.',
        'Eau courante et compteur prépayé au nom du locataire.',
        'Quartier calme, à quelques minutes à pied des commerces.',
        'Accès fermé et gardien présent la nuit.',
        'Carrelage neuf et peinture refaite récemment.',
        'Proche d’un axe de taxis et des écoles du quartier.',
        'Balcon ou cour selon l’étage, pratique pour sécher le linge.',
        'Visite possible en semaine et le samedi matin.',
        'Entretien des parties communes compris dans le loyer.',
        'Groupe électrogène partagé pour les coupures.',
        'Stationnement possible dans la cour fermée.',
    ];

    private const LAND_SENTENCES = [
        'Terrain plat, accessible par une route praticable toute l’année.',
        'Bornage récent, documents disponibles à la visite.',
        'Adapté à un projet résidentiel ou à un petit immeuble.',
    ];

    private const COMMERCIAL_SENTENCES = [
        'Grande façade visible depuis la route, fort passage.',
        'Arrivée électrique triphasée et point d’eau.',
        'Accès facile pour les livraisons, stationnement à proximité.',
    ];

    private const PHOTO_CAPTIONS = [
        'Façade', 'Séjour', 'Cuisine', 'Chambre', 'Salle de bain', 'Vue depuis la fenêtre',
        'Entrée', 'Couloir', 'Balcon', 'Cour', 'Détail des finitions', 'Extérieur',
    ];

    /**
     * Property types whose bedroom count is a fixed fact rather than a variable.
     * Non-residential types have none; a studio's one room is not a bedroom.
     *
     * @var array<string, int>
     */
    private const FIXED_BEDROOMS = [
        'Room' => 1,
        'Studio' => 0,
        'Land' => 0,
        'Commercial' => 0,
        'Industrial' => 0,
    ];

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
     * Every refusal happens before the first write, so a refused run leaves the
     * database exactly as it found it.
     *
     * @throws RuntimeException in production, when a demo catalogue already
     *                          exists, when a reused agent has no profile, or
     *                          when reference data is missing
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoContentSeeder must never run in production.');
        }

        if (Property::query()->whereHas('owner', fn (Builder $owners) => $owners->where('email', 'like', self::AGENT_EMAIL_DOMAIN_LIKE))->exists()) {
            throw new RuntimeException('Demo catalogue already present. Run `php artisan migrate:fresh --seed` first.');
        }

        $this->assertReusableAgents();
        $plan = $this->ensureReferenceData();

        $previousNow = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::parse(self::FROZEN_NOW));
        Str::createUuidsUsing(
            fn (): UuidInterface => Uuid::uuid5(Uuid::NAMESPACE_OID, 'drymhome-demo-'.$this->uuidCursor++),
        );

        try {
            DB::transaction(fn () => $this->seedCatalogue($plan));
        } finally {
            Str::createUuidsNormally();
            Carbon::setTestNow($previousNow);
            // Faker's previous seed is unreadable, so hand back an unseeded generator.
            fake()->seed();
        }
    }

    /**
     * Refuse to reuse a demo agent that has lost its profile.
     *
     * Reused agents are never modified, so one without a profile would stay
     * that way: no agency or avatar on the agent card, and — because
     * `publishing_enabled_at` lives on the profile — a 404 from every public
     * agent route. That is how the dev database once held 25 demo agents and
     * zero profiles. `profiles.avatar_media_id` references `media`, so a
     * `TRUNCATE media … CASCADE` (a natural way to clear demo listings) empties
     * `profiles` too while leaving the users behind.
     *
     * @throws RuntimeException
     */
    private function assertReusableAgents(): void
    {
        $profileless = User::query()
            ->where('email', 'like', self::AGENT_EMAIL_DOMAIN_LIKE)
            ->whereDoesntHave('profile')
            ->orderBy('email')
            ->pluck('email');

        if ($profileless->isNotEmpty()) {
            throw new RuntimeException(
                "Demo agents without a profile: {$profileless->implode(', ')}. "
                .'A reused agent is never modified, so it cannot be repaired here. '
                .'Run `php artisan migrate:fresh --seed` first.',
            );
        }
    }

    /**
     * The demo data hangs off roles, property types, the location tree and the
     * agent plan, none of which a test or a fresh database is guaranteed to have.
     *
     * Checks that refuse come before the seeders that write, so a refusal leaves
     * nothing behind.
     *
     * @throws RuntimeException
     */
    private function ensureReferenceData(): Plan
    {
        if (Location::query()->where('type', LocationType::Neighborhood)->doesntExist()) {
            throw new RuntimeException('No neighbourhoods found. Run LocationSeeder before DemoContentSeeder.');
        }

        $plan = Plan::query()->where('slug', self::AGENT_PLAN_SLUG)->first();

        if ($plan === null) {
            throw new RuntimeException('Plan '.self::AGENT_PLAN_SLUG.' not found. Run PlanSeeder before DemoContentSeeder.');
        }

        if (Role::query()->doesntExist()) {
            $this->call(RoleSeeder::class);
        }

        if (PropertyType::query()->doesntExist()) {
            $this->call(PropertyTypeSeeder::class);
        }

        return $plan;
    }

    /**
     * Create the agents and the listings.
     */
    private function seedCatalogue(Plan $plan): void
    {
        $neighbourhoods = Location::query()->where('type', LocationType::Neighborhood)->orderBy('id')->get();
        $propertyTypes = PropertyType::query()->orderBy('id')->get();
        $amenities = Amenity::query()->orderBy('id')->pluck('id')->all();

        $hot = $neighbourhoods->take(4);
        $rest = $neighbourhoods->slice(4)->values();

        $agents = $this->seedAgents(self::AGENT_COUNT, $plan);

        for ($i = 0; $i < $this->count; $i++) {
            $this->pin(self::AGENT_COUNT + 1 + $i);

            $agent = $agents[$i % $agents->count()];

            $slot = $i % 10;
            $location = $slot < count(self::HOT_PATTERN)
                ? $hot[self::HOT_PATTERN[$slot] % $hot->count()]
                : $rest[(intdiv($i, 10) + $slot) % max(1, $rest->count())];

            $propertyType = $propertyTypes[$i % $propertyTypes->count()];

            $property = Property::factory()->create([
                'owner_id' => $agent->id,
                'location_id' => $location->id,
                'property_type_id' => $propertyType->id,
                'title' => $this->titleFor($propertyType, $location, $i),
                'description' => $this->descriptionFor($propertyType, $i),
                ...$this->roomsFor($propertyType),
            ]);

            $property->amenities()->attach($this->amenitiesFor($i, $amenities));

            $this->seedPropertyMedia($property, $propertyType, $i);

            /*
             * Property type rotates on `$i % 7`, so any sale rule that is a
             * function of `$i % 7` alone (`$i % 7 === 0`) puts every sale on one
             * type. Comparing the type slot with the *block* number
             * `intdiv($i, 7) % 7` instead gives each type exactly one sale in
             * seven of its own listings, and the period (49) shares no factor
             * with the agent (25) or hot-slot (10) cycles.
             */
            $isSale = intdiv($i, 7) % 7 === $i % 7;

            MarketActivity::factory()->create([
                'property_id' => $property->id,
                'user_id' => $agent->id,
                'type' => $isSale ? MarketActivityType::SALE : MarketActivityType::RENT,
                'price' => $isSale ? 15_000_000 + ($i % 80) * 1_000_000 : 50_000 + ($i % 20) * 10_000,
                'status' => MarketActivityStatus::ACTIVE,
                'available_from' => $this->availableFrom($i),
                'created_at' => Carbon::now()->subMinutes($i),
            ]);
        }
    }

    /**
     * Agents are looked up by a fixed email so a re-run reuses them instead of
     * colliding on their pinned uuids. A reused agent is returned as found.
     *
     * @return Collection<int, User>
     */
    private function seedAgents(int $howMany, Plan $plan): Collection
    {
        return collect(range(1, $howMany))->map(function (int $n) use ($plan): User {
            $this->pin($n);

            return User::query()->where('email', $this->agentEmail($n))->first()
                ?? $this->createAgent($n, $plan);
        });
    }

    /**
     * A new agent in the state a real, active agent is in: identity approved,
     * cleared to publish, and on a plan that covers their live listings.
     *
     * The verification is created directly rather than through
     * `UserFactory::identityVerified()`, whose `approved()` state creates a
     * reviewer User for every agent; `reviewed_by` is nullable, so the demo
     * leaves it empty instead of minting 25 phantom admins.
     */
    private function createAgent(int $n, Plan $plan): User
    {
        $agent = User::factory()->publishingEnabled()->create([
            'email' => $this->agentEmail($n),
            'phone' => sprintf('6%08d', $n),
        ]);

        $agent->assignRole('agent');

        IdentityVerification::factory()->approved()->create([
            'user_id' => $agent->id,
            'reviewed_by' => null,
        ]);

        UserGrant::factory()->create([
            'user_id' => $agent->id,
            'plan_id' => $plan->id,
            'source' => GrantSource::MANUAL,
            'granted_at' => Carbon::now(),
            'expires_at' => Carbon::now()->addYears(10),
            'reason' => 'Demo catalogue agent: unlimited live listings.',
        ]);

        $this->describeProfile($agent->profile, $n);

        if (! in_array($n, self::AGENTS_WITHOUT_TRUST, true)) {
            $reviews = $n % 15;

            TrustScore::factory()->create([
                'user_id' => $agent->id,
                'score' => $this->trustScoreFor($n),
                'total_reviews' => $reviews,
                'avg_rating' => $reviews === 0 ? null : sprintf('%.2f', 3 + ($n % 20) / 10),
                'last_computed_at' => Carbon::now(),
            ]);
        }

        return $agent;
    }

    /**
     * Agency, bio and avatar on overlapping subsets (every fourth agent is
     * independent, every third has no bio, every other has no avatar), so the
     * fixtures hold each combination the agent card has to lay out.
     */
    private function describeProfile(Profile $profile, int $n): void
    {
        $profile->update([
            'agency_name' => $n % 4 === 0 ? null : self::AGENCY_NAMES[$n % count(self::AGENCY_NAMES)],
            'bio' => $n % 3 === 0 ? null : self::BIOS[$n % count(self::BIOS)],
        ]);

        if ($n % 2 === 0) {
            return;
        }

        $avatar = Media::factory()->create([
            'mediable_type' => Profile::class,
            'mediable_id' => $profile->id,
            'url' => "avatars/{$profile->uuid}/avatar.jpg",
            'alt_text' => 'Photo de profil',
            'is_primary' => false,
            'order' => 0,
            'processed_at' => Carbon::now(),
            'width' => 800,
            'height' => 800,
        ]);

        // Not mass-assignable: in the app only the upload endpoint sets it (#135).
        $profile->forceFill(['avatar_media_id' => $avatar->id])->save();
    }

    /**
     * Mostly fractional scores, as the recompute produces, with every fourth
     * agent on a whole number.
     */
    private function trustScoreFor(int $n): string
    {
        $fraction = $n % 4 === 0 ? 0 : (($n * 37) % 100) / 100;

        return sprintf('%.2f', 60 + ($n % 40) + $fraction);
    }

    /**
     * A listing's photos, in the shape production holds once the queue has
     * processed them.
     *
     * `order` follows upload position, while the cover moves around (see
     * {@see self::coverPosition()}). One listing in eight leads with a video,
     * which MediaService accepts and never processes, so it has no dimensions
     * and no variants.
     */
    private function seedPropertyMedia(Property $property, PropertyType $propertyType, int $i): void
    {
        $mediaCount = 3 + ($i % 10);
        $hasVideo = $i % 8 === 3;
        $cover = $this->coverPosition($i, $mediaCount, $hasVideo);

        for ($position = 0; $position < $mediaCount; $position++) {
            $isVideo = $hasVideo && $position === 0;
            $portrait = ($i + $position) % 4 === 1;

            $factory = $isVideo ? Media::factory()->video() : Media::factory();

            $factory->create([
                'mediable_type' => Property::class,
                'mediable_id' => $property->id,
                'url' => "properties/{$property->uuid}/{$position}.".($isVideo ? 'mp4' : 'jpg'),
                'alt_text' => $isVideo ? 'Visite en vidéo' : $this->captionFor($propertyType, $position),
                'is_primary' => $position === $cover,
                'order' => $position,
                'processed_at' => $isVideo ? null : Carbon::now(),
                'width' => $isVideo ? null : ($portrait ? 1200 : 1600),
                'height' => $isVideo ? null : ($portrait ? 1600 : 1200),
            ]);
        }
    }

    /**
     * Which upload is the cover.
     *
     * Varied per listing so the cover is usually NOT the first upload, as when
     * an agent picks one. If it always were, the cover would also be the lowest
     * id and `order` 0, and any ordering bug that only shows when cover and
     * upload order disagree would be invisible in the demo data — which is
     * exactly how a cover-ordering bug once hid. Half the listings that lead
     * with a video keep it as the cover, as MediaService leaves it when nobody
     * changes it; the rest move the cover onto a photo.
     */
    private function coverPosition(int $i, int $mediaCount, bool $hasVideo): int
    {
        if ($hasVideo && $i % 16 === 3) {
            return 0;
        }

        $cover = ($i * 3) % $mediaCount;

        return $hasVideo && $cover === 0 ? 1 : $cover;
    }

    /**
     * A French title: what the property is, and where.
     */
    private function titleFor(PropertyType $propertyType, Location $location, int $i): string
    {
        $noun = self::TYPE_NOUNS[$propertyType->name] ?? $propertyType->name;

        return sprintf(self::TITLE_PATTERNS[$i % count(self::TITLE_PATTERNS)], $noun, $location->name);
    }

    /**
     * Three distinct sentences from the bank that fits the type. On the
     * twelve-sentence bank, offsets 0, 4 and 8 can never collide.
     */
    private function descriptionFor(PropertyType $propertyType, int $i): string
    {
        $bank = match ($propertyType->name) {
            'Land' => self::LAND_SENTENCES,
            'Commercial', 'Industrial' => self::COMMERCIAL_SENTENCES,
            default => self::RESIDENTIAL_SENTENCES,
        };

        if (count($bank) <= 3) {
            return implode(' ', $bank);
        }

        $size = count($bank);

        return implode(' ', [$bank[$i % $size], $bank[($i + 4) % $size], $bank[($i + 8) % $size]]);
    }

    /**
     * Alt text by upload position. Land and business premises get a neutral
     * caption — "Cuisine" on a plot of land would be nonsense.
     */
    private function captionFor(PropertyType $propertyType, int $position): string
    {
        if (in_array($propertyType->name, ['Land', 'Commercial', 'Industrial'], true)) {
            return sprintf('Vue %d', $position + 1);
        }

        return self::PHOTO_CAPTIONS[$position % count(self::PHOTO_CAPTIONS)];
    }

    /**
     * Bedrooms (and, for land, every room) where the property type fixes them;
     * otherwise the factory's values stand.
     *
     * @return array<string, int|bool>
     */
    private function roomsFor(PropertyType $propertyType): array
    {
        if ($propertyType->name === 'Land') {
            return ['bedrooms' => 0, 'bathrooms' => 0, 'toilets' => 0, 'is_furnished' => false];
        }

        if (array_key_exists($propertyType->name, self::FIXED_BEDROOMS)) {
            return ['bedrooms' => self::FIXED_BEDROOMS[$propertyType->name]];
        }

        return [];
    }

    /**
     * Zero to five amenities, starting at a different one each listing, so every
     * amenity is used and an amenity filter has something to find.
     *
     * @param  list<int>  $amenities
     * @return list<int>
     */
    private function amenitiesFor(int $i, array $amenities): array
    {
        $total = count($amenities);
        $howMany = min($i % 6, $total);

        if ($howMany === 0) {
            return [];
        }

        $start = ($i * 7) % $total;

        return array_map(
            fn (int $offset): int => $amenities[($start + $offset) % $total],
            range(0, $howMany - 1),
        );
    }

    /**
     * Mostly a future date; one listing in nine has none and one in nine a date
     * already past — both of which the client shows as available now.
     */
    private function availableFrom(int $i): ?string
    {
        return match ($i % 9) {
            0 => null,
            1 => Carbon::now()->subDays(($i % 30) + 1)->toDateString(),
            default => Carbon::now()->addDays(($i % 90) + 1)->toDateString(),
        };
    }

    private function agentEmail(int $n): string
    {
        return "agent{$n}@demo.drymhome.test";
    }

    /**
     * Gives the entity about to be built its own uuid block and faker seed.
     *
     * Faker's `unique()` remembers every value it has handed out in this
     * process, and a remembered value makes it draw again — which shifts every
     * later draw. Factories call it (UserFactory's email and phone, the
     * verification's document number), so without the reset an agent created a
     * second time in one process comes out different from the first. Clearing
     * it here keeps each entity a function of its own seed alone.
     */
    private function pin(int $slot): void
    {
        $this->uuidCursor = $slot * self::UUID_BLOCK;
        fake()->seed(self::FAKER_SEED + $slot);
        fake()->unique(true);
    }
}
