<?php

declare(strict_types=1);

use App\Enums\BillingPeriod;
use App\Enums\PlanAudience;
use App\Models\Feature;
use App\Models\Plan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds six plans across both audiences in the expected tier order', function () {
    $agents = Plan::query()
        ->where('audience', PlanAudience::AGENT)
        ->orderBy('tier_rank')
        ->pluck('slug')
        ->all();

    $renters = Plan::query()
        ->where('audience', PlanAudience::RENTER)
        ->orderBy('tier_rank')
        ->pluck('slug')
        ->all();

    expect($agents)->toBe(['agent-free', 'agent-pro', 'agent-premium']);
    expect($renters)->toBe(['renter-free', 'renter-explorer', 'renter-premium']);
});

it('seeds plan features with json-encoded values', function () {
    $pro = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $premium = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    expect($pro->features()->where('slug', 'max_active_listings')->first()->pivot->value)
        ->toBe('-1');

    expect($premium->features()->pluck('slug')->all())
        ->toContain('featured_placement', 'search_priority', 'monthly_performance_report');
});

it('exposes monthly billing on every seeded plan', function () {
    Plan::query()->get()->each(function (Plan $plan): void {
        expect($plan->billing_period)->toBe(BillingPeriod::MONTHLY);
        expect($plan->is_active)->toBeTrue();
        expect($plan->currency->iso_code)->toBe('XAF');
    });
});

it('enforces unique (audience, tier_rank) so duplicate tiers cannot be created', function () {
    Plan::factory()->forAgents(7)->create();

    expect(fn () => Plan::factory()->forAgents(7)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('lists all canonical features as seeded reference data', function () {
    $slugs = Feature::query()->pluck('slug')->all();

    expect($slugs)->toContain(
        'max_active_listings',
        'listing_analytics',
        'featured_placement',
        'heatmaps',
        'ai_alerts',
        'find_my_neighborhood',
    );
});
