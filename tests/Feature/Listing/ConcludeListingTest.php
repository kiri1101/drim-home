<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * #53 (decision D3): `SOLD` and `RENTED` existed in the enum and nothing ever
 * set them, so the board kept advertising homes that were already taken. The
 * decision was to wire them into a real flow rather than drop them.
 *
 * The outcome comes from the listing's own type — a rental concludes as RENTED,
 * a sale as SOLD — so an agent can't mark a rental "sold".
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
});

function concludingAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function concludable(User $agent, MarketActivityType $type = MarketActivityType::RENT): MarketActivity
{
    return MarketActivity::factory()->active()->withPhotos()->create([
        'user_id' => $agent->id,
        'type' => $type,
    ]);
}

// ---- Concluding --------------------------------------------------------------

it('marks a rental as rented', function () {
    $agent = concludingAgent();
    $listing = concludable($agent);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/conclude")
        ->assertOk()
        ->assertJsonPath('data.status', 'rented');

    expect($listing->refresh()->status)->toBe(MarketActivityStatus::RENTED);
});

it('marks a sale as sold', function () {
    $agent = concludingAgent();
    $listing = concludable($agent, MarketActivityType::SALE);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/conclude")
        ->assertOk()
        ->assertJsonPath('data.status', 'sold');
});

it('refuses to conclude a listing that is not live', function () {
    $agent = concludingAgent();
    $draft = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$draft->uuid}/conclude")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_NOT_CONCLUDABLE');

    expect($draft->refresh()->status)->toBe(MarketActivityStatus::DRAFT);
});

it('refuses to conclude someone else listing', function () {
    $listing = concludable(concludingAgent());

    $this->actingAs(concludingAgent())
        ->postJson("/api/v1/listings/{$listing->uuid}/conclude")
        ->assertForbidden();
});

it('takes the concluded listing out of the public feed', function () {
    $agent = concludingAgent();
    $listing = concludable($agent);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/conclude")->assertOk();

    expect($this->getJson('/api/v1/listings')->assertOk()->json('data'))->toBe([]);
});

it('hides the photos of a concluded listing', function () {
    // A let home's photos should stop being served, exactly as when it is
    // archived — the media reference count drops to zero either way (#113).
    $agent = concludingAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $media = Media::factory()->forProperty($property)->create(['processed_at' => now()]);
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/conclude")->assertOk();

    expect($media->fresh()->concealed_at)->not->toBeNull();
});

it('gives the plan slot back', function () {
    // The quota counts live listings, so concluding one is the honest way to
    // free a slot — better than an agent leaving a let home on the board.
    $agent = concludingAgent();
    $listings = collect(range(1, 2))->map(fn () => concludable($agent));

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listings->first()->uuid}/conclude")
        ->assertOk();

    $fresh = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$fresh->uuid}/publish")->assertOk();
});

it('can be re-listed when the home comes back on the market', function () {
    $agent = concludingAgent();
    $listing = concludable($agent);
    $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/conclude")->assertOk();

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
});

// ---- The transition guards (#53's other half) ---------------------------------

it('refuses to publish a listing that is already live', function () {
    $agent = concludingAgent();
    $listing = concludable($agent);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_ALREADY_ACTIVE');
});

it('refuses to archive a listing that is already archived', function () {
    $agent = concludingAgent();
    $listing = MarketActivity::factory()->archived()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/archive")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_ALREADY_ARCHIVED');
});

it('still publishes an archived listing, which is how editing a live one works', function () {
    // Unpublish → edit → republish is the only way to change a live listing
    // (#102). A guard that refused an archived source would break it.
    $agent = concludingAgent();
    $listing = MarketActivity::factory()->archived()->withPhotos()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
});
