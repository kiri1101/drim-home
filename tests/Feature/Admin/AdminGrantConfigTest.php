<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Models\AdminAuditLog;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

// ---- Campaigns (edit-only) --------------------------------------------------

it('rejects unauthenticated callers on campaigns', function () {
    $this->getJson('/api/v1/admin/campaigns')->assertUnauthorized();
});

it('forbids non-admin callers on campaigns', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/campaigns')
        ->assertForbidden();
});

it('lists all seeded campaigns with grant counts', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/campaigns')
        ->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonStructure(['data' => [['id', 'slug', 'type', 'is_active', 'is_live', 'grants_count']]]);
});

it('activates the launch promo and schedules its window', function () {
    $admin = User::factory()->withRole('admin')->create();
    $campaign = PromotionalCampaign::query()->where('slug', 'launch-promo-agent')->firstOrFail();
    expect($campaign->is_active)->toBeFalse();

    $endsAt = now()->addDays(14)->toIso8601String();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/campaigns/{$campaign->uuid}", [
            'is_active' => true,
            'ends_at' => $endsAt,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', true);

    expect($campaign->fresh()->is_active)->toBeTrue();

    $log = AdminAuditLog::query()->where('action', 'campaign.updated')->sole();
    expect($log->admin_id)->toBe($admin->id)
        ->and($log->target_id)->toBe($campaign->id);
});

it('merges config day values without clobbering the rest', function () {
    $admin = User::factory()->withRole('admin')->create();
    $campaign = PromotionalCampaign::query()->where('slug', 'signup-trial-agent')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/campaigns/{$campaign->uuid}", [
            'config' => ['days_from_signup' => 45],
        ])
        ->assertOk();

    expect($campaign->fresh()->config['days_from_signup'])->toBe(45);
});

it('rejects an ends_at before starts_at', function () {
    $admin = User::factory()->withRole('admin')->create();
    $campaign = PromotionalCampaign::query()->where('slug', 'launch-promo-agent')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/campaigns/{$campaign->uuid}", [
            'starts_at' => now()->addDays(10)->toIso8601String(),
            'ends_at' => now()->addDays(5)->toIso8601String(),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['ends_at']);
});

// ---- Manual grants ----------------------------------------------------------

it('issues a manual grant and audits it', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/grants', [
            'user' => $target->uuid,
            'plan' => $plan->uuid,
            'days' => 60,
            'reason' => 'Compensation for outage',
        ])
        ->assertCreated()
        ->assertJsonPath('data.source.value', 'manual')
        ->assertJsonPath('data.is_active', true);

    $grant = UserGrant::query()->where('user_id', $target->id)->sole();
    expect($grant->source)->toBe(GrantSource::MANUAL)
        ->and($grant->granted_by)->toBe($admin->id)
        ->and($grant->reason)->toBe('Compensation for outage');

    expect(AdminAuditLog::query()->where('action', 'grant.issued')->count())->toBe(1);
});

it('requires a reason for a manual grant', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/grants', [
            'user' => $target->uuid,
            'plan' => $plan->uuid,
            'days' => 60,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
});

it('rejects a non-positive grant duration', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/grants', [
            'user' => $target->uuid,
            'plan' => $plan->uuid,
            'days' => 0,
            'reason' => 'nope',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['days']);
});

it('lists a users grants for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();
    UserGrant::factory()->create(['user_id' => $target->id, 'plan_id' => $plan->id]);

    $this->actingAs($admin)
        ->getJson("/api/v1/admin/users/{$target->uuid}/grants")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.plan.name', $plan->name);
});
