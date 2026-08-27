<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AgentPublishingRevokedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function reviewingAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

function publishingAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function reviewReport(User $admin, Report $report, array $payload)
{
    return test()->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", $payload);
}

// ---- The enforcement itself ------------------------------------------------

it('freezes publishing when an upheld report carries the flag', function () {
    Notification::fake();
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'notes' => 'Listings confirmed fraudulent.',
        'freeze_publishing' => true,
    ])->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->toBeNull();
});

it('leaves publishing alone when an upheld report omits the flag', function () {
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'notes' => 'Rude, not fraudulent.',
    ])->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull();
});

it('resolves a report against a listing to the listing owner', function () {
    Notification::fake();
    $agent = publishingAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
    $report = Report::factory()->forListing($listing)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'notes' => 'Listing is a scam.',
        'freeze_publishing' => true,
    ])->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->toBeNull();
});

// ---- Incoherent input is refused, not silently ignored ---------------------

it('refuses to freeze on a dismissed report', function () {
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'dismissed',
        'freeze_publishing' => true,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('freeze_publishing');

    expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull();
});

it('refuses to freeze a target who is not an agent', function () {
    $renter = User::factory()->withRole('renter')->create();
    $report = Report::factory()->forUser($renter)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'freeze_publishing' => true,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('freeze_publishing');

    // The report is untouched — a refused freeze must not half-resolve it.
    expect($report->fresh()->status->value)->toBe('pending');
});

// ---- The trail ------------------------------------------------------------

it('links the publishing freeze back to the report that caused it', function () {
    Notification::fake();
    $admin = reviewingAdmin();
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport($admin, $report, [
        'status' => 'upheld',
        'notes' => 'Confirmed after review of three listings.',
        'freeze_publishing' => true,
    ])->assertOk();

    $log = AuditLog::query()->where('action', 'agent.publishing_revoked')->sole();

    expect($log->actor_id)->toBe($admin->id)
        ->and($log->metadata['report_uuid'])->toBe($report->uuid)
        ->and($log->metadata['reason'])->toBe('Confirmed after review of three listings.');
});

it('tells the agent why, using the resolution notes as the reason', function () {
    Notification::fake();
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'notes' => 'Confirmed fraudulent listings.',
        'freeze_publishing' => true,
    ])->assertOk();

    Notification::assertSentTo($agent, AgentPublishingRevokedNotification::class);
});

it('falls back to a stated reason when the admin left no notes', function () {
    Notification::fake();
    $agent = publishingAgent();
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'freeze_publishing' => true,
    ])->assertOk();

    $log = AuditLog::query()->where('action', 'agent.publishing_revoked')->sole();

    // An empty reason would reach the agent's mail as a blank line.
    expect($log->metadata['reason'])->not->toBeEmpty();
});

// ---- What it deliberately does not do --------------------------------------

it('leaves live listings visible — taking them down stays a separate decision', function () {
    Notification::fake();
    $agent = publishingAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
    $report = Report::factory()->forUser($agent)->create();

    reviewReport(reviewingAdmin(), $report, [
        'status' => 'upheld',
        'notes' => 'Under investigation.',
        'freeze_publishing' => true,
    ])->assertOk();

    expect($listing->fresh()->status->value)->toBe('active');
});

it('never freezes automatically, however many reports are upheld', function () {
    $agent = publishingAgent();

    foreach (range(1, 3) as $i) {
        $report = Report::factory()->forUser($agent)->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        reviewReport(reviewingAdmin(), $report, ['status' => 'upheld'])->assertOk();
    }

    // A threshold would hand anyone who can file three reports the power to stop
    // a competitor trading. Enforcement stays a human decision, every time.
    expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull();
});
