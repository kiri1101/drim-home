<?php

declare(strict_types=1);

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('rejects unauthenticated callers', function () {
    $target = User::factory()->create();

    $this->postJson('/api/v1/reports', [
        'target_type' => 'user',
        'target_id' => $target->uuid,
        'reason' => 'scam',
    ])->assertUnauthorized();
});

it('reports a user successfully', function () {
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    $response = $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'scam',
            'details' => 'Asked for a deposit upfront.',
        ])
        ->assertCreated();

    $response->assertJsonPath('data.target.type', 'user');
    $response->assertJsonPath('data.target.id', $target->uuid);
    $response->assertJsonPath('data.status.value', 'pending');

    expect(Report::query()->where('reporter_id', $reporter->id)->count())->toBe(1);
});

it('reports a listing successfully', function () {
    $reporter = User::factory()->create();
    $listing = MarketActivity::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'listing',
            'target_id' => $listing->uuid,
            'reason' => 'fake_listing',
        ])
        ->assertCreated()
        ->assertJsonPath('data.target.type', 'listing')
        ->assertJsonPath('data.target.id', $listing->uuid);
});

it('is idempotent — second submission returns the same row', function () {
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    $first = $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'scam',
        ])
        ->assertCreated();

    $second = $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'harassment',
        ])
        ->assertCreated();

    expect($first->json('data.id'))->toBe($second->json('data.id'));
    expect(Report::query()->where('reporter_id', $reporter->id)->count())->toBe(1);
});

it('rejects self-reports against own user account', function () {
    $reporter = User::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $reporter->uuid,
            'reason' => 'scam',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_REPORT_SELF');
});

it('rejects self-reports against own listing', function () {
    $reporter = User::factory()->create();
    $listing = MarketActivity::factory()->create(['user_id' => $reporter->id]);

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'listing',
            'target_id' => $listing->uuid,
            'reason' => 'fake_listing',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_REPORT_OWN_LISTING');
});

it('returns 404 when the target uuid is unknown', function () {
    $reporter = User::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => '00000000-0000-0000-0000-000000000000',
            'reason' => 'scam',
        ])
        ->assertStatus(404)
        ->assertJsonPath('code', 'REPORT_TARGET_NOT_FOUND');
});

it('rejects invalid reason values', function () {
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'whatever',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
});

it('rejects invalid target_type values', function () {
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'admin',
            'target_id' => $target->uuid,
            'reason' => 'scam',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['target_type']);
});

it('records the reason enum + details correctly', function () {
    $reporter = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($reporter)
        ->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'harassment',
            'details' => 'Sent threatening messages.',
        ])
        ->assertCreated();

    $report = Report::query()->where('reporter_id', $reporter->id)->firstOrFail();
    expect($report->reason)->toBe(ReportReason::HARASSMENT);
    expect($report->details)->toBe('Sent threatening messages.');
    expect($report->status)->toBe(ReportStatus::PENDING);
});
