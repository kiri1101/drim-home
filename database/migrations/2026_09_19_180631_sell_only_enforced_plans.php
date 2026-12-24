<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const HIDDEN_PLANS = ['agent-premium', 'renter-explorer', 'renter-premium'];

    private const AGENT_CAMPAIGNS = ['launch-promo-agent', 'signup-trial-agent', 'verified-identity-bonus-agent', 'referral-agent'];

    private const RENTER_CAMPAIGNS = ['launch-promo-renter', 'signup-trial-renter', 'verified-identity-bonus-renter', 'referral-renter'];

    public function up(): void
    {
        DB::table('plans')->whereIn('slug', self::HIDDEN_PLANS)->update(['is_active' => false, 'updated_at' => now()]);

        $this->pointAgentCampaignsAt('agent-pro');

        DB::table('promotional_campaigns')->whereIn('slug', self::RENTER_CAMPAIGNS)->update(['is_active' => false, 'updated_at' => now()]);
    }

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
