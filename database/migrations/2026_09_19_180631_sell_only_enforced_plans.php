<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sell only plans whose entitlements the code enforces (#130, decision D4).
 *
 * Of the seeded plan features only `max_active_listings` is read anywhere.
 * Agent Premium therefore buys nothing Pro doesn't, and Renter Explorer and
 * Renter Premium buy nothing at all. This takes those three off sale, and
 * because every promotional campaign granted a Premium plan, it also:
 *
 * - points the agent campaigns at Agent Pro, the same effective entitlement,
 *   so a trial never hands out a plan the pricing page doesn't sell;
 * - switches the renter campaigns off, since a renter trial unlocks nothing.
 *
 * **Why a migration and not the seeders.** Both seeders now write `is_active`
 * on create only (#105's rule: a seeder must not write what an operator
 * controls), so they can set it for a fresh install but can't change an
 * existing one. And running a seeder is an optional deploy step, which a
 * change like this can't depend on.
 *
 * **What it leaves alone:** grants and subscriptions already issued against
 * the hidden plans keep resolving until they expire, and every other campaign
 * column (an operator's `config`, dates, and the agent campaigns' on/off
 * switch). A missing row is skipped, so the migration is a no-op on a fresh
 * database where the seeders haven't run yet.
 */
return new class extends Migration
{
    /** Plans with no enforced entitlement beyond a cheaper plan's. */
    private const HIDDEN_PLANS = ['agent-premium', 'renter-explorer', 'renter-premium'];

    private const AGENT_CAMPAIGNS = ['launch-promo-agent', 'signup-trial-agent', 'verified-identity-bonus-agent', 'referral-agent'];

    private const RENTER_CAMPAIGNS = ['launch-promo-renter', 'signup-trial-renter', 'verified-identity-bonus-renter', 'referral-renter'];

    public function up(): void
    {
        DB::table('plans')->whereIn('slug', self::HIDDEN_PLANS)->update(['is_active' => false, 'updated_at' => now()]);

        $this->pointAgentCampaignsAt('agent-pro');

        DB::table('promotional_campaigns')->whereIn('slug', self::RENTER_CAMPAIGNS)->update(['is_active' => false, 'updated_at' => now()]);
    }

    /**
     * Puts the three plans back on sale and the agent campaigns back on
     * Premium: both were seeder-forced before, so their prior state is known.
     * The renter campaigns stay off, because their on/off switch belonged to an
     * operator and what it was before can't be recovered.
     */
    public function down(): void
    {
        DB::table('plans')->whereIn('slug', self::HIDDEN_PLANS)->update(['is_active' => true, 'updated_at' => now()]);

        $this->pointAgentCampaignsAt('agent-premium');
    }

    private function pointAgentCampaignsAt(string $planSlug): void
    {
        $planId = DB::table('plans')->where('slug', $planSlug)->value('id');

        if ($planId === null) {
            return;
        }

        DB::table('promotional_campaigns')->whereIn('slug', self::AGENT_CAMPAIGNS)->update(['plan_id' => $planId, 'updated_at' => now()]);
    }
};
