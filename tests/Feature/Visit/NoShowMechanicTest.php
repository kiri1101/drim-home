<?php

declare(strict_types=1);

use App\Enums\VisitStatus;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Services\Visit\VisitConfirmationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
