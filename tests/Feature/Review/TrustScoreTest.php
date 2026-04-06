<?php

declare(strict_types=1);

use App\Models\IdentityVerification;
use App\Models\Review;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Services\Review\TrustScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── Public Endpoint ─────────────────────────────────────────────

it('returns trust score for a user', function () {
    $user = User::factory()->create();
    TrustScore::factory()->trusted()->create(['user_id' => $user->id]);

    $response = $this->getJson("/api/v1/trust-scores/{$user->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.score', '75.00')
        ->assertJsonPath('data.is_trusted', true);
});

it('creates default trust score if none exists', function () {
    $user = User::factory()->create();

    $response = $this->getJson("/api/v1/trust-scores/{$user->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.score', '50.00')
        ->assertJsonPath('data.total_reviews', 0)
        ->assertJsonPath('data.is_trusted', false);
});

it('returns 404 for non-existent user', function () {
    $response = $this->getJson('/api/v1/trust-scores/00000000-0000-0000-0000-000000000000');

    $response->assertNotFound();
});

// ── Score Computation ───────────────────────────────────────────

it('computes score above 50 for positive reviews', function () {
    $agent = User::factory()->create();
    Review::factory()->fiveStars()->count(3)->create(['agent_id' => $agent->id]);

    $trustScore = app(TrustScoreService::class)->recompute($agent->id);

    expect((float) $trustScore->score)->toBeGreaterThan(50.0)
        ->and($trustScore->total_reviews)->toBe(3)
        ->and((float) $trustScore->avg_rating)->toBe(5.00);
});

it('computes score below 50 for negative reviews', function () {
    $agent = User::factory()->create();
    Review::factory()->oneStar()->count(3)->create(['agent_id' => $agent->id]);

    $trustScore = app(TrustScoreService::class)->recompute($agent->id);

    expect((float) $trustScore->score)->toBeLessThan(50.0)
        ->and($trustScore->total_reviews)->toBe(3)
        ->and((float) $trustScore->avg_rating)->toBe(1.00);
});

it('clamps score to minimum 0', function () {
    $agent = User::factory()->create();
    Review::factory()->oneStar()->count(5)->create(['agent_id' => $agent->id]);

    // Add dispute losses to push score further down
    TrustScore::factory()->create([
        'user_id' => $agent->id,
        'disputes_lost' => 10,
        'reports_against' => 5,
    ]);

    $trustScore = app(TrustScoreService::class)->recompute($agent->id);

    expect((float) $trustScore->score)->toBe(0.00);
});

it('clamps score to maximum 100', function () {
    $agent = User::factory()->create();
    Review::factory()->fiveStars()->count(10)->create(['agent_id' => $agent->id]);

    TrustScore::factory()->create([
        'user_id' => $agent->id,
        'disputes_won' => 20,
    ]);

    $trustScore = app(TrustScoreService::class)->recompute($agent->id);

    expect((float) $trustScore->score)->toBe(100.00);
});

it('returns default 50 for user with no reviews', function () {
    $user = User::factory()->create();

    $trustScore = app(TrustScoreService::class)->getScore($user);

    expect((float) $trustScore->score)->toBe(50.00)
        ->and($trustScore->total_reviews)->toBe(0)
        ->and($trustScore->avg_rating)->toBeNull();
});

// ── Gate Helpers ─────────────────────────────────────────────────

it('reports isTrusted correctly', function () {
    $trusted = TrustScore::factory()->trusted()->create();
    $low = TrustScore::factory()->lowScore()->create();

    expect($trusted->isTrusted())->toBeTrue()
        ->and($low->isTrusted())->toBeFalse();
});

it('reports isEscrowRevoked correctly', function () {
    $low = TrustScore::factory()->lowScore()->create();
    $normal = TrustScore::factory()->create();

    expect($low->isEscrowRevoked())->toBeTrue()
        ->and($normal->isEscrowRevoked())->toBeFalse();
});

it('reports hasRankPenalty correctly', function () {
    $low = TrustScore::factory()->lowScore()->create();
    $normal = TrustScore::factory()->create();

    expect($low->hasRankPenalty())->toBeTrue()
        ->and($normal->hasRankPenalty())->toBeFalse();
});

// ── Integration: Review submission recomputes score ─────────────

it('updates trust score after review via API', function () {
    $renter = User::factory()->create();
    IdentityVerification::factory()->approved()->create(['user_id' => $renter->id]);
    $agent = User::factory()->create();
    $visit = Visit::factory()->bothConfirmed()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 5,
        'professionalism' => 5,
        'hidden_fees' => 5,
    ])->assertCreated();

    $trustScore = TrustScore::where('user_id', $agent->id)->first();
    expect($trustScore)->not->toBeNull()
        ->and((float) $trustScore->score)->toBeGreaterThan(50.0)
        ->and($trustScore->total_reviews)->toBe(1);
});
