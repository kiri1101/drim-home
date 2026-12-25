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
use Database\Seeders\Support\DemoPhotoPool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use RuntimeException;

class DemoContentSeeder extends Seeder
{
    private const DEFAULT_COUNT = 5000;

    private const HOT_PATTERN = [0, 1, 0, 2, 0, 3];

    private const AGENT_COUNT = 25;

    private const AGENT_EMAIL_DOMAIN_LIKE = '%@demo.drymhome.test';

    private const AGENT_PLAN_SLUG = 'agent-pro';

    private const AGENTS_WITHOUT_TRUST = [6, 13, 22];

    private const AGENCY_NAMES = [
        'Wouri Immobilier',
        'Akwa Prestige Habitat',
        'Littoral Homes',
        'Bonapriso Résidences',
        'Douala Clés en Main',
        'Makepe Location Services',
        'Agence du Plateau',
    ];

    private const BIOS = [
        'Agent immobilier à Douala depuis plus de dix ans, spécialisé dans les appartements meublés.',
        'Je vous accompagne de la première visite à la remise des clés, sans frais cachés.',
        'Location et vente de maisons familiales dans les quartiers résidentiels de Douala.',
        'Studios et chambres pour étudiants et jeunes actifs, visites possibles le week-end.',
        'Bureaux, commerces et entrepôts : je connais chaque zone d’activité de la ville.',
    ];

    private const TYPE_NOUNS = [
        'Chambre simple' => 'Chambre simple',
        'Chambre moderne' => 'Chambre moderne',
        'Studio' => 'Studio',
        'Apartment' => 'Appartement',
        'House' => 'Maison',
        'Land' => 'Terrain',
        'Commercial' => 'Local commercial',
        'Industrial' => 'Entrepôt',
    ];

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

    private const FIXED_BEDROOMS = [
        'Chambre simple' => 1,
        'Chambre moderne' => 1,
        'Studio' => 0,
        'Land' => 0,
        'Commercial' => 0,
        'Industrial' => 0,
    ];

    private const FAKER_SEED = 20261005;

    private const FROZEN_NOW = '2026-10-05 12:00:00';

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
            fake()->seed();
        }
    }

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

    private function seedCatalogue(Plan $plan): void
    {
        $neighbourhoods = Location::query()->where('type', LocationType::Neighborhood)->orderBy('id')->get();
        [$modernRooms, $propertyTypes] = PropertyType::query()->orderBy('id')->get()
            ->partition(fn (PropertyType $type): bool => $type->name === 'Chambre moderne');
        $propertyTypes = $propertyTypes->values();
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

            if ($propertyType->name === 'Chambre simple' && intdiv($i, $propertyTypes->count()) % 2 === 1) {
                $propertyType = $modernRooms->first() ?? $propertyType;
            }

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

    private function seedAgents(int $howMany, Plan $plan): Collection
    {
        return collect(range(1, $howMany))->map(function (int $n) use ($plan): User {
            $this->pin($n);

            return User::query()->where('email', $this->agentEmail($n))->first()
                ?? $this->createAgent($n, $plan);
        });
    }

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

    private function describeProfile(Profile $profile, int $n): void
    {
        $profile->update([
            'agency_name' => $n % 4 === 0 ? null : self::AGENCY_NAMES[$n % count(self::AGENCY_NAMES)],
            'bio' => $n % 3 === 0 ? null : self::BIOS[$n % count(self::BIOS)],
        ]);
    }

    private function trustScoreFor(int $n): string
    {
        $fraction = $n % 4 === 0 ? 0 : (($n * 37) % 100) / 100;

        return sprintf('%.2f', 60 + ($n % 40) + $fraction);
    }

    private function seedPropertyMedia(Property $property, PropertyType $propertyType, int $i): void
    {
        $mediaCount = 3 + ($i % 10);
        $hasVideo = $i % 8 === 3;
        $cover = $this->coverPosition($i, $mediaCount, $hasVideo);

        for ($position = 0; $position < $mediaCount; $position++) {
            $isVideo = $hasVideo && $position === 0;
            $caption = $isVideo ? 'Visite en vidéo' : $this->captionFor($propertyType, $position);
            $photo = $isVideo ? null : DemoPhotoPool::pick($propertyType->name, $caption, $i, $position);

            $factory = $isVideo ? Media::factory()->video() : Media::factory();

            $factory->create([
                'mediable_type' => Property::class,
                'mediable_id' => $property->id,
                'url' => "properties/{$property->uuid}/{$position}.".($isVideo ? 'mp4' : 'jpg'),
                'alt_text' => $caption,
                'is_primary' => $position === $cover,
                'order' => $position,
                'pool_key' => $photo['key'] ?? null,
                'processed_at' => $isVideo ? null : Carbon::now(),
                'width' => $photo['width'] ?? null,
                'height' => $photo['height'] ?? null,
            ]);
        }
    }

    private function coverPosition(int $i, int $mediaCount, bool $hasVideo): int
    {
        if ($hasVideo && $i % 16 === 3) {
            return 0;
        }

        $cover = ($i * 3) % $mediaCount;

        return $hasVideo && $cover === 0 ? 1 : $cover;
    }

    private function titleFor(PropertyType $propertyType, Location $location, int $i): string
    {
        $noun = self::TYPE_NOUNS[$propertyType->name] ?? $propertyType->name;

        return sprintf(self::TITLE_PATTERNS[$i % count(self::TITLE_PATTERNS)], $noun, $location->name);
    }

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

    private function captionFor(PropertyType $propertyType, int $position): string
    {
        if (in_array($propertyType->name, ['Land', 'Commercial', 'Industrial'], true)) {
            return sprintf('Vue %d', $position + 1);
        }

        return self::PHOTO_CAPTIONS[$position % count(self::PHOTO_CAPTIONS)];
    }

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

    private function pin(int $slot): void
    {
        $this->uuidCursor = $slot * self::UUID_BLOCK;
        fake()->seed(self::FAKER_SEED + $slot);
        fake()->unique(true);
    }
}
