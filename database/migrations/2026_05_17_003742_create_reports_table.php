<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 9.3 — User-submitted reports. Polymorphic on the reportable
     * target so a single table backs reports against users (scam agents,
     * abusive renters) and reports against listings (fake / duplicate /
     * misleading). The unique tuple (reporter_id, reportable_*) prevents a
     * single user from spamming reports on the same target.
     */
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('reportable_type');
            $table->unsignedBigInteger('reportable_id');
            $table->string('reason', 64);
            $table->text('details')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['reportable_type', 'reportable_id']);
            $table->index('status');
            $table->unique(['reporter_id', 'reportable_type', 'reportable_id'], 'reports_reporter_target_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
