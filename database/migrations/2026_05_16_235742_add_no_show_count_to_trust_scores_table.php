<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 9.1 — no-show penalty mechanic. Adds a per-user no-show counter
     * to trust_scores so the recompute pipeline can fold it in alongside
     * disputes_won/disputes_lost/reports_against. Incremented by
     * `visits:process-confirmations` when a SCHEDULED visit ages past
     * scheduled_at + grace_hours without both parties confirming.
     */
    public function up(): void
    {
        Schema::table('trust_scores', function (Blueprint $table): void {
            $table->unsignedInteger('no_show_count')->default(0)->after('reports_against');
        });
    }

    public function down(): void
    {
        Schema::table('trust_scores', function (Blueprint $table): void {
            $table->dropColumn('no_show_count');
        });
    }
};
