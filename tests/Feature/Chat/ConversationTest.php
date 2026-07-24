<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ── Creation ────────────────────────────────────────────────────

it('creates a conversation linked to a visit', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    $response = $this->actingAs($renter)->postJson('/api/v1/conversations', [
        'visit_id' => $visit->uuid,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.participants', fn ($p) => count($p) === 2);

    $this->assertDatabaseHas('conversations', ['visit_id' => $visit->id]);
    $this->assertDatabaseCount('conversation_participants', 2);
});

it('creates a conversation linked to a listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->create();

    $response = $this->actingAs($renter)->postJson('/api/v1/conversations', [
        'market_activity_id' => $listing->uuid,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.participants', fn ($p) => count($p) === 2);
});

it('prevents duplicate conversation for the same visit', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    $this->actingAs($renter)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid]);
    $this->actingAs($renter)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid]);

    $this->assertDatabaseCount('conversations', 1);
});

it('cannot create conversation on own listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/conversations', [
        'market_activity_id' => $listing->uuid,
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_MESSAGE_OWN_LISTING');
});

// ── IDOR regression: audit finding QUAL-1 (#19) ──────────────────
//
// The duplicate-conversation short-circuit in the visit_id branch used to run
// before the "are you a party to this visit?" guard, so any authenticated user
// holding a visit UUID whose conversation already existed received the whole
// envelope — both participants' user objects plus the latest message.

it('does not leak an existing visit conversation to a non-party', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $outsider = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    // The conversation must already exist — that is the vulnerable branch.
    $this->actingAs($renter)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])
        ->assertCreated();

    $response = $this->actingAs($outsider)->postJson('/api/v1/conversations', [
        'visit_id' => $visit->uuid,
    ]);

    $response->assertForbidden();
    expect($response->json('data'))->toBeNull();
});

it('rejects a non-party before any visit conversation exists', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $outsider = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    $this->actingAs($outsider)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])
        ->assertForbidden();

    $this->assertDatabaseCount('conversations', 0);
});

it('still returns the existing visit conversation to the other party', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    $this->actingAs($renter)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])
        ->assertCreated();

    // The agent is a party and a participant: they get the same conversation back,
    // and no second row is created.
    $this->actingAs($agent)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])
        ->assertSuccessful()
        ->assertJsonPath('data.participants', fn ($p) => count($p) === 2);

    $this->assertDatabaseCount('conversations', 1);
});

// ── Listing ─────────────────────────────────────────────────────

it('lists only conversations the user participates in', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    // User's conversation
    $conv = Conversation::factory()->create();
    $conv->participants()->createMany([
        ['user_id' => $user->id],
        ['user_id' => $other->id],
    ]);

    // Other's conversation (user not in it)
    $otherConv = Conversation::factory()->create();
    $otherConv->participants()->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/conversations');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

// ── Show ────────────────────────────────────────────────────────

it('shows a conversation with participants', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conv = Conversation::factory()->create();
    $conv->participants()->createMany([
        ['user_id' => $user->id],
        ['user_id' => $other->id],
    ]);

    $response = $this->actingAs($user)->getJson("/api/v1/conversations/{$conv->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $conv->uuid)
        ->assertJsonPath('data.participants', fn ($p) => count($p) === 2);
});

it('returns 403 for non-participant trying to show conversation', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conv = Conversation::factory()->create();
    $conv->participants()->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->getJson("/api/v1/conversations/{$conv->uuid}");

    $response->assertForbidden();
});

// ── Mark Read ───────────────────────────────────────────────────

it('marks conversation as read', function () {
    $user = User::factory()->create();
    $conv = Conversation::factory()->create();
    $conv->participants()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->patchJson("/api/v1/conversations/{$conv->uuid}/read");

    $response->assertOk();
    expect($conv->participants()->where('user_id', $user->id)->first()->last_read_at)->not->toBeNull();
});

// ── Auth ────────────────────────────────────────────────────────

it('returns 401 for unauthenticated user', function () {
    $this->getJson('/api/v1/conversations')->assertUnauthorized();
    $this->postJson('/api/v1/conversations')->assertUnauthorized();
});
