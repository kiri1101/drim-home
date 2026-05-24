<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 12.1 — append-only audit trail for mutating admin actions
     * (suspend/reactivate, role changes, manual grants, campaign + setting
     * edits). One row per action, never edited or deleted. `action` is a slug
     * string (frontend maps copy, same convention as notification types).
     * `target` is a nullable morph so a single table covers actions against
     * users, campaigns, notification types, settings, etc.
     */
    public function up(): void
    {
        Schema::create('admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('action');
            $table->nullableMorphs('target');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
