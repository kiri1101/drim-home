<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([RoleSeeder::class, FeatureSeeder::class, PlanSeeder::class]);
});

function ownListing(User $agent, MarketActivityStatus $status = MarketActivityStatus::DRAFT): MarketActivity
{
    return MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
        'status' => $status,
    ]);
}

function listingAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

it('lets an agent reopen a draft that the public page does not show', function (): void {
    $agent = listingAgent();
    $draft = ownListing($agent);

    $this->actingAs($agent)->getJson("/api/v1/listings/{$draft->uuid}")->assertNotFound();
    $this->actingAs($agent)->getJson("/api/v1/my-listings/{$draft->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $draft->uuid)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.property.id', $draft->property->uuid);
});

it('refuses another agent the draft', function (): void {
    $draft = ownListing(listingAgent());

    $this->actingAs(listingAgent())->getJson("/api/v1/my-listings/{$draft->uuid}")->assertForbidden();
});

it('returns the photos of the property with each listing', function (): void {
    $agent = listingAgent();
    $draft = ownListing($agent);
    $photo = Media::factory()->primary()->processed()->forProperty($draft->property)->create();

    $this->actingAs($agent)->getJson('/api/v1/my-listings')
        ->assertOk()
        ->assertJsonPath('data.0.property.media.0.id', $photo->uuid);
});

it('says what the photos still need before the listing can be published', function (): void {
    $agent = listingAgent();
    $draft = ownListing($agent);
    Media::factory()->processed()->forProperty($draft->property)->create();
    Media::factory()->processed(['width' => 400, 'height' => 300])->forProperty($draft->property)->create();
    Media::factory()->forProperty($draft->property)->create();

    $this->actingAs($agent)->getJson("/api/v1/my-listings/{$draft->uuid}")
        ->assertOk()
        ->assertJsonPath('data.photos', ['required' => 3, 'current' => 3, 'processing' => 1, 'to_fix' => 1]);
});

it('filters by status and counts every status of this agent only', function (): void {
    $agent = listingAgent();
    ownListing($agent);
    ownListing($agent);
    $rented = ownListing($agent, MarketActivityStatus::RENTED);
    $sold = ownListing($agent, MarketActivityStatus::SOLD);
    ownListing($agent, MarketActivityStatus::ACTIVE);
    ownListing(listingAgent());

    $response = $this->actingAs($agent)->getJson('/api/v1/my-listings?status[]=rented&status[]=sold')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['draft' => 2, 'active' => 1, 'sold' => 1, 'rented' => 1, 'archived' => 0])
        ->assertJsonPath('meta.active_limit', 2);

    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$rented->uuid, $sold->uuid])->sort()->values()->all());
});

it('refuses an unknown status instead of ignoring it', function (): void {
    $this->actingAs(listingAgent())->getJson('/api/v1/my-listings?status[]=live')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status.0']);
});

it('gives the limit and the count when the plan limit blocks publishing', function (): void {
    $agent = listingAgent();
    ownListing($agent, MarketActivityStatus::ACTIVE);
    ownListing($agent, MarketActivityStatus::ACTIVE);
    $draft = ownListing($agent);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$draft->uuid}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED')
        ->assertJsonPath('meta', ['limit' => 2, 'active' => 2]);
});
