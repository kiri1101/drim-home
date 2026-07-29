<?php

declare(strict_types=1);

use App\Enums\AdminActionType;
use App\Enums\MarketActivityStatus;
use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\AgentPublishingRestoredNotification;
use App\Notifications\AgentPublishingRevokedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function approvedAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function revokeAs(User $admin, User $agent, array $payload = []): TestResponse
{
    return test()->actingAs($admin)->postJson(
        "/api/v1/admin/agents/{$agent->uuid}/publishing/revoke",
        array_merge(['reason' => 'Reported for listings that do not appear to exist.'], $payload),
    );
}

// --- Revoking ---

it('withdraws publishing rights', function () {
    $agent = approvedAgent();

    revokeAs(User::factory()->withRole('admin')->create(), $agent)->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->toBeNull();
});

it('leaves live listings visible by default', function () {
    // Most investigations end in nothing, and pulling an innocent agent's listings
    // costs visibility that cannot be given back.
    $agent = approvedAgent();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    revokeAs(User::factory()->withRole('admin')->create(), $agent)
        ->assertOk()
        ->assertJsonPath('listings_taken_down', []);

    expect($listing->fresh()->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('returns live listings to draft when the admin escalates', function () {
    $agent = approvedAgent();
    $live = MarketActivity::factory()->active()->count(3)->create(['user_id' => $agent->id]);
    $draft = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);
    $otherAgentsListing = MarketActivity::factory()->active()->create();

    $response = revokeAs(
        User::factory()->withRole('admin')->create(),
        $agent,
        ['take_down_listings' => true],
    )->assertOk();

    expect($response->json('listings_taken_down'))->toHaveCount(3)
        ->and($live->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::DRAFT))->toBeTrue()
        // DRAFT, not ARCHIVED — archived is reserved for the terminal ban path.
        ->and($draft->fresh()->status)->toBe(MarketActivityStatus::DRAFT)
        ->and($otherAgentsListing->fresh()->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('records the reason and the exact listings pulled', function () {
    $agent = approvedAgent();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    revokeAs(User::factory()->withRole('admin')->create(), $agent, ['take_down_listings' => true])->assertOk();

    $log = DB::table('admin_audit_logs')
        ->where('action', AdminActionType::AgentPublishingRevoked->value)
        ->firstOrFail();

    $metadata = json_decode((string) $log->metadata, true, 512, JSON_THROW_ON_ERROR);

    // The count alone would not answer "which listings did we pull" months later.
    expect($metadata['listing_uuids'])->toBe([$listing->uuid])
        ->and($metadata['listings_taken_down'])->toBe(1)
        ->and($metadata['reason'])->not->toBeEmpty();
});

it('requires a reason', function () {
    $agent = approvedAgent();

    test()->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/agents/{$agent->uuid}/publishing/revoke", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');
});

it('refuses an account that is not an agent', function () {
    revokeAs(User::factory()->withRole('admin')->create(), User::factory()->withRole('renter')->create())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'NOT_AN_AGENT');
});

it('tells the agent what happened and why', function () {
    $agent = approvedAgent();

    revokeAs(User::factory()->withRole('admin')->create(), $agent)->assertOk();

    Notification::assertSentTo($agent, AgentPublishingRevokedNotification::class);
});

// --- Visits are surfaced, never cancelled ---

it('surfaces upcoming visits without touching them', function () {
    // Cancelling runs through the trust-score machinery and would penalise renters
    // for a platform-initiated action, so the admin decides per visit instead.
    $agent = approvedAgent();
    $upcoming = Visit::factory()->create([
        'agent_id' => $agent->id,
        'status' => VisitStatus::SCHEDULED,
        'scheduled_at' => now()->addDays(3),
    ]);
    Visit::factory()->create([
        'agent_id' => $agent->id,
        'status' => VisitStatus::COMPLETED,
        'scheduled_at' => now()->subDays(3),
    ]);

    revokeAs(User::factory()->withRole('admin')->create(), $agent)
        ->assertOk()
        ->assertJsonPath('upcoming_visit_count', 1);

    expect($upcoming->fresh()->status)->toBe(VisitStatus::SCHEDULED);
});

// --- Live listings freeze while revoked ---

it('freezes edits to live listings while publishing is withdrawn', function () {
    // Otherwise the agent could rewrite a listing renters can still see, after a
    // reviewer had already looked at it.
    $agent = approvedAgent();
    $live = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $draft = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    revokeAs(User::factory()->withRole('admin')->create(), $agent)->assertOk();
    $agent = $agent->fresh();

    expect($agent->can('update', $live->fresh()))->toBeFalse()
        ->and($agent->can('update', $draft->fresh()))->toBeTrue();
});

// --- Restoring ---

it('gives publishing rights back without republishing anything', function () {
    $agent = approvedAgent();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $admin = User::factory()->withRole('admin')->create();

    revokeAs($admin, $agent, ['take_down_listings' => true])->assertOk();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/agents/{$agent->uuid}/publishing/restore", ['reason' => 'Investigation closed.'])
        ->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull()
        // Putting listings back in front of renters is the agent's decision.
        ->and($listing->fresh()->status)->toBe(MarketActivityStatus::DRAFT);

    Notification::assertSentTo($agent, AgentPublishingRestoredNotification::class);
});

// --- The ban path ---

it('archives a suspended agents live listings', function () {
    $agent = approvedAgent();
    $live = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/users/{$agent->uuid}/suspend", ['reason' => 'Confirmed fraudulent listings.'])
        ->assertOk();

    // ARCHIVED, not DRAFT: suspension is terminal, and draft would say "coming back".
    expect($live->fresh()->status)->toBe(MarketActivityStatus::ARCHIVED);
});

it('does not republish on reactivation', function () {
    $agent = approvedAgent();
    $live = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$agent->uuid}/suspend", ['reason' => 'Under review for fraud.'])->assertOk();
    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$agent->uuid}/reactivate")->assertOk();

    expect($live->fresh()->status)->toBe(MarketActivityStatus::ARCHIVED);
});
