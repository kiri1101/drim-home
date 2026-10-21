<?php

declare(strict_types=1);

use App\Enums\LocationType;
use App\Enums\UserRole;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RoleSeeder::class, LocationSeeder::class]);
    Notification::fake();
});

function agentPayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Ama',
        'last_name' => 'Nguema',
        'email' => 'agent@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'agency_name' => 'Nguema Immobilier',
        // Picked from the reviewed list, so references, not names (#167).
        'zone_coverage' => [doualaNeighbourhoodUuid('Bonanjo'), doualaNeighbourhoodUuid('Akwa')],
    ], $overrides);
}

function doualaNeighbourhoodUuid(string $name): string
{
    return Location::query()->where('type', LocationType::Neighborhood)->where('name', $name)->valueOrFail('uuid');
}

// --- The hole #25 described ---

it('no longer lets the public register endpoint mint an agent', function () {
    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Mallory',
        'last_name' => 'Attacker',
        'email' => 'mallory@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'agent',
    ])->assertCreated();

    $user = User::where('email', 'mallory@example.test')->firstOrFail();

    expect($user->hasRole(UserRole::Agent->value))->toBeFalse()
        ->and($user->hasRole(UserRole::Renter->value))->toBeTrue();
});

// --- Agent signup ---

it('registers an agent with their business details', function () {
    $this->postJson('/api/v1/auth/register/agent', agentPayload())->assertCreated();

    $user = User::where('email', 'agent@example.test')->firstOrFail();

    expect($user->hasRole(UserRole::Agent->value))->toBeTrue()
        ->and($user->profile->agency_name)->toBe('Nguema Immobilier')
        ->and($user->profile->zone_coverage)->toBe([doualaNeighbourhoodUuid('Bonanjo'), doualaNeighbourhoodUuid('Akwa')]);
});

it('starts every agent unable to publish', function () {
    $this->postJson('/api/v1/auth/register/agent', agentPayload())->assertCreated();

    expect(User::where('email', 'agent@example.test')->firstOrFail()->profile->publishing_enabled_at)
        ->toBeNull();
});

it('requires the business fields an admin will review', function () {
    $this->postJson('/api/v1/auth/register/agent', agentPayload([
        'agency_name' => null,
        'zone_coverage' => [],
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['agency_name', 'zone_coverage']);
});

it('ignores a role field on the agent route too', function () {
    $this->postJson('/api/v1/auth/register/agent', agentPayload(['role' => 'admin']))
        ->assertCreated();

    $user = User::where('email', 'agent@example.test')->firstOrFail();

    expect($user->hasRole(UserRole::Admin->value))->toBeFalse()
        ->and($user->hasRole(UserRole::Agent->value))->toBeTrue();
});

// --- The gate ---

it('lets an unapproved agent build inventory', function () {
    // The whole point of gating the capability rather than the role: onboarding
    // continues while the identity sits in the review queue.
    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 250000,
        'visit_fee' => 3000,
    ])->assertCreated()->assertJsonPath('data.status', 'draft');
});

it('stops an unapproved agent putting a listing in front of renters', function () {
    $agent = User::factory()->withRole('agent')->create();
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/publish")
        ->assertForbidden()
        ->assertJsonPath('code', 'AGENT_NOT_APPROVED');

    expect($listing->fresh()->status->value)->toBe('draft');
});

it('lets an approved agent publish', function () {
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$listing->uuid}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
});

it('keeps the clearance check in the policy, not only the middleware', function () {
    // Defence in depth: the middleware gives the caller a usable error code, but
    // the policy is what any future call site inherits. #25 happened because a
    // route group looked sufficient and was not.
    $agent = User::factory()->withRole('agent')->create();
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    expect($agent->can('publish', $listing))->toBeFalse();

    $agent->profile->forceFill(['publishing_enabled_at' => now()])->save();

    expect($agent->fresh()->can('publish', $listing))->toBeTrue();
});
