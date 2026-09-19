<?php

declare(strict_types=1);

use App\Enums\MarketActivityType;
use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\Country;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use GeoIp2\Database\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function agentUser(): User
{
    return User::factory()->withRole('agent')->create();
}

function renterUser(): User
{
    return User::factory()->withRole('renter')->create();
}

// --- Public Browse ---

it('lists active listings publicly', function () {
    MarketActivity::factory()->active()->count(3)->create();
    MarketActivity::factory()->draft()->count(2)->create();

    $response = $this->getJson('/api/v1/listings');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('shows a single listing publicly', function () {
    $listing = MarketActivity::factory()->active()->create();

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $listing->uuid)
        ->assertJsonPath('data.status', 'active');
});

it('includes property details in listing response', function () {
    $listing = MarketActivity::factory()->active()->create();

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}");

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id', 'type', 'price', 'currency', 'status',
                'property' => ['id', 'title', 'bedrooms', 'property_type', 'location'],
            ],
        ]);
});

// --- Search & Filters ---

it('filters listings by type', function () {
    MarketActivity::factory()->active()->count(2)->create(['type' => MarketActivityType::RENT]);
    MarketActivity::factory()->active()->forSale()->create();

    $response = $this->getJson('/api/v1/listings?type=rent');

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

it('filters listings by price range', function () {
    MarketActivity::factory()->active()->create(['price' => 50000]);
    MarketActivity::factory()->active()->create(['price' => 100000]);
    MarketActivity::factory()->active()->create(['price' => 200000]);

    $response = $this->getJson('/api/v1/listings?min_price=60000&max_price=150000');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters listings by location', function () {
    $location = Location::factory()->create();
    $otherLocation = Location::factory()->create();

    $property1 = Property::factory()->create(['location_id' => $location->id]);
    $property2 = Property::factory()->create(['location_id' => $otherLocation->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property1->id]);
    MarketActivity::factory()->active()->create(['property_id' => $property2->id]);

    $response = $this->getJson("/api/v1/listings?location_id={$location->uuid}");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters listings by property type', function () {
    $type = PropertyType::factory()->create();
    $otherType = PropertyType::factory()->create();

    $property1 = Property::factory()->create(['property_type_id' => $type->id]);
    $property2 = Property::factory()->create(['property_type_id' => $otherType->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property1->id]);
    MarketActivity::factory()->active()->create(['property_id' => $property2->id]);

    $response = $this->getJson("/api/v1/listings?property_type_id={$type->uuid}");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters listings by bedroom count', function () {
    $small = Property::factory()->create(['bedrooms' => 1]);
    $medium = Property::factory()->create(['bedrooms' => 3]);
    $large = Property::factory()->create(['bedrooms' => 5]);

    MarketActivity::factory()->active()->create(['property_id' => $small->id]);
    MarketActivity::factory()->active()->create(['property_id' => $medium->id]);
    MarketActivity::factory()->active()->create(['property_id' => $large->id]);

    $response = $this->getJson('/api/v1/listings?min_bedrooms=2&max_bedrooms=4');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters listings by furnished status', function () {
    $furnished = Property::factory()->furnished()->create();
    $unfurnished = Property::factory()->unfurnished()->create();

    MarketActivity::factory()->active()->create(['property_id' => $furnished->id]);
    MarketActivity::factory()->active()->create(['property_id' => $unfurnished->id]);

    $response = $this->getJson('/api/v1/listings?is_furnished=1');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters listings by amenities', function () {
    $category = AmenityCategory::factory()->create();
    $wifi = Amenity::factory()->create(['amenity_category_id' => $category->id, 'name' => 'WiFi']);
    $parking = Amenity::factory()->create(['amenity_category_id' => $category->id, 'name' => 'Parking']);

    $propertyWithBoth = Property::factory()->create();
    $propertyWithBoth->amenities()->sync([$wifi->id, $parking->id]);

    $propertyWithOne = Property::factory()->create();
    $propertyWithOne->amenities()->sync([$wifi->id]);

    MarketActivity::factory()->active()->create(['property_id' => $propertyWithBoth->id]);
    MarketActivity::factory()->active()->create(['property_id' => $propertyWithOne->id]);

    $response = $this->getJson("/api/v1/listings?amenity_ids[]={$wifi->uuid}&amenity_ids[]={$parking->uuid}");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('sorts listings by price ascending', function () {
    MarketActivity::factory()->active()->create(['price' => 100000]);
    MarketActivity::factory()->active()->create(['price' => 50000]);

    $response = $this->getJson('/api/v1/listings?sort_by=price&sort_direction=asc');

    $response->assertOk();
    $data = $response->json('data');
    expect((float) $data[0]['price'])->toBeLessThanOrEqual((float) $data[1]['price']);
});

it('paginates listings', function () {
    MarketActivity::factory()->active()->count(20)->create();

    $response = $this->getJson('/api/v1/listings?per_page=5');

    $response->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonStructure(['meta' => ['current_page', 'last_page', 'per_page', 'total']]);
});

// --- Agent Listings CRUD ---

it('creates a listing as agent', function () {
    $agent = agentUser();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.type', 'rent')
        ->assertJsonPath('data.currency.iso_code', 'XAF')
        ->assertJsonPath('data.country.iso_code', 'CM');

    $this->assertDatabaseHas('market_activities', [
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => 'draft',
        'visit_fee' => '3000.00',
    ]);
});

it('requires agent role to create a listing', function () {
    $renter = renterUser();

    $response = $this->actingAs($renter)->postJson('/api/v1/listings', [
        'property_id' => fake()->uuid(),
        'type' => 'rent',
        'price' => 50000,
    ]);

    $response->assertForbidden();
});

it('lists agent own listings', function () {
    $agent = agentUser();
    MarketActivity::factory()->count(3)->create(['user_id' => $agent->id]);
    MarketActivity::factory()->count(2)->create(); // other agent's

    $response = $this->actingAs($agent)->getJson('/api/v1/my-listings');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('updates a listing', function () {
    $agent = agentUser();
    $listing = MarketActivity::factory()->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->putJson("/api/v1/listings/{$listing->uuid}", [
        'price' => 85000,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.price', '85000.00');
});

it('forbids updating another agents listing', function () {
    $agent = agentUser();
    $other = agentUser();
    $listing = MarketActivity::factory()->create(['user_id' => $other->id]);

    $response = $this->actingAs($agent)->putJson("/api/v1/listings/{$listing->uuid}", [
        'price' => 1,
    ]);

    $response->assertForbidden();
});

it('publishes a draft listing', function () {
    // publishingEnabled(): agent accounts cannot publish until an admin approves
    // them (audit #25), so a bare agent would get 403 AGENT_NOT_APPROVED here.
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/publish");

    $response->assertOk()
        ->assertJsonPath('data.status', 'active');

    $this->assertDatabaseHas('market_activities', [
        'id' => $listing->id,
        'status' => 'active',
    ]);
});

it('archives a listing', function () {
    $agent = agentUser();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/archive");

    $response->assertOk()
        ->assertJsonPath('data.status', 'archived');
});

it('deletes a listing', function () {
    $agent = agentUser();
    $listing = MarketActivity::factory()->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->deleteJson("/api/v1/listings/{$listing->uuid}");

    $response->assertNoContent();
    $this->assertSoftDeleted('market_activities', ['id' => $listing->id]);
});

it('forbids deleting another agents listing', function () {
    $agent = agentUser();
    $other = agentUser();
    $listing = MarketActivity::factory()->create(['user_id' => $other->id]);

    $response = $this->actingAs($agent)->deleteJson("/api/v1/listings/{$listing->uuid}");

    $response->assertForbidden();
});

// --- Geo-fence (Phase 5.5 Commit C) ---

function stubListingGeoIpReader(?string $iso): void
{
    if ($iso === null) {
        app()->instance(Reader::class, new class
        {
            public function country(string $ip): mixed
            {
                throw new RuntimeException('no reader');
            }
        });

        return;
    }

    app()->instance(Reader::class, new class($iso)
    {
        public function __construct(private string $iso) {}

        public function country(string $ip): object
        {
            $iso = $this->iso;

            return new class($iso)
            {
                public object $country;

                public function __construct(string $iso)
                {
                    $this->country = new class($iso)
                    {
                        public ?string $isoCode;

                        public function __construct(string $iso)
                        {
                            $this->isoCode = $iso;
                        }
                    };
                }
            };
        }
    });
}

it('geo-fences authenticated non-admin users to their profile country', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    MarketActivity::factory()->active()->count(2)->create(['country_id' => $cm->id]);
    MarketActivity::factory()->active()->count(3)->create(['country_id' => $td->id]);

    $renter = User::factory()->withRole('renter')->inCountry($cm)->create();
    Sanctum::actingAs($renter);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('shows all listings to authenticated admins regardless of profile country', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    MarketActivity::factory()->active()->count(2)->create(['country_id' => $cm->id]);
    MarketActivity::factory()->active()->count(3)->create(['country_id' => $td->id]);

    $admin = User::factory()->withRole('admin')->inCountry($cm)->create();
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonCount(5, 'data');
});

it('geo-fences guests to the country inferred from the request IP', function () {
    stubListingGeoIpReader('TD');

    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    MarketActivity::factory()->active()->count(2)->create(['country_id' => $cm->id]);
    MarketActivity::factory()->active()->count(3)->create(['country_id' => $td->id]);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('shows all listings to guests when IP inference cannot resolve a country', function () {
    stubListingGeoIpReader(null);

    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    MarketActivity::factory()->active()->count(2)->create(['country_id' => $cm->id]);
    MarketActivity::factory()->active()->count(3)->create(['country_id' => $td->id]);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonCount(5, 'data');
});

it('does not geo-fence the single-listing show endpoint', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    $listing = MarketActivity::factory()->active()->create(['country_id' => $td->id]);
    $renter = User::factory()->withRole('renter')->inCountry($cm)->create();
    Sanctum::actingAs($renter);

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $listing->uuid);
});
