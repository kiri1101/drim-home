<?php

declare(strict_types=1);

use App\Enums\DisputeOutcome;
use App\Enums\VisitStatus;
use App\Events\Visit\DisputeResolved;
use App\Models\TrustScore;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDisputeResolution;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function disputedVisit(): Visit
{
    return Visit::factory()->disputed()->create([
        'scheduled_at' => now()->subDay(),
    ]);
}

it('rejects unauthenticated callers', function () {
    $visit = disputedVisit();

    $this->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
        'outcome' => 'upheld',
    ])->assertUnauthorized();
});

it('rejects non-admin callers', function () {
    $renter = User::factory()->withRole('renter')->create();
    $visit = disputedVisit();

    $this->actingAs($renter)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'upheld',
        ])
        ->assertForbidden();
});

it('upheld → agent.disputes_lost++ and visit transitions to CANCELLED', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'upheld',
            'notes' => 'GPS evidence supports renter claim.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', VisitStatus::CANCELLED->value);

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::CANCELLED);

    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('disputes_lost'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('reports_against') ?? 0)->toBe(0);

    expect(VisitDisputeResolution::query()->where('visit_id', $visit->id)->count())->toBe(1);
});

it('dismissed → renter.reports_against++ and visit transitions to COMPLETED', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'dismissed',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', VisitStatus::COMPLETED->value);

    $visit->refresh();
    expect($visit->status)->toBe(VisitStatus::COMPLETED);

    expect(TrustScore::query()->where('user_id', $visit->renter_id)->value('reports_against'))->toBe(1);
    expect(TrustScore::query()->where('user_id', $visit->agent_id)->value('disputes_lost') ?? 0)->toBe(0);
});

it('rejects resolution of a non-DISPUTED visit', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = Visit::factory()->scheduled()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'upheld',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_DISPUTED');
});

it('rejects invalid outcome values', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'maybe',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['outcome']);
});

it('enforces one resolution per visit (unique constraint on visit_id)', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", ['outcome' => 'upheld'])
        ->assertOk();

    // Visit is now CANCELLED, so resolve() rejects it.
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", ['outcome' => 'dismissed'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VISIT_NOT_DISPUTED');

    expect(VisitDisputeResolution::query()->where('visit_id', $visit->id)->count())->toBe(1);
});

it('fires DisputeResolved event after resolution', function () {
    Event::fake([DisputeResolved::class]);
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", ['outcome' => 'upheld'])
        ->assertOk();

    Event::assertDispatched(DisputeResolved::class, function (DisputeResolved $event) use ($visit, $admin): bool {
        return $event->visit->id === $visit->id
            && $event->outcome === DisputeOutcome::UPHELD
            && $event->admin->id === $admin->id;
    });
});

it('records admin_id and notes on the audit row', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", [
            'outcome' => 'upheld',
            'notes' => 'Multiple repeat-offender flags on this agent.',
        ])
        ->assertOk();

    $resolution = VisitDisputeResolution::query()->where('visit_id', $visit->id)->firstOrFail();
    expect($resolution->admin_id)->toBe($admin->id);
    expect($resolution->outcome)->toBe(DisputeOutcome::UPHELD);
    expect($resolution->notes)->toBe('Multiple repeat-offender flags on this agent.');
});

it('triggers trust score recompute after the penalty lands', function () {
    $admin = User::factory()->withRole('admin')->create();
    $visit = disputedVisit();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/visits/{$visit->uuid}/resolve-dispute", ['outcome' => 'upheld'])
        ->assertOk();

    $score = TrustScore::query()->where('user_id', $visit->agent_id)->firstOrFail();
    expect($score->last_computed_at)->not->toBeNull();
    // base 50 + disputes_lost weight (-5) = 45
    expect((float) $score->score)->toBe(45.00);
});
