<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Models\AdminAuditLog;
use App\Models\IdentityVerification;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Phase 12.7 — cross-module end-to-end wrap.
 *
 * Each test drives a real admin action through the HTTP API and asserts the
 * effect lands in a *different* subsystem: suspension (12.1/12.2) → auth gate,
 * campaign config (12.4) → grant/feature-gate, notification preferences (12.5)
 * → the Phase 10 delivery gate. Per-module behaviour is covered in the module
 * test files; these only verify the seams hold together.
 */
beforeEach(function (): void {
    // AuthService::register + role assignment look up roles by name.
    $this->seed(RoleSeeder::class);
});

/**
 * Resolve a fresh, cache-flushed gate service (memoization is per-instance and
 * survives within a request; tests need a clean read after mutations).
 */
function e2eGateFor(User $user): FeatureGateService
{
    $service = app(FeatureGateService::class);
    $service->flush();

    return $service;
}

function e2eRegister(string $email): User
{
    test()->postJson('/api/v1/auth/register', [
        'first_name' => 'E2E',
        'last_name' => 'User',
        'email' => $email,
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertCreated();

    return User::query()->where('email', $email)->firstOrFail();
}

function e2eLaunchGrantCount(User $user): int
{
    return UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::LAUNCH->value)
        ->count();
}

// ── Suspension (12.1/12.2) → auth access ─────────────────────────────────────

it('suspension locks a user out end-to-end: live token revoked, re-login blocked', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    $user = User::factory()->create(['password' => 'secret-pass']);
    $userToken = $user->createToken('phone')->plainTextToken;

    // The user's token works before suspension. (The sanctum guard caches the
    // first-resolved user across requests in a single test, so forgetGuards()
    // before each identity switch forces re-resolution from the new bearer.)
    $this->withToken($userToken)->getJson('/api/v1/auth/me')->assertOk();

    // Admin suspends through the API — audited + tokens revoked.
    app('auth')->forgetGuards();
    $this->withToken($adminToken)
        ->postJson("/api/v1/admin/users/{$user->uuid}/suspend", ['reason' => 'e2e abuse'])
        ->assertOk()
        ->assertJsonPath('data.is_suspended', true);

    expect(AdminAuditLog::query()
        ->where('action', 'user.suspended')
        ->where('target_id', $user->id)
        ->exists())->toBeTrue();

    // The previously-working token is revoked → 401.
    app('auth')->forgetGuards();
    $this->withToken($userToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

    // A fresh login mints a token (the endpoint is public), but EnsureActiveAccount
    // blocks every authenticated request → 403 ACCOUNT_SUSPENDED.
    $freshToken = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-pass',
    ])->assertOk()->json('token');

    app('auth')->forgetGuards();
    $this->withToken($freshToken)
        ->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
});

// ── Launch promo flip (12.4) → grant + feature gate ──────────────────────────

it('activating the launch promo makes new signups receive a launch grant the gate resolves', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    // Before the flip: a signup gets the standard trial but NO launch grant.
    $before = e2eRegister('before@e2e.test');
    expect(e2eLaunchGrantCount($before))->toBe(0);

    // Admin activates the renter launch promo via the campaign config API.
    $campaign = PromotionalCampaign::query()->where('slug', 'launch-promo-renter')->firstOrFail();

    $this->withToken($adminToken)
        ->patchJson("/api/v1/admin/campaigns/{$campaign->uuid}", [
            'is_active' => true,
            'starts_at' => now()->toISOString(),
            'ends_at' => now()->addDays(60)->toISOString(),
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', true);

    expect(AdminAuditLog::query()->where('action', 'campaign.updated')->exists())->toBeTrue();

    // After the flip: a new signup now also receives a LAUNCH-sourced grant, and
    // the gate resolves the premium plan it confers.
    $after = e2eRegister('after@e2e.test');

    expect(e2eLaunchGrantCount($after))->toBeGreaterThan(0)
        ->and(e2eGateFor($after)->effectivePlan($after, PlanAudience::RENTER)?->slug)->toBe('renter-premium')
        ->and(e2eGateFor($after)->can($after, PlanAudience::RENTER, 'ai_alerts'))->toBeTrue();
});

// ── Muted notification type (12.5) → Phase 10 delivery gate ──────────────────

it('a muted notification type is suppressed when a real admin action fires the event', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    $muted = User::factory()->create();
    $control = User::factory()->create();

    $mutedVerification = IdentityVerification::factory()->pending()->create(['user_id' => $muted->id]);
    $controlVerification = IdentityVerification::factory()->pending()->create(['user_id' => $control->id]);

    // The muted user silences identity_verified through the preferences API.
    // (forgetGuards() before each identity switch — the sanctum guard caches the
    // first-resolved user across requests in a single test.)
    $this->withToken($muted->createToken('phone')->plainTextToken)
        ->putJson('/api/v1/notification-preferences/identity_verified', ['is_muted' => true])
        ->assertOk()
        ->assertJsonPath('data.is_muted', true);

    // Admin approves BOTH verifications through the real endpoint → IdentityVerified fires.
    foreach ([$mutedVerification, $controlVerification] as $verification) {
        app('auth')->forgetGuards();
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", ['decision' => 'approve'])
            ->assertOk();
    }

    // Same event, diverging only on the per-user preference: the muted user gets
    // nothing, the control user gets the notification.
    expect($muted->notifications()->where('type', 'identity_verified')->count())->toBe(0)
        ->and($control->notifications()->where('type', 'identity_verified')->count())->toBe(1);
});
