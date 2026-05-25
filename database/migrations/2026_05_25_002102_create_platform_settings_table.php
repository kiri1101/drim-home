<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 12.6 — slim DB-backed override store for a handful of admin-tunable
     * operational values. `key` mirrors the config dot-path (e.g.
     * `subscription.grace_days`) so the platform_setting() helper can fall back
     * to config($key) when no override is set. `value` is text + `value_type`
     * drives casting; a null `value` means "use the config default". This is a
     * config table, not domain data — no SoftDeletes (append-only convention).
     */
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('value_type', 16);
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
