<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 14 — Pure SaaS pivot. The platform no longer touches transactional
     * money so the escrow state machine and currency_id (used only for escrow
     * accounting) come off the visits table. `visit_fee` stays as informational
     * metadata.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropIndex(['status', 'escrow_deadline_at']);
        });

        Schema::table('visits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('currency_id');
            $table->dropColumn(['escrow_status', 'escrow_deadline_at']);
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->string('escrow_status')->nullable()->after('status');
            $table->timestamp('escrow_deadline_at')->nullable()->after('agent_confirmed_at');
            $table->foreignId('currency_id')
                ->nullable()
                ->after('visit_fee')
                ->constrained('currencies')
                ->restrictOnDelete();
        });

        Schema::table('visits', function (Blueprint $table): void {
            $table->index(['status', 'escrow_deadline_at']);
        });
    }
};
