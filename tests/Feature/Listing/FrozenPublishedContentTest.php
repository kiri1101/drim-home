<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Models\UserGrant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    Storage::fake('local');
});

function frozenAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

/**
 * @return array{0: Property, 1: MarketActivity}
 */
function propertyWithListing(User $agent, string $state = 'active'): array
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $listing = MarketActivity::factory()->{$state}()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    return [$property, $listing];
}

// ---- The listing itself -----------------------------------------------------

it('refuses to edit a live listing, with a code the client can act on', function () {
    $agent = frozenAgent();
    [, $listing] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->putJson("/api/v1/listings/{$listing->uuid}", ['price' => 999_999])
        ->assertForbidden()
        // A bare 403 cannot be told apart from "not yours", and only one of the
        // two is worth showing an "unpublish to edit" button for.
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');
});

it('allows the edit once the listing is unpublished', function () {
    $agent = frozenAgent();
    [, $listing] = propertyWithListing($agent, 'draft');

    $this->actingAs($agent)
        ->putJson("/api/v1/listings/{$listing->uuid}", ['price' => 120_000])
        ->assertOk();
});

it('refuses to delete a live listing', function () {
    // The most complete form of the same problem: a renter holding a booking
    // would find the thing they booked simply gone.
    $agent = frozenAgent();
    [, $listing] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->deleteJson("/api/v1/listings/{$listing->uuid}")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');
});

// ---- The property, which is where the bait-and-switch actually walks through -

it('freezes the property while any of its listings is live', function () {
    /*
     * Media hangs off the property and the renter-facing payload embeds the whole
     * property — title, rooms, amenities, photos. Freezing only the listing would
     * leave every one of those editable underneath it.
     */
    $agent = frozenAgent();
    [$property] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->putJson("/api/v1/properties/{$property->uuid}", ['title' => 'Something else entirely'])
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');
});

it('frees the property once every listing on it is down', function () {
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->draft()->count(2)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)
        ->putJson("/api/v1/properties/{$property->uuid}", ['title' => 'Renamed'])
        ->assertOk();
});

it('stays frozen while a sibling listing on the same property is still live', function () {
    // One live listing among several is exactly as freezing as all of them.
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->draft()->create(['user_id' => $agent->id, 'property_id' => $property->id]);
    MarketActivity::factory()->active()->create(['user_id' => $agent->id, 'property_id' => $property->id]);

    $this->actingAs($agent)
        ->putJson("/api/v1/properties/{$property->uuid}", ['title' => 'Renamed'])
        ->assertForbidden();
});

// ---- Media ------------------------------------------------------------------

it('refuses to attach a photo to a live listing’s property', function () {
    // Attaching authorizes `update` on the property, so one rule stops both the
    // title being rewritten and the photos being swapped.
    $agent = frozenAgent();
    [$property] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->postJson("/api/v1/properties/{$property->uuid}/media", [
            'files' => [UploadedFile::fake()->image('swap.jpg', 1200, 900)],
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');
});

it('refuses to delete or re-prioritise a photo on a live listing', function () {
    $agent = frozenAgent();
    [$property] = propertyWithListing($agent);
    $medium = $property->media()->create([
        'type' => 'image', 'url' => 'p/x.jpg', 'mime_type' => 'image/jpeg',
        'size' => 10, 'is_primary' => false, 'order' => 1,
    ]);

    $this->actingAs($agent)
        ->postJson("/api/v1/media/{$medium->uuid}/primary")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    $this->actingAs($agent)
        ->deleteJson("/api/v1/media/{$medium->uuid}")
        ->assertForbidden();

    expect(Media::query()->whereKey($medium->id)->exists())->toBeTrue();
});

// ---- Ownership still fails first, and silently -------------------------------

it('gives a stranger a bare 403 rather than explaining the content is published', function () {
    // Ownership is checked before the freeze on purpose: telling a caller that
    // someone else's listing is "live and cannot be changed" confirms it exists.
    $agent = frozenAgent();
    [$property, $listing] = propertyWithListing($agent);

    $this->actingAs(frozenAgent())
        ->putJson("/api/v1/listings/{$listing->uuid}", ['price' => 1])
        ->assertForbidden()
        ->assertJsonMissingPath('code');

    $this->actingAs(frozenAgent())
        ->putJson("/api/v1/properties/{$property->uuid}", ['title' => 'x'])
        ->assertForbidden()
        ->assertJsonMissingPath('code');
});

// ---- The ratchet, and the warning that keeps it from being a trapdoor --------

it('warns an over-limit agent that unpublishing costs them the slot', function () {
    /*
     * Grandfathered agents sit above the allowance untouched. Unpublishing to edit
     * is the only way to change a live listing, and republishing then hits the
     * quota — so the slot is gone. That convergence is deliberate and gentle, and
     * stops being either if they find out afterwards.
     */
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listings = MarketActivity::factory()->active()->count(4)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listings->first()->uuid}/archive")
        ->assertOk()
        // 3 still live against an allowance of 2: this one is not coming back.
        ->assertJsonPath('meta.republish_blocked', true);
});

it('does not warn an agent who can still republish', function () {
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/archive")
        ->assertOk()
        ->assertJsonMissing(['meta' => ['republish_blocked' => true]]);
});

it('never warns an agent on an unlimited plan', function () {
    $agent = frozenAgent();
    UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->firstOrFail()->id,
        'source' => GrantSource::MANUAL,
        'expires_at' => now()->addDays(30),
    ]);
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listings = MarketActivity::factory()->active()->count(6)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listings->first()->uuid}/archive")
        ->assertOk()
        ->assertJsonMissing(['meta' => ['republish_blocked' => true]]);
});

// ---- Admin visibility, derived rather than stored ----------------------------

it('shows an admin which agents are over their allowance', function () {
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->active()->count(4)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $response = $this->actingAs(User::factory()->withRole('admin')->create())
        ->getJson('/api/v1/admin/users?role=agent')
        ->assertOk();

    $row = collect($response->json('data'))->firstWhere('id', $agent->uuid);

    // Derived on read, never stored: a flag column would drift the moment a quota
    // changed or a subscription lapsed, with nothing to recompute it.
    expect($row['listing_allowance'])->toBe(['limit' => 2, 'active' => 4, 'over_limit' => true]);
});

it('reports no allowance for a user who is not an agent', function () {
    $renter = User::factory()->withRole('renter')->create();

    $response = $this->actingAs(User::factory()->withRole('admin')->create())
        ->getJson('/api/v1/admin/users')
        ->assertOk();

    $row = collect($response->json('data'))->firstWhere('id', $renter->uuid);

    expect($row['listing_allowance'])->toBeNull();
});
