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

function propertyWithListing(User $agent, string $state = 'active'): array
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $listing = MarketActivity::factory()->{$state}()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    return [$property, $listing];
}

it('refuses to edit a live listing, with a code the client can act on', function () {
    $agent = frozenAgent();
    [, $listing] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->putJson("/api/v1/listings/{$listing->uuid}", ['price' => 999_999])
        ->assertForbidden()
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
    $agent = frozenAgent();
    [, $listing] = propertyWithListing($agent);

    $this->actingAs($agent)
        ->deleteJson("/api/v1/listings/{$listing->uuid}")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');
});

it('freezes the property while any of its listings is live', function () {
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
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->draft()->create(['user_id' => $agent->id, 'property_id' => $property->id]);
    MarketActivity::factory()->active()->create(['user_id' => $agent->id, 'property_id' => $property->id]);

    $this->actingAs($agent)
        ->putJson("/api/v1/properties/{$property->uuid}", ['title' => 'Renamed'])
        ->assertForbidden();
});

it('refuses to attach a photo to a live listing’s property', function () {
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

it('gives a stranger a bare 403 rather than explaining the content is published', function () {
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

it('warns an over-limit agent that unpublishing costs them the slot', function () {
    $agent = frozenAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listings = MarketActivity::factory()->active()->count(4)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listings->first()->uuid}/archive")
        ->assertOk()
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
