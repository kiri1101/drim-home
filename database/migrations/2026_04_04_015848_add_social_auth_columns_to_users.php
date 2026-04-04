<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add social auth columns and make password nullable on users table.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->string('social_provider')->nullable()->after('remember_token');
            $table->string('social_provider_id')->nullable()->after('social_provider');

            $table->unique(['social_provider', 'social_provider_id']);
        });

        // Make password nullable for social-only users
        DB::statement('ALTER TABLE users ALTER COLUMN password DROP NOT NULL');
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN password SET NOT NULL");

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['social_provider', 'social_provider_id']);
            $table->dropColumn(['phone_verified_at', 'social_provider', 'social_provider_id']);
        });
    }
};
