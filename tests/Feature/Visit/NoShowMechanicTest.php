<?php

declare(strict_types=1);

use App\Enums\VisitStatus;
use App\Events\Visit\VisitNoShow;
use App\Models\MarketActivity;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Services\Visit\VisitConfirmationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config()->set('visits.confirmation_grace_hours', 24);
});

function makeScheduledOverdue(array $overrides = []): Visit
{
    return Visit::factory()->scheduled()->create(array_merge([
        'scheduled_at' => now()->subDays(2),
    ], $overrides));
}

it('penalises the agent when only the renter confirmed', function () {
    $visit = makeScheduledOverdue(['renter_confirmed_at' => now()->subDays(2)]);

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::EXPIRED);

    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('no_show_count'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('no_show_count') ?? 0)->toBe(0);
});

it('penalises the renter when only the agent confirmed', function () {
    $visit = makeScheduledOverdue(['agent_confirmed_at' => now()->subDays(2)]);

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::EXPIRED);

    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('no_show_count'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('no_show_count') ?? 0)->toBe(0);
});

it('penalises the renter when neither party confirmed', function () {
    $visit = makeScheduledOverdue();

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::EXPIRED);

    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('no_show_count'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('no_show_count') ?? 0)->toBe(0);
});

it('ignores visits still inside the grace window', function () {
    $visit = makeScheduledOverdue([
        'scheduled_at' => now()->subHours(2),
    ]);

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::SCHEDULED);
});

it('respects a custom confirmation_grace_hours value', function () {
    config()->set('visits.confirmation_grace_hours', 48);
    $visit = makeScheduledOverdue([
        'scheduled_at' => now()->subHours(36),
    ]);

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::SCHEDULED);
});

it('ignores visits already in a terminal state', function () {
    $visit = Visit::factory()->bothConfirmed()->create([
        'scheduled_at' => now()->subDays(2),
    ]);

    app(VisitConfirmationService::class)->processOverdue();

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::COMPLETED);
});

it('triggers a trust score recompute after the penalty', function () {
    $visit = makeScheduledOverdue(['renter_confirmed_at' => now()->subDays(2)]);

    app(VisitConfirmationService::class)->processOverdue();

    $score = TrustScore::query()->where('user_id', $visit->agent_id)->firstOrFail();
    expect($score->last_computed_at)->not->toBeNull();

    // base 50 + no_show weight (-4) = 46
    expect((float) $score->score)->toBe(46.00);
});

it('is idempotent for a single visit — running twice does not double-penalise', function () {
    $visit = makeScheduledOverdue(['renter_confirmed_at' => now()->subDays(2)]);

    $service = app(VisitConfirmationService::class);
    $service->processOverdue();
    $service->processOverdue();

    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('no_show_count'))->toBe(1);
});

it('process-confirmations command runs the service and reports a count', function () {
    makeScheduledOverdue(['renter_confirmed_at' => now()->subDays(2)]);
    makeScheduledOverdue();

    $this->artisan('visits:process-confirmations')
        ->expectsOutputToContain('Processed 2 overdue visit(s).')
        ->assertSuccessful();
});

it('reports zero overdue visits when nothing is past grace', function () {
    Visit::factory()->scheduled()->create();

    $this->artisan('visits:process-confirmations')
        ->expectsOutputToContain('Processed 0 overdue visit(s).')
        ->assertSuccessful();
});

it('exposes the real no_show_count on VisitResource (agent view)', function () {
    $agent = User::factory()->create();
    $renter = User::factory()->create();

    // Renter has 2 prior no-shows on their trust score.
    TrustScore::factory()->create([
        'user_id' => $renter->id,
        'no_show_count' => 2,
    ]);

    $visit = Visit::factory()->scheduled()->create([
        'agent_id' => $agent->id,
        'renter_id' => $renter->id,
    ]);

    $response = $this->actingAs($agent)->getJson("/api/v1/visits/{$visit->uuid}")->assertOk();

    expect($response->json('data.renter.no_show_count'))->toBe(2);
});

// ── #129 (D2) the agent branch, reached through the API ──────────
//
// Every test above builds its visit with the factory. Until #129 the agent
// branch was only reachable that way: accepting a request stamped
// agent_confirmed_at, so no SCHEDULED visit produced by the API could ever
// be "confirmed by the renter only". This walks the real path instead.

it('penalises an agent who accepted and never turned up, end to end through the API', function () {
    $agent = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    $renter = User::factory()->identityVerified()->create();

    $visitId = $this->actingAs($renter)->postJson('/api/v1/visits', [
        'market_activity_id' => $listing->uuid,
        'scheduled_at' => now()->addDays(2)->toISOString(),
    ])->assertCreated()->json('data.id');

    $this->actingAs($agent)->postJson("/api/v1/visits/{$visitId}/accept")->assertOk();

    $this->travel(2)->days();
    $this->travel(1)->hours();
    $this->actingAs($renter)->postJson("/api/v1/visits/{$visitId}/confirm")->assertOk();

    $this->travel(2)->days();
    $this->artisan('visits:process-confirmations')->assertSuccessful();

    expect(Visit::query()->where('uuid', $visitId)->firstOrFail()->status)->toBe(VisitStatus::EXPIRED);
    expect(TrustScore::query()->where('user_id', $agent->id)->value('no_show_count'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $renter->id)->value('no_show_count') ?? 0)->toBe(0);
});

// ── #50 requests the agent never answered ────────────────────────

it('expires an unanswered request once its time has passed, and leaves future ones pending', function () {
    Event::fake([VisitNoShow::class]);

    $lapsed = Visit::factory()->pending()->create(['scheduled_at' => now()->subHour()]);
    $upcoming = Visit::factory()->pending()->create(['scheduled_at' => now()->addHour()]);
    // Accepted and just held, so still inside its confirmation grace window.
    $accepted = Visit::factory()->scheduled()->create(['scheduled_at' => now()->subHour()]);

    $this->artisan('visits:process-confirmations')
        ->expectsOutputToContain('Expired 1 unanswered request(s).')
        ->assertSuccessful();

    expect($lapsed->refresh()->status)->toBe(VisitStatus::EXPIRED);
    expect($upcoming->refresh()->status)->toBe(VisitStatus::PENDING);
    expect($accepted->refresh()->status)->toBe(VisitStatus::SCHEDULED);
});

it('does not count an unanswered request as anyone\'s no-show', function () {
    Event::fake([VisitNoShow::class]);

    $visit = Visit::factory()->pending()->create(['scheduled_at' => now()->subDays(2)]);

    $this->artisan('visits:process-confirmations')->assertSuccessful();

    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('no_show_count') ?? 0)->toBe(0);
    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('no_show_count') ?? 0)->toBe(0);
    Event::assertNotDispatched(VisitNoShow::class);
});
