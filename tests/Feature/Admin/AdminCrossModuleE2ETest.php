<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Models\AuditLog;
use App\Models\IdentityVerification;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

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

it('suspension locks a user out end-to-end: live token revoked, re-login blocked', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    $user = User::factory()->create(['password' => 'secret-pass']);
    $userToken = $user->createToken('phone')->plainTextToken;

    $this->withToken($userToken)->getJson('/api/v1/auth/me')->assertOk();

    app('auth')->forgetGuards();
    $this->withToken($adminToken)
        ->postJson("/api/v1/admin/users/{$user->uuid}/suspend", ['reason' => 'e2e abuse'])
        ->assertOk()
        ->assertJsonPath('data.is_suspended', true);

    expect(AuditLog::query()
        ->where('action', 'user.suspended')
        ->where('target_id', $user->id)
        ->exists())->toBeTrue();

    app('auth')->forgetGuards();
    $this->withToken($userToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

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

it('activating the launch promo makes new signups receive a launch grant the gate resolves', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    $before = e2eRegister('before@e2e.test');
    expect(e2eLaunchGrantCount($before))->toBe(0);

    $campaign = PromotionalCampaign::query()->where('slug', 'launch-promo-renter')->firstOrFail();

    $this->withToken($adminToken)
        ->patchJson("/api/v1/admin/campaigns/{$campaign->uuid}", [
            'is_active' => true,
            'starts_at' => now()->toISOString(),
            'ends_at' => now()->addDays(60)->toISOString(),
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', true);

    expect(AuditLog::query()->where('action', 'campaign.updated')->exists())->toBeTrue();

    $after = e2eRegister('after@e2e.test');

    expect(e2eLaunchGrantCount($after))->toBeGreaterThan(0)
        ->and(e2eGateFor($after)->effectivePlan($after, PlanAudience::RENTER)?->slug)->toBe('renter-premium')
        ->and(e2eGateFor($after)->can($after, PlanAudience::RENTER, 'ai_alerts'))->toBeTrue();
});

it('a muted notification type is suppressed when a real admin action fires the event', function () {
    $adminToken = User::factory()->withRole('admin')->create()
        ->createToken('admin')->plainTextToken;

    $muted = User::factory()->create();
    $control = User::factory()->create();

    $mutedVerification = IdentityVerification::factory()->pending()->create(['user_id' => $muted->id]);
    $controlVerification = IdentityVerification::factory()->pending()->create(['user_id' => $control->id]);

    $this->withToken($muted->createToken('phone')->plainTextToken)
        ->putJson('/api/v1/notification-preferences/identity_verified', ['is_muted' => true])
        ->assertOk()
        ->assertJsonPath('data.is_muted', true);

    foreach ([$mutedVerification, $controlVerification] as $verification) {
        app('auth')->forgetGuards();
        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", ['decision' => 'approve'])
            ->assertOk();
    }

    expect($muted->notifications()->where('type', 'identity_verified')->count())->toBe(0)
        ->and($control->notifications()->where('type', 'identity_verified')->count())->toBe(1);
});
