<?php

declare(strict_types=1);

use App\Enums\VisitStatus;
use App\Models\Country;
use App\Models\IdentityVerification;
use App\Models\MarketActivity;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── Booking ──────────────────────────────────────────────────────

it('books a visit on an active listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.visit_fee', '3000.00');

    $this->assertDatabaseHas('visits', [
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
        'status' => 'pending',
    ]);
});

it('rejects booking on inactive listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_NOT_ACTIVE');
});

it('rejects booking on own listing', function () {
    $agent = User::factory()->identityVerified()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->actingAs($agent)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_BOOK_OWN_LISTING');
});

it('rejects duplicate active visit for same listing', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'DUPLICATE_ACTIVE_VISIT');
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

    $renter = User::factory()->identityVerified()->inCountry($cm)->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'CROSS_COUNTRY_BOOKING');
});

// ── KYC gate (Phase 14) ─────────────────────────────────────────

it('rejects booking from a renter who is not identity-verified', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertForbidden()
        ->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');

    $this->assertDatabaseMissing('visits', ['renter_id' => $renter->id]);
});

it('rejects booking from a renter whose verification is only pending', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->create();
    IdentityVerification::factory()->pending()->create(['user_id' => $renter->id]);

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertForbidden()
        ->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');
});

// ── Cancellation ─────────────────────────────────────────────────

it('allows renter to cancel a pending visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('allows agent to cancel a pending visit', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['agent_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('rejects cancellation from unauthorized user', function () {
    $visit = Visit::factory()->pending()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertForbidden();
});

it('rejects cancellation of completed visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->bothConfirmed()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_CANCELLABLE');
});

// ── Confirmation ─────────────────────────────────────────────────

it('allows renter to confirm a visit with GPS coordinates', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create([
        'renter_id' => $renter->id,
        'scheduled_at' => now()->subHour(),
    ]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm", [
        'latitude' => 4.0511,
        'longitude' => 9.7679,
    ])->assertOk();

    $visit->refresh();
    expect($visit->renter_latitude)->not->toBeNull();
    expect($visit->renter_longitude)->not->toBeNull();
});

it('marks visit completed when both parties confirm', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();

    $visit = Visit::factory()->agentConfirmed()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
});

it('rejects double confirmation by same party', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->renterConfirmed()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_ALREADY_CONFIRMED');
});

it('rejects confirmation from unauthorized user', function () {
    $visit = Visit::factory()->pending()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertForbidden();
});

// ── #129 (D2) accepting a request is not attending the visit ─────

it('lets the agent accept a pending visit without recording attendance', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['agent_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/accept")
        ->assertOk()
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.agent_confirmed_at', null);

    expect($visit->refresh()->agent_confirmed_at)->toBeNull();
});

it('forbids the renter from accepting their own request', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/accept")
        ->assertForbidden();

    expect($visit->refresh()->status)->toBe(VisitStatus::PENDING);
});

it('refuses to accept a visit that is no longer pending', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create(['agent_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/accept")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_ACCEPTABLE');
});

it('refuses to accept a request whose visit time has already passed', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create([
        'agent_id' => $agent->id,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/accept")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_TIME_PASSED');

    expect($visit->refresh()->status)->toBe(VisitStatus::PENDING);
});

it('refuses an agent confirm on a pending visit, so confirming no longer accepts', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create(['agent_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_CONFIRMABLE');

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::PENDING);
    expect($visit->agent_confirmed_at)->toBeNull();
});

it('does not complete a visit when the renter confirms early and the agent then accepts', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_CONFIRMABLE');

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/accept")
        ->assertOk()
        ->assertJsonPath('data.status', 'scheduled');

    expect($visit->refresh()->renter_confirmed_at)->toBeNull();
});

it('refuses attendance confirmation before the visit time', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create([
        'renter_id' => $renter->id,
        'scheduled_at' => now()->addHour(),
    ]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/confirm")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_STARTED');

    expect($visit->refresh()->renter_confirmed_at)->toBeNull();
});

it('requires a visit time at booking', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('scheduled_at');

    expect(Visit::query()->count())->toBe(0);
});

// ── Dispute ──────────────────────────────────────────────────────

it('allows renter to dispute a scheduled visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/dispute")
        ->assertOk()
        ->assertJsonPath('data.status', 'disputed');
});

it('rejects dispute from agent', function () {
    $agent = User::factory()->create();
    $visit = Visit::factory()->scheduled()->create(['agent_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visit->uuid}/dispute")
        ->assertForbidden();
});

// ── Listing visits ───────────────────────────────────────────────

it('lists visits for authenticated user', function () {
    $renter = User::factory()->create();
    Visit::factory()->count(3)->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->getJson('/api/v1/visits')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('filters visits by role', function () {
    $user = User::factory()->create();
    Visit::factory()->count(2)->create(['renter_id' => $user->id]);
    Visit::factory()->count(1)->create(['agent_id' => $user->id]);

    $this->actingAs($user)->getJson('/api/v1/visits?role=renter')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('filters visits by status', function () {
    $renter = User::factory()->create();
    Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);
    Visit::factory()->cancelled()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->getJson('/api/v1/visits?status=pending')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('shows a single visit', function () {
    $renter = User::factory()->create();
    $visit = Visit::factory()->create(['renter_id' => $renter->id]);

    $this->actingAs($renter)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $visit->uuid);
});

it('forbids a third party from viewing a visit', function () {
    $visit = Visit::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertForbidden();
});

// ── Concurrent-booking throttle (Phase 14) ─────────────────────

it('allows up to max_concurrent_pending pending visits per renter', function () {
    config()->set('visits.max_concurrent_pending', 3);

    $renter = User::factory()->identityVerified()->create();

    // Pre-seed 2 pending visits — same renter, different listings.
    Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);

    // 3rd booking succeeds (at the limit).
    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated();

    expect(Visit::where('renter_id', $renter->id)->count())->toBe(3);
});

it('rejects a 4th concurrent pending booking with 429', function () {
    config()->set('visits.max_concurrent_pending', 3);

    $renter = User::factory()->identityVerified()->create();
    Visit::factory()->pending()->count(3)->create(['renter_id' => $renter->id]);

    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_PENDING_VISITS');

    expect(Visit::where('renter_id', $renter->id)->count())->toBe(3);
});

it('counts SCHEDULED visits against the throttle', function () {
    config()->set('visits.max_concurrent_pending', 2);

    $renter = User::factory()->identityVerified()->create();
    Visit::factory()->scheduled()->count(2)->create(['renter_id' => $renter->id]);

    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_PENDING_VISITS');
});

it('reopens a slot when a pending visit is cancelled', function () {
    config()->set('visits.max_concurrent_pending', 3);

    $renter = User::factory()->identityVerified()->create();
    $stale = Visit::factory()->pending()->create(['renter_id' => $renter->id]);
    Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);

    // At the limit: 4th would 429
    $this->actingAs($renter)->postJson("/api/v1/visits/{$stale->uuid}/cancel")
        ->assertOk();

    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated();
});

it('reopens a slot when a visit is completed', function () {
    config()->set('visits.max_concurrent_pending', 3);

    $renter = User::factory()->identityVerified()->create();
    Visit::factory()->bothConfirmed()->create(['renter_id' => $renter->id]);
    Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);

    $listing = MarketActivity::factory()->active()->create();

    // 3 visits total, but only 2 are pending/scheduled — booking 4th total/3rd pending is OK.
    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated();
});

it('throttle is scoped per renter — another renter is pendings do not count', function () {
    config()->set('visits.max_concurrent_pending', 3);

    $otherRenter = User::factory()->create();
    Visit::factory()->pending()->count(5)->create(['renter_id' => $otherRenter->id]);

    $renter = User::factory()->identityVerified()->create();
    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated();
});

// ── Trust signals on agent's view (Phase 14) ────────────────────

it('exposes renter trust signals when the agent fetches the visit', function () {
    $agent = User::factory()->create();
    $renter = User::factory()->identityVerified()->create();
    TrustScore::factory()->create(['user_id' => $renter->id, 'score' => 72.50]);

    // Past completed visits inflate the count
    Visit::factory()->bothConfirmed()->count(2)->create(['renter_id' => $renter->id]);

    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($agent)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk()
        ->assertJsonPath('data.renter.trust_score', '72.50')
        ->assertJsonPath('data.renter.completed_visits_count', 2)
        ->assertJsonPath('data.renter.no_show_count', 0)
        ->assertJsonPath('data.renter.identity_verified', true);
});

it('shows the renter their own trust score but not the agent-only signals', function () {
    $renter = User::factory()->identityVerified()->create();
    TrustScore::factory()->create(['user_id' => $renter->id, 'score' => 72.50]);

    $visit = Visit::factory()->pending()->create(['renter_id' => $renter->id]);

    $response = $this->actingAs($renter)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk();

    // Deliberate: the score is already public through GET /trust-scores/{user},
    // so showing renters their own reveals nothing new.
    $renterPayload = $response->json('data.renter');
    expect($renterPayload)->toBeArray()
        ->toHaveKey('trust')
        ->and($response->json('data.renter.trust.score'))->toBe('72.50');

    // The enriched shape stays agent-only.
    expect($renterPayload)
        ->not->toHaveKey('trust_score')
        ->not->toHaveKey('completed_visits_count')
        ->not->toHaveKey('no_show_count')
        ->not->toHaveKey('identity_verified');
});

it('exposes trust signals on the agent visit list', function () {
    $agent = User::factory()->create();
    $renter = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $renter->id, 'score' => 55.00]);

    Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($agent)->getJson('/api/v1/visits?role=agent')
        ->assertOk()
        ->assertJsonPath('data.0.renter.trust_score', '55.00')
        ->assertJsonPath('data.0.renter.identity_verified', false);
});

it('returns null trust_score when the renter has no trust record yet', function () {
    $agent = User::factory()->create();
    $renter = User::factory()->identityVerified()->create();

    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($agent)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk()
        ->assertJsonPath('data.renter.trust_score', null)
        ->assertJsonPath('data.renter.completed_visits_count', 0)
        ->assertJsonPath('data.renter.identity_verified', true);
});

// ── Validation ───────────────────────────────────────────────────

it('rejects scheduled_at beyond the max booking window', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $maxDays = (int) config('visits.max_schedule_days');

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays($maxDays + 10)->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('scheduled_at');
});

it('validates booking request requires market_activity_id', function () {
    $user = User::factory()->identityVerified()->create();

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
