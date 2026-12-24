<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\PromotionalCampaign;
use Database\Seeders\PromotionalCampaignSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function campaign(string $slug): PromotionalCampaign
{
    return PromotionalCampaign::query()->where('slug', $slug)->firstOrFail();
}

it('does not switch off a running launch promo when the seeder re-runs', function () {
    campaign('launch-promo-agent')->update([
        'is_active' => true,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
    ]);

    $this->seed(PromotionalCampaignSeeder::class);

    $promo = campaign('launch-promo-agent');

    expect($promo->is_active)->toBeTrue()
        ->and($promo->starts_at)->not->toBeNull()
        ->and($promo->ends_at)->not->toBeNull();
});

it('does not re-enable a campaign an admin switched off', function () {
    campaign('referral-agent')->update(['is_active' => false]);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('referral-agent')->is_active)->toBeFalse();
});

it('does not switch off a renter campaign an admin turned on', function () {
    campaign('referral-renter')->update(['is_active' => true]);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('referral-renter')->is_active)->toBeTrue();
});

it('does not revert a tuned config', function () {
    campaign('signup-trial-agent')->update(['config' => ['days_from_signup' => 14]]);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('signup-trial-agent')->config)->toBe(['days_from_signup' => 14]);
});

it('still corrects the identity columns it owns', function () {
    campaign('signup-trial-agent')->update(['name' => 'Typo']);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('signup-trial-agent')->name)->toBe('Agent Signup Trial');
});

it('seeds the agent campaigns on, except the launch promo, and every renter campaign off on a fresh install', function () {
    expect(campaign('launch-promo-agent')->is_active)->toBeFalse()
        ->and(campaign('signup-trial-agent')->is_active)->toBeTrue()
        ->and(campaign('verified-identity-bonus-agent')->is_active)->toBeTrue()
        ->and(campaign('referral-agent')->is_active)->toBeTrue()
        ->and(campaign('launch-promo-renter')->is_active)->toBeFalse()
        ->and(campaign('signup-trial-renter')->is_active)->toBeFalse()
        ->and(campaign('verified-identity-bonus-renter')->is_active)->toBeFalse()
        ->and(campaign('referral-renter')->is_active)->toBeFalse();
});

it('points the agent campaigns at Pro, never at Premium', function () {
    expect(campaign('signup-trial-agent')->plan->slug)->toBe('agent-pro')
        ->and(campaign('referral-agent')->plan->slug)->toBe('agent-pro')
        ->and(campaign('signup-trial-renter')->plan->slug)->toBe('renter-premium');
});

it('corrects an agent campaign still pointing at Premium on re-run', function () {
    $premium = Plan::query()->where('slug', 'agent-premium')->value('id');
    campaign('signup-trial-agent')->update(['plan_id' => $premium]);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('signup-trial-agent')->plan->slug)->toBe('agent-pro');
});

it('is idempotent', function () {
    $this->seed(PromotionalCampaignSeeder::class);
    $this->seed(PromotionalCampaignSeeder::class);

    expect(PromotionalCampaign::query()->count())->toBe(8);
});
