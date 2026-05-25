<?php

declare(strict_types=1);

use App\Enums\ReportStatus;
use App\Events\Reports\ReportResolved;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\TrustScore;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('rejects non-admin callers from /admin/reports', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/reports')
        ->assertForbidden();
});

it('lists pending reports for admins', function () {
    $admin = User::factory()->withRole('admin')->create();
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    Report::factory()->forUser($target)->create(['reporter_id' => $reporter->id]);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/reports')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('upheld report → target user reports_against++ and recompute fires', function () {
    Event::fake([ReportResolved::class]);
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $report = Report::factory()->forUser($target)->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", [
            'status' => 'upheld',
            'notes' => 'Multiple repeat-offender signals.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'upheld');

    expect(TrustScore::query()->where('user_id', $target->id)->value('reports_against'))->toBe(1);

    $score = TrustScore::query()->where('user_id', $target->id)->firstOrFail();
    expect($score->last_computed_at)->not->toBeNull();
    // base 50 + reports_against weight (-3) = 47
    expect((float) $score->score)->toBe(47.00);

    Event::assertDispatched(ReportResolved::class);
});

it('upheld report on a listing → listing owner reports_against++', function () {
    $admin = User::factory()->withRole('admin')->create();
    $owner = User::factory()->create();
    $listing = MarketActivity::factory()->create(['user_id' => $owner->id]);
    $report = Report::factory()->forListing($listing)->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", ['status' => 'upheld'])
        ->assertOk();

    expect(TrustScore::query()->where('user_id', $owner->id)->value('reports_against'))->toBe(1);
});

it('dismissed report → no reputation effect', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $report = Report::factory()->forUser($target)->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", ['status' => 'dismissed'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'dismissed');

    expect(TrustScore::query()->where('user_id', $target->id)->value('reports_against') ?? 0)->toBe(0);
});

it('rejects review of an already-resolved report', function () {
    $admin = User::factory()->withRole('admin')->create();
    $report = Report::factory()->upheld()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", ['status' => 'dismissed'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'REPORT_NOT_PENDING');
});

it('rejects invalid status values on review', function () {
    $admin = User::factory()->withRole('admin')->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", ['status' => 'pending'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('records reviewer + resolution_notes on the audit trail', function () {
    $admin = User::factory()->withRole('admin')->create();
    $report = Report::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/reports/{$report->uuid}/review", [
            'status' => 'upheld',
            'notes' => 'Confirmed via multiple reports.',
        ])
        ->assertOk();

    $report->refresh();
    expect($report->status)->toBe(ReportStatus::UPHELD);
    expect($report->reviewed_by)->toBe($admin->id);
    expect($report->reviewed_at)->not->toBeNull();
    expect($report->resolution_notes)->toBe('Confirmed via multiple reports.');
});

it('admin-only fields hidden from non-admin viewers — n/a (endpoint is admin-only)', function () {
    $admin = User::factory()->withRole('admin')->create();
    $report = Report::factory()->upheld()->create(['reviewed_by' => $admin->id, 'resolution_notes' => 'secret']);

    // Admin sees admin-only fields
    $response = $this->actingAs($admin)
        ->getJson('/api/v1/admin/reports?status=upheld')
        ->assertOk();

    $response->assertJsonPath('data.0.resolution_notes', 'secret');
});
