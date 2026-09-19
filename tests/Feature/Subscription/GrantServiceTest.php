<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Subscription\GrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function grantService(): GrantService
{
    return app(GrantService::class);
}

it('issues a signup-trial grant from every live signup campaign', function () {
    // The renter campaign ships switched off (#130); switched on, it grants too.
    PromotionalCampaign::query()->where('slug', 'signup-trial-renter')->update(['is_active' => true]);
    $user = User::factory()->create();

    grantService()->applySignupGrants($user);

    $grants = UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::SIGNUP->value)
        ->get();

    expect($grants)->toHaveCount(2);
    expect($grants->load('plan')->pluck('plan.slug')->sort()->values()->all())
        ->toBe(['agent-pro', 'renter-premium']);
});

it('is idempotent — re-running applySignupGrants does not duplicate grants', function () {
    $user = User::factory()->create();
    grantService()->applySignupGrants($user);
    grantService()->applySignupGrants($user);

    expect(UserGrant::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('honors campaign window: inactive launch-promo does not grant', function () {
    $user = User::factory()->create();
    grantService()->applySignupGrants($user);

    expect(UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::LAUNCH->value)
        ->count())->toBe(0);
});

it('activates launch-promo with grant_until_campaign_end aligning to ends_at', function () {
    $user = User::factory()->create();

    PromotionalCampaign::query()
        ->where('slug', 'launch-promo-renter')
        ->update([
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(60),
        ]);

    grantService()->applySignupGrants($user);

    $grant = UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::LAUNCH->value)
        ->first();

    expect($grant)->not->toBeNull();
    expect($grant->expires_at->isSameDay(now()->addDays(60)))->toBeTrue();
});

it('issueForAction grants one per matching audience campaign and is idempotent', function () {
    // Two matching campaigns: the renter one ships switched off (#130).
    PromotionalCampaign::query()->where('slug', 'verified-identity-bonus-renter')->update(['is_active' => true]);
    $user = User::factory()->create();

    $first = grantService()->issueForAction($user, 'identity_verified');
    $second = grantService()->issueForAction($user, 'identity_verified');

    expect($first)->toHaveCount(2);
    expect(collect($second)->pluck('id')->sort()->values()->all())
        ->toBe(collect($first)->pluck('id')->sort()->values()->all());
});

it('issueForAction returns an empty array when no matching campaign exists', function () {
    $user = User::factory()->create();

    expect(grantService()->issueForAction($user, 'never_seen_trigger'))->toBe([]);
});

it('issues a referral pair (inviter + invitee)', function () {
    $inviter = User::factory()->create();
    $invitee = User::factory()->create();

    [$inviterGrant, $inviteeGrant] = grantService()->issueReferralPair($inviter, $invitee);

    expect($inviterGrant)->not->toBeNull();
    expect($inviteeGrant)->not->toBeNull();
    expect($inviterGrant->referred_user_id)->toBe($invitee->id);
    expect($inviteeGrant->inviter_id)->toBe($inviter->id);
});

it('blocks self-referrals', function () {
    $user = User::factory()->create();

    [$a, $b] = grantService()->issueReferralPair($user, $user);

    expect($a)->toBeNull();
    expect($b)->toBeNull();
});

it('blocks an invitee from redeeming a second referral code', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();

    grantService()->issueReferralPair($a, $c);
    [$inviter, $invitee] = grantService()->issueReferralPair($b, $c);

    expect($inviter)->toBeNull();
    expect($invitee)->toBeNull();
});

it('allows an inviter to refer multiple distinct invitees', function () {
    $inviter = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();

    [$first] = grantService()->issueReferralPair($inviter, $b);
    [$second] = grantService()->issueReferralPair($inviter, $c);

    expect($first)->not->toBeNull();
    expect($second)->not->toBeNull();
    expect($first->id)->not->toBe($second->id);
});

it('issueReferralPair is idempotent on the same pair', function () {
    $inviter = User::factory()->create();
    $invitee = User::factory()->create();

    grantService()->issueReferralPair($inviter, $invitee);
    [$a, $b] = grantService()->issueReferralPair($inviter, $invitee);

    expect($a)->toBeNull();
    expect($b)->toBeNull();
});

it('issueManual writes a grant with reason and granted_by', function () {
    $user = User::factory()->create();
    $admin = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    $grant = grantService()->issueManual($user, $plan, 14, 'compensation for outage', $admin);

    expect($grant->source)->toBe(GrantSource::MANUAL);
    expect($grant->reason)->toBe('compensation for outage');
    expect($grant->granted_by)->toBe($admin->id);
    expect($grant->expires_at->isSameDay(now()->addDays(14)))->toBeTrue();
});

it('issueManual rejects zero or negative durations', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    expect(fn () => grantService()->issueManual($user, $plan, 0, 'test'))
        ->toThrow(RuntimeException::class);
});

it('signup grants flow through to FeatureGateService::effectivePlan', function () {
    $user = User::factory()->create();
    grantService()->applySignupGrants($user);

    expect($user->activePlan(PlanAudience::AGENT)?->slug)->toBe('agent-pro');
    expect($user->activePlan(PlanAudience::RENTER))->toBeNull();
});
