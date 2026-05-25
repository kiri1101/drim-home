<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 12.5 — registry of the notification types the app can emit. `key`
     * matches each Notification's databaseType() slug; the listener gate and
     * the admin/user preference UIs all key off it. Admins can disable a type
     * globally via `is_active`.
     */
    public function up(): void
    {
        Schema::create('notification_types', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 16);
            $table->jsonb('default_channels');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_types');
    }
};
