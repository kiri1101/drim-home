<?php

declare(strict_types=1);

use App\Enums\EscrowStatus;
use App\Enums\VisitStatus;
use App\Models\Country;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── Booking ──────────────────────────────────────────────────────

it('books a visit on an active listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(10000)->create(['user_id' => $renter->id]);

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.escrow_status', 'paid')
        ->assertJsonPath('data.visit_fee', '3000.00');

    $this->assertDatabaseHas('visits', [
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
        'status' => 'pending',
        'escrow_status' => 'paid',
    ]);
});

it('deducts visit fee from renter wallet on booking', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(10000)->create(['user_id' => $renter->id]);

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ]);

    expect($renter->wallets()->first()->balance)->toBe('7000.00');
});

it('rejects booking on inactive listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(10000)->create(['user_id' => $renter->id]);

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ]);

    $response->assertStatus(500);
});

it('rejects booking on own listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    Wallet::factory()->withBalance(10000)->create(['user_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ]);

    $response->assertStatus(500);
});

it('rejects duplicate active visit for same listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(50000)->create(['user_id' => $renter->id]);

    // First booking succeeds
    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ])->assertCreated();

    // Second booking fails
    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ])->assertStatus(500);
});

it('rejects booking with insufficient balance', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(500)->create(['user_id' => $renter->id]);

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ]);

    $response->assertStatus(500);
});

it('requires authentication to book a visit', function () {
    $this->postJson('/api/v1/visits', [
        'market_activity_id' => fake()->uuid(),
    ])->assertUnauthorized();
});

it('rejects booking when renter and listing are in different countries', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    $agent = User::factory()->inCountry($td)->create();
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'country_id' => $td->id,
    ]);

    $renter = User::factory()->inCountry($cm)->create();
    Wallet::factory()->withBalance(50000)->create(['user_id' => $renter->id]);

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ])->assertStatus(500);

    // Renter wallet was not touched.
    expect($renter->wallets()->first()->balance)->toBe('50000.00');
});

// ── Cancellation ─────────────────────────────────────────────────

it('allows renter to cancel a pending visit and refunds escrow', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    Wallet::factory()->withBalance(7000)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $response = $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/cancel");

    $response->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.escrow_status', 'cancelled');

    // Renter was refunded
    expect($renter->wallets()->first()->balance)->toBe('10000.00');
});

it('allows agent to cancel a pending visit', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    Wallet::factory()->withBalance(7000)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $response = $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/cancel");

    $response->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('rejects cancellation from unauthorized user', function () {
    $visit = Visit::factory()->pending()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertStatus(500);
});

it('rejects cancellation of completed visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->bothConfirmed()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertStatus(500);
});

// ── Confirmation ─────────────────────────────────────────────────

it('allows agent to confirm a pending visit (moves to scheduled)', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['agent_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/confirm");

    $response->assertOk()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.escrow_status', 'confirmed');
});

it('allows renter to confirm a visit with GPS coordinates', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create(['renter_id' => $renter->id]);

    $response = $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm", [
        'latitude' => 4.0511,
        'longitude' => 9.7679,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.escrow_status', 'confirmed');

    $visit->refresh();
    expect($visit->renter_latitude)->not->toBeNull();
    expect($visit->renter_longitude)->not->toBeNull();
});

it('releases escrow when both parties confirm', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    Wallet::factory()->create(['user_id' => $agent->id]);

    $visit = Visit::factory()->agentConfirmed()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $response = $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm");

    $response->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.escrow_status', 'completed');

    // Agent received the visit fee
    expect($agent->wallets()->first()->balance)->toBe('3000.00');
});

it('rejects double confirmation by same party', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->renterConfirmed()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertStatus(500);
});

it('rejects confirmation from unauthorized user', function () {
    $visit = Visit::factory()->pending()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertStatus(500);
});

// ── Dispute ──────────────────────────────────────────────────────

it('allows renter to dispute a visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create([
        'renter_id' => $renter->id,
        'escrow_status' => EscrowStatus::PAID,
    ]);

    $response = $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/dispute");

    $response->assertOk()
        ->assertJsonPath('data.status', 'disputed')
        ->assertJsonPath('data.escrow_status', 'disputed');
});

it('rejects dispute from agent', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create([
        'agent_id' => $agent->id,
        'escrow_status' => EscrowStatus::PAID,
    ]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/dispute")
        ->assertStatus(500);
});

// ── Listing visits ───────────────────────────────────────────────

it('lists visits for authenticated user', function () {
    $renter = User::factory()->create();
    Visit::factory()->count(3)->create(['renter_id' => $renter->id]);

    $response = $this->actingAs($renter)->getJson('/api/v1/visits');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('filters visits by role', function () {
    $user = User::factory()->create();
    Visit::factory()->count(2)->create(['renter_id' => $user->id]);
    Visit::factory()->count(1)->create(['agent_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/visits?role=renter');

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

it('filters visits by status', function () {
    $renter = User::factory()->create();
    Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);
    Visit::factory()->cancelled()->create(['renter_id' => $renter->id]);

    $response = $this->actingAs($renter)->getJson('/api/v1/visits?status=pending');

    $response->assertOk()
        ->assertJsonCount(2, 'data');
});

it('shows a single visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id]);

    $response = $this->actingAs($renter)->getJson("/api/v1/visits/{$visit->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $visit->uuid);
});

it('forbids a third party from viewing a visit', function () {
    $visit = Visit::factory()->create();
    $stranger = User::factory()->create();

    $response = $this->actingAs($stranger)->getJson("/api/v1/visits/{$visit->uuid}");

    $response->assertForbidden();
});

it('rejects scheduled_at beyond the max booking window', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $renter = User::factory()->create();
    Wallet::factory()->withBalance(10000)->create(['user_id' => $renter->id]);

    $maxDays = (int) config('visits.max_schedule_days');

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays($maxDays + 10)->toISOString(),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('scheduled_at');
});

// ── Escrow deadline processing ───────────────────────────────────

it('releases escrow when deadline passes and agent confirmed', function () {
    $agent = User::factory()->create();
    Wallet::factory()->create(['user_id' => $agent->id]);

    Visit::factory()->pastDeadlineAgentConfirmed()->create([
        'agent_id' => $agent->id,
    ]);

    $this->artisan('escrow:process-deadlines')
        ->assertSuccessful();

    $visit = Visit::first();
    expect($visit->status)->toBe(VisitStatus::COMPLETED);
    expect($visit->escrow_status)->toBe(EscrowStatus::COMPLETED);
    expect($agent->wallets()->first()->balance)->toBe('3000.00');
});

it('refunds escrow when deadline passes with no confirmations', function () {
    $renter = User::factory()->create();
    Wallet::factory()->create(['user_id' => $renter->id]);

    Visit::factory()->pastDeadline()->create([
        'renter_id' => $renter->id,
    ]);

    $this->artisan('escrow:process-deadlines')
        ->assertSuccessful();

    $visit = Visit::first();
    expect($visit->status)->toBe(VisitStatus::EXPIRED);
    expect($visit->escrow_status)->toBe(EscrowStatus::EXPIRED);
    expect($renter->wallets()->first()->balance)->toBe('3000.00');
});

it('does not process visits before deadline', function () {
    Visit::factory()->scheduled()->create();

    $this->artisan('escrow:process-deadlines')
        ->assertSuccessful();

    $visit = Visit::first();
    expect($visit->status)->toBe(VisitStatus::SCHEDULED);
    expect($visit->escrow_status)->toBe(EscrowStatus::PAID);
});

// ── Validation ───────────────────────────────────────────────────

it('validates booking request requires market_activity_id', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/visits', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['market_activity_id']);
});

it('validates confirm request GPS coordinates', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm", [
        'latitude' => 999,
        'longitude' => -999,
    ])->assertUnprocessable();
});
