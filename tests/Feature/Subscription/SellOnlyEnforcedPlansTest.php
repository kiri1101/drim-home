<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const D4_HIDDEN_PLANS = ['agent-premium', 'renter-explorer', 'renter-premium'];
const D4_AGENT_CAMPAIGNS = ['launch-promo-agent', 'signup-trial-agent', 'verified-identity-bonus-agent', 'referral-agent'];
const D4_RENTER_CAMPAIGNS = ['launch-promo-renter', 'signup-trial-renter', 'verified-identity-bonus-renter', 'referral-renter'];

function planActive(string $slug): bool
{
    return Plan::query()->where('slug', $slug)->value('is_active');
}

it('puts only plans with an enforced entitlement on sale on a fresh install', function () {
    expect(Plan::query()->where('is_active', true)->orderBy('slug')->pluck('slug')->all())
        ->toBe(['agent-free', 'agent-pro', 'renter-free']);
});

it('refuses a subscription to Agent Premium before any payment starts', function () {
    Http::fake();
    $premium = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/subscriptions/{$premium->uuid}/subscribe")
        ->assertStatus(422)
        ->assertJsonPath('code', 'PLAN_NOT_AVAILABLE');

    Http::assertNothingSent();
});

it('does not put a plan back on sale when the seeder re-runs', function () {
    Plan::query()->where('slug', 'agent-pro')->update(['is_active' => false]);

    $this->seed(PlanSeeder::class);

    expect(planActive('agent-pro'))->toBeFalse();
});

function sellOnlyEnforcedPlansMigration(): object
{
    return require database_path('migrations/2026_09_19_180631_sell_only_enforced_plans.php');
}

function restorePreD4State(): void
{
    Plan::query()->update(['is_active' => true]);

    $premium = Plan::query()->whereIn('slug', ['agent-premium', 'renter-premium'])->pluck('id', 'slug');

    PromotionalCampaign::query()->whereIn('slug', D4_AGENT_CAMPAIGNS)->update(['plan_id' => $premium['agent-premium']]);
    PromotionalCampaign::query()->whereIn('slug', D4_RENTER_CAMPAIGNS)->update(['plan_id' => $premium['renter-premium']]);
    PromotionalCampaign::query()->whereIn('slug', ['signup-trial-renter', 'verified-identity-bonus-renter', 'referral-renter'])
        ->update(['is_active' => true]);
}

it('takes the three plans off sale in an existing database', function () {
    restorePreD4State();

    sellOnlyEnforcedPlansMigration()->up();

    foreach (D4_HIDDEN_PLANS as $slug) {
        expect(planActive($slug))->toBeFalse("{$slug} should be off sale");
    }
    expect(planActive('agent-pro'))->toBeTrue()
        ->and(planActive('agent-free'))->toBeTrue()
        ->and(planActive('renter-free'))->toBeTrue();
});

it('points the agent campaigns at Pro and switches the renter campaigns off in an existing database', function () {
    restorePreD4State();
    PromotionalCampaign::query()->where('slug', 'launch-promo-agent')->update(['is_active' => true]);

    sellOnlyEnforcedPlansMigration()->up();

    $campaigns = PromotionalCampaign::query()->with('plan')->get()->keyBy('slug');

    foreach (D4_AGENT_CAMPAIGNS as $slug) {
        expect($campaigns[$slug]->plan->slug)->toBe('agent-pro', "{$slug} should grant Pro");
    }
    foreach (D4_RENTER_CAMPAIGNS as $slug) {
        expect($campaigns[$slug]->is_active)->toBeFalse("{$slug} should be off");
    }
    expect($campaigns['launch-promo-agent']->is_active)->toBeTrue();
});

it('puts the plans back on sale and the agent campaigns back on Premium when rolled back', function () {
    restorePreD4State();
    $migration = sellOnlyEnforcedPlansMigration();
    $migration->up();

    $migration->down();

    foreach (D4_HIDDEN_PLANS as $slug) {
        expect(planActive($slug))->toBeTrue("{$slug} should be back on sale");
    }
    expect(PromotionalCampaign::query()->where('slug', 'signup-trial-agent')->firstOrFail()->plan->slug)
        ->toBe('agent-premium');
});
