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

// ---- The bug this closes ----------------------------------------------------

it('does not switch off a running launch promo when the seeder re-runs', function () {
    /*
     * The business-affecting half of #105, and the reason it was the worst of the
     * three: `launch-promo-*` ships inactive and is *started* by flipping
     * `is_active`. A deploy that seeded therefore switched a live promotional
     * campaign back off — no error, no log line, and diagnosed weeks later as
     * "conversions dropped".
     */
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
    // An agent campaign: it ships on, so switching it off is a real change
    // (the renter ones ship off since #130, which would make this vacuous).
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
    // The admin edit is a merge-patch, so a seeder rewrite would silently undo
    // whatever an operator tuned — here, a trial shortened from 30 days to 14.
    campaign('signup-trial-agent')->update(['config' => ['days_from_signup' => 14]]);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('signup-trial-agent')->config)->toBe(['days_from_signup' => 14]);
});

// ---- What the seeder still owns ---------------------------------------------

it('still corrects the identity columns it owns', function () {
    /*
     * The split is by owner, not a blanket freeze. `slug`, `name`, `type` and
     * `plan_id` are explicitly not admin-editable (see UpdateCampaignRequest), so
     * they remain the seeder's to fix — which is how a typo'd label ships.
     */
    campaign('signup-trial-agent')->update(['name' => 'Typo']);

    $this->seed(PromotionalCampaignSeeder::class);

    expect(campaign('signup-trial-agent')->name)->toBe('Agent Signup Trial');
});

// ---- Fresh installs are unaffected -------------------------------------------

it('seeds the agent campaigns on, except the launch promo, and every renter campaign off on a fresh install', function () {
    // No row exists, so the defaults apply — the create path has to keep working
    // or a new environment starts with nothing switched on. Renter campaigns
    // ship off since #130: no renter paid tier has an enforced feature.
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
    // #130: Premium buys nothing Pro doesn't and is off sale, so a trial of it
    // would hand users a plan they can't renew.
    expect(campaign('signup-trial-agent')->plan->slug)->toBe('agent-pro')
        ->and(campaign('referral-agent')->plan->slug)->toBe('agent-pro')
        ->and(campaign('signup-trial-renter')->plan->slug)->toBe('renter-premium');
});

it('corrects an agent campaign still pointing at Premium on re-run', function () {
    // plan_id is seeder-owned, so an environment seeded before #130 is fixed by
    // the next seed as well as by the data migration.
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
