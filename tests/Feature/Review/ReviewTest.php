<?php

declare(strict_types=1);

use App\Models\IdentityVerification;
use App\Models\Review;
use App\Models\User;
use App\Models\Visit;
use App\Services\Review\TrustScoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createVerifiedUser(): User
{
    $user = User::factory()->create();
    IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);

    return $user;
}

function createCompletedVisit(User $renter, User $agent): Visit
{
    return Visit::factory()->bothConfirmed()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);
}

// ── Submission ──────────────────────────────────────────────────

it('submits a review for a completed visit', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 5,
        'hidden_fees' => 3,
        'comment' => 'Great agent, very professional.',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'Review submitted successfully.')
        ->assertJsonPath('data.listing_accuracy', 4)
        ->assertJsonPath('data.professionalism', 5)
        ->assertJsonPath('data.hidden_fees', 3)
        ->assertJsonPath('data.overall_rating', '4.00')
        ->assertJsonPath('data.comment', 'Great agent, very professional.');

    $this->assertDatabaseHas('reviews', [
        'visit_id' => $visit->id,
        'reviewer_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);
});

it('computes overall_rating as average of three ratings', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 5,
        'professionalism' => 4,
        'hidden_fees' => 3,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.overall_rating', '4.00');
});

it('submits a review without comment', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 3,
        'professionalism' => 3,
        'hidden_fees' => 3,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.comment', null);
});

it('recomputes trust score after review submission', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 5,
        'professionalism' => 5,
        'hidden_fees' => 5,
    ]);

    $this->assertDatabaseHas('trust_scores', [
        'user_id' => $agent->id,
        'total_reviews' => 1,
    ]);

    $trustScore = $agent->trustScore;
    expect((float) $trustScore->score)->toBeGreaterThan(50.0);
});

// ── Validation ──────────────────────────────────────────────────

it('rejects review with missing required fields', function () {
    $renter = createVerifiedUser();

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['visit_id', 'listing_accuracy', 'professionalism', 'hidden_fees']);
});

it('rejects rating outside 1-5 range', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 6,
        'professionalism' => 0,
        'hidden_fees' => 3,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['listing_accuracy', 'professionalism']);
});

it('rejects comment exceeding max length', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
        'comment' => str_repeat('a', 2001),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['comment']);
});

it('rejects review with invalid visit UUID', function () {
    $renter = createVerifiedUser();

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => 'not-a-uuid',
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['visit_id']);
});

// ── Guards ──────────────────────────────────────────────────────

it('rejects unauthenticated user', function () {
    $response = $this->postJson('/api/v1/reviews', [
        'visit_id' => fake()->uuid(),
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ]);

    $response->assertUnauthorized();
});

it('rejects unverified user', function () {
    $user = User::factory()->create();
    $visit = Visit::factory()->bothConfirmed()->create(['renter_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ]);

    $response->assertForbidden()
        ->assertJsonPath('message', 'Identity verification required.');
});

it('rejects review for non-completed visit', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_COMPLETED');
});

it('rejects review from non-renter of the visit', function () {
    $renter = createVerifiedUser();
    $otherUser = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    $response = $this->actingAs($otherUser)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ]);

    $response->assertForbidden();
});

it('rejects duplicate review for same visit', function () {
    $renter = createVerifiedUser();
    $agent = User::factory()->create();
    $visit = createCompletedVisit($renter, $agent);

    // First review succeeds
    $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 4,
        'professionalism' => 4,
        'hidden_fees' => 4,
    ])->assertCreated();

    // Duplicate fails
    $response = $this->actingAs($renter)->postJson('/api/v1/reviews', [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 5,
        'professionalism' => 5,
        'hidden_fees' => 5,
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'REVIEW_ALREADY_SUBMITTED');
});

// ── Agent Reviews (Public) ───────────────────────────────���──────

it('lists visible reviews for an agent', function () {
    $agent = User::factory()->create();

    Review::factory()->count(3)->create(['agent_id' => $agent->id]);
    Review::factory()->hidden()->create(['agent_id' => $agent->id]);

    $response = $this->getJson("/api/v1/agents/{$agent->uuid}/reviews");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
});

it('returns empty list for agent with no reviews', function () {
    $agent = User::factory()->create();

    $response = $this->getJson("/api/v1/agents/{$agent->uuid}/reviews");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

// ── Show Single Review ──────────────────────────────────────────

it('shows a single review', function () {
    $review = Review::factory()->withComment()->create();
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson("/api/v1/reviews/{$review->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $review->uuid)
        ->assertJsonPath('data.listing_accuracy', $review->listing_accuracy);
});

it('forbids a third party from viewing a hidden review', function () {
    $review = Review::factory()->hidden()->create();
    $stranger = User::factory()->create();

    $response = $this->actingAs($stranger)->getJson("/api/v1/reviews/{$review->uuid}");

    $response->assertForbidden();
});

it('allows the reviewer to view their own hidden review', function () {
    $review = Review::factory()->hidden()->create();
    $reviewer = User::find($review->reviewer_id);

    $response = $this->actingAs($reviewer)->getJson("/api/v1/reviews/{$review->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $review->uuid);
});

it('allows the agent to view their own hidden review', function () {
    $review = Review::factory()->hidden()->create();
    $agent = User::find($review->agent_id);

    $response = $this->actingAs($agent)->getJson("/api/v1/reviews/{$review->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $review->uuid);
});

// ── Admin ───────────────────────────────────────────────────────

it('allows admin to list all reviews including hidden', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Review::factory()->count(2)->create();
    Review::factory()->hidden()->create();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/reviews');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
});

it('allows admin to filter reviews by visibility', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Review::factory()->count(2)->create();
    Review::factory()->hidden()->create();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/reviews?is_visible=0');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('allows admin to toggle review visibility', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $review = Review::factory()->create();
    expect($review->is_visible)->toBeTrue();

    $response = $this->actingAs($admin)->patchJson("/api/v1/admin/reviews/{$review->uuid}/visibility");

    $response->assertOk()
        ->assertJsonPath('message', 'Review is now hidden.');

    expect($review->refresh()->is_visible)->toBeFalse();
});

it('recomputes trust score when admin toggles visibility', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $agent = User::factory()->create();
    $review = Review::factory()->fiveStars()->create(['agent_id' => $agent->id]);

    // Initial trust score computed when review was created (not via API, so compute manually)
    app(TrustScoreService::class)->recompute($agent->id);
    $scoreBefore = (float) $agent->trustScore->fresh()->score;

    // Hide the review
    $this->actingAs($admin)->patchJson("/api/v1/admin/reviews/{$review->uuid}/visibility");

    $scoreAfter = (float) $agent->trustScore->fresh()->score;
    expect($scoreAfter)->toBeLessThan($scoreBefore);
});

it('rejects non-admin from admin review endpoints', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/reviews')->assertForbidden();
});
