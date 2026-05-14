<?php

declare(strict_types=1);

use App\Enums\EscrowStatus;
use App\Enums\PaymentStatus;
use App\Enums\VisitStatus;
use App\Models\Country;
use App\Models\MarketActivity;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Visit;
use App\Models\Wallet;
use App\Services\Visit\BookingPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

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
        ->assertJsonPath('data.visit.status', 'pending')
        ->assertJsonPath('data.visit.escrow_status', 'paid')
        ->assertJsonPath('data.visit.visit_fee', '3000.00')
        ->assertJsonPath('data.payment', null);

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

// ── Booking via gateway (Phase 5.6) ──────────────────────────────────

function fakeCinetPayInitOk(): void
{
    config()->set('services.cinetpay.api_key', 'test-api-key');
    config()->set('services.cinetpay.site_id', 'test-site-id');
    config()->set('services.cinetpay.secret_key', 'test-secret-key');

    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'data' => ['payment_url' => 'https://checkout.cinetpay.test/pay/abc123'],
        ], 200),
    ]);
}

it('books via gateway returns awaiting_payment visit and a payment block', function () {
    fakeCinetPayInitOk();

    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->create();

    $response = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'payment_method' => 'gateway',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.visit.status', 'awaiting_payment')
        ->assertJsonPath('data.visit.escrow_status', 'pending_payment')
        ->assertJsonPath('data.payment.url', 'https://checkout.cinetpay.test/pay/abc123')
        ->assertJsonStructure(['data' => ['payment' => ['url', 'transaction_uuid', 'expires_at']]]);

    // Renter wallet is created but not yet touched (no credit, no debit).
    $wallet = $renter->wallets()->first();
    expect($wallet)->not->toBeNull();
    expect($wallet->balance)->toBe('0.00');

    $this->assertDatabaseHas('payment_transactions', [
        'user_id' => $renter->id,
        'purpose' => 'visit_booking',
        'status' => 'processing',
    ]);
});

it('settle flips awaiting_payment to pending/paid after wallet was credited (real webhook order)', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'visit_fee' => 3000,
    ]);
    $renter = User::factory()->create();
    // Pre-credited to mimic the order PaymentService::handleWebhook uses:
    // credit happens BEFORE settle, both inside the same DB transaction.
    $wallet = Wallet::factory()->withBalance(3000)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->create([
        'market_activity_id' => $listing->id,
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
        'visit_fee' => 3000,
        'status' => VisitStatus::AWAITING_PAYMENT,
        'escrow_status' => EscrowStatus::PENDING_PAYMENT,
    ]);

    $tx = PaymentTransaction::create([
        'user_id' => $renter->id,
        'wallet_id' => $wallet->id,
        'currency_id' => $wallet->currency_id,
        'visit_id' => $visit->id,
        'gateway' => 'cinetpay',
        'gateway_transaction_id' => 'DH-TEST123',
        'purpose' => PaymentTransaction::PURPOSE_VISIT_BOOKING,
        'amount' => 3000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    app(BookingPaymentService::class)->settle($tx->fresh());

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::PENDING);
    expect($visit->escrow_status)->toBe(EscrowStatus::PAID);

    // Wallet was debited back to 0 by the escrow hold.
    expect($wallet->fresh()->balance)->toBe('0.00');
});

it('settle is idempotent on a second invocation (re-fired webhook)', function () {
    $renter = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();
    $wallet = Wallet::factory()->withBalance(3000)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->create([
        'market_activity_id' => $listing->id,
        'renter_id' => $renter->id,
        'agent_id' => $listing->user_id,
        'visit_fee' => 3000,
        'status' => VisitStatus::AWAITING_PAYMENT,
        'escrow_status' => EscrowStatus::PENDING_PAYMENT,
    ]);

    $tx = PaymentTransaction::create([
        'user_id' => $renter->id,
        'wallet_id' => $wallet->id,
        'currency_id' => $wallet->currency_id,
        'visit_id' => $visit->id,
        'gateway' => 'cinetpay',
        'gateway_transaction_id' => 'DH-IDEMP123',
        'purpose' => PaymentTransaction::PURPOSE_VISIT_BOOKING,
        'amount' => 3000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    $service = app(BookingPaymentService::class);
    $service->settle($tx->fresh());
    $balanceAfterFirst = $wallet->fresh()->balance;

    // Second call is a no-op because the visit is no longer AWAITING_PAYMENT.
    $service->settle($tx->fresh());
    $balanceAfterSecond = $wallet->fresh()->balance;

    expect($balanceAfterSecond)->toBe($balanceAfterFirst);
    expect($visit->fresh()->status)->toBe(VisitStatus::PENDING);
});

it('settle no-ops when the visit was already cancelled (late webhook after timeout)', function () {
    $renter = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();
    // Wallet is credited (top-up landed) but visit was already cancelled
    // by the cleanup job. Renter keeps the wallet credit; closed-loop refund
    // (Phase D3) returns it to source.
    $wallet = Wallet::factory()->withBalance(3000)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->create([
        'market_activity_id' => $listing->id,
        'renter_id' => $renter->id,
        'agent_id' => $listing->user_id,
        'visit_fee' => 3000,
        'status' => VisitStatus::CANCELLED,
        'escrow_status' => EscrowStatus::CANCELLED,
    ]);

    $tx = PaymentTransaction::create([
        'user_id' => $renter->id,
        'wallet_id' => $wallet->id,
        'currency_id' => $wallet->currency_id,
        'visit_id' => $visit->id,
        'gateway' => 'cinetpay',
        'gateway_transaction_id' => 'DH-LATE456',
        'purpose' => PaymentTransaction::PURPOSE_VISIT_BOOKING,
        'amount' => 3000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    app(BookingPaymentService::class)->settle($tx->fresh());

    // Wallet credit stands, escrow untouched, visit stays cancelled.
    expect($wallet->fresh()->balance)->toBe('3000.00');
    expect($visit->fresh()->status)->toBe(VisitStatus::CANCELLED);
});

it('cancels an awaiting_payment visit without touching escrow', function () {
    $renter = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();
    $wallet = Wallet::factory()->withBalance(0)->create(['user_id' => $renter->id]);

    $visit = Visit::factory()->create([
        'market_activity_id' => $listing->id,
        'renter_id' => $renter->id,
        'agent_id' => $listing->user_id,
        'visit_fee' => 3000,
        'status' => VisitStatus::AWAITING_PAYMENT,
        'escrow_status' => EscrowStatus::PENDING_PAYMENT,
    ]);

    PaymentTransaction::create([
        'user_id' => $renter->id,
        'wallet_id' => $wallet->id,
        'currency_id' => $wallet->currency_id,
        'visit_id' => $visit->id,
        'gateway' => 'cinetpay',
        'gateway_transaction_id' => 'DH-CANC789',
        'purpose' => PaymentTransaction::PURPOSE_VISIT_BOOKING,
        'amount' => 3000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    $this->actingAs($renter)->postJson("/api/v1/visits/{$visit->uuid}/cancel")
        ->assertOk();

    expect($visit->fresh()->status)->toBe(VisitStatus::CANCELLED);
    expect($visit->fresh()->escrow_status)->toBe(EscrowStatus::CANCELLED);
    expect($renter->wallets()->first()->balance)->toBe('0.00');

    $this->assertDatabaseHas('payment_transactions', [
        'visit_id' => $visit->id,
        'status' => PaymentStatus::CANCELLED->value,
    ]);
});

it('cleanup command cancels visits past the payment timeout', function () {
    config()->set('visits.payment_timeout_minutes', 30);

    $stale = Visit::factory()->create([
        'status' => VisitStatus::AWAITING_PAYMENT,
        'escrow_status' => EscrowStatus::PENDING_PAYMENT,
        'created_at' => now()->subMinutes(45),
    ]);

    $fresh = Visit::factory()->create([
        'status' => VisitStatus::AWAITING_PAYMENT,
        'escrow_status' => EscrowStatus::PENDING_PAYMENT,
        'created_at' => now()->subMinutes(10),
    ]);

    $otherStatus = Visit::factory()->create([
        'status' => VisitStatus::PENDING,
        'escrow_status' => EscrowStatus::PAID,
        'created_at' => now()->subMinutes(120),
    ]);

    $this->artisan('visits:cancel-abandoned-payments')->assertSuccessful();

    expect($stale->fresh()->status)->toBe(VisitStatus::CANCELLED);
    expect($fresh->fresh()->status)->toBe(VisitStatus::AWAITING_PAYMENT);
    expect($otherStatus->fresh()->status)->toBe(VisitStatus::PENDING);
});

it('rejects an invalid payment_method value', function () {
    $listing = MarketActivity::factory()->active()->create();
    $renter = User::factory()->create();

    $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'payment_method' => 'crypto',
    ])->assertUnprocessable();
});
