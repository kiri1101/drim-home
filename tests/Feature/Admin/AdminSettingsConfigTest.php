<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

// ---- The override mechanism -------------------------------------------------

it('falls back to the config default when no override is set', function () {
    expect(platform_setting('subscription.grace_days'))->toBe(config('subscription.grace_days'));
});

it('returns the override once set, layered on top of config, and reverts when cleared', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/subscription.grace_days', ['value' => 14])
        ->assertOk()
        ->assertJsonPath('data.value', 14)
        ->assertJsonPath('data.is_overridden', true)
        ->assertJsonPath('data.effective_value', 14);

    // The override is a layer on top — config itself is untouched.
    expect(platform_setting('subscription.grace_days'))->toBe(14)
        ->and(config('subscription.grace_days'))->toBe(7);

    // Clearing the override reverts to the config default.
    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/subscription.grace_days', ['value' => null])
        ->assertOk()
        ->assertJsonPath('data.value', null)
        ->assertJsonPath('data.is_overridden', false);

    expect(platform_setting('subscription.grace_days'))->toBe(7);
});

// ---- Admin registry + authorization -----------------------------------------

it('lists every tunable setting for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonStructure([
            'data' => [[
                'key', 'value', 'effective_value', 'is_overridden',
                'value_type' => ['value', 'label'], 'description',
            ]],
        ]);
});

it('forbids non-admin callers on read and write', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/settings')
        ->assertForbidden();

    $this->actingAs($renter)
        ->patchJson('/api/v1/admin/settings/subscription.grace_days', ['value' => 5])
        ->assertForbidden();
});

// ---- Validation + audit -----------------------------------------------------

it('rejects a value that violates the declared value_type', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/subscription.grace_days', ['value' => 'not-a-number'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('value');
});

it('audits a setting override with the before/after', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/visits.max_concurrent_pending', ['value' => 5])
        ->assertOk();

    $log = AuditLog::query()->where('action', 'setting.updated')->sole();

    expect($log->metadata['key'])->toBe('visits.max_concurrent_pending')
        ->and($log->metadata['from'])->toBeNull()
        ->and($log->metadata['to'])->toBe('5');
});

// ---- Real enforcement: the override changes behavior at the call site --------

it('enforces an overridden max_concurrent_pending at the booking endpoint', function () {
    $admin = User::factory()->withRole('admin')->create();

    // Tighten the concurrent-pending cap to 1 via the admin API.
    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/visits.max_concurrent_pending', ['value' => 1])
        ->assertOk();

    $renter = User::factory()->identityVerified()->create();
    Visit::factory()->pending()->create(['renter_id' => $renter->id]); // already at the new cap
    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($renter)
        ->postJson('/api/v1/visits', ['market_activity_id' => $listing->uuid, 'scheduled_at' => now()->addDays(3)->toISOString()])
        ->assertStatus(429)
        ->assertJsonPath('code', 'TOO_MANY_PENDING_VISITS');
});
