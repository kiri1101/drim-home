<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 9.2 — Audit table for admin dispute resolutions. One row per
     * resolved dispute, enforced by the unique constraint on `visit_id`.
     * Append-only: a single resolution is final, no edits or re-decisions.
     */
    public function up(): void
    {
        Schema::create('visit_dispute_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('visit_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 16);
            $table->text('notes')->nullable();
            $table->timestamp('resolved_at');
            $table->timestamps();

            $table->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_dispute_resolutions');
    }
};
