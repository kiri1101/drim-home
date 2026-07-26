<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When this agent was cleared to put listings in front of renters.
     *
     * Null means they cannot publish — the column is default-deny, so a brand new
     * agent account can build inventory but reach nobody until an admin approves
     * their identity. Audit #25 [SEC-13] existed because the `agent` role was
     * self-declared at registration and nothing stood between that and a live
     * listing.
     *
     * A timestamp rather than a boolean: it records *when* the clearance was
     * given, which a flag cannot, and matches how this schema already models
     * state (`profile_completed_at`, `reviewed_at`, `cooldown_until`). The reason
     * for any later revocation lives in `admin_audit_logs`, which already stores
     * one and is already append-only.
     *
     * Not mass-assignable — it gates a capability, so it follows the same rule as
     * `profiles.status` and `country_id` (audit SEC-11).
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->timestamp('publishing_enabled_at')->nullable()->after('years_experience');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn('publishing_enabled_at');
        });
    }
};
