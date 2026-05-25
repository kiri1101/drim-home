<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks the moment a profile first crossed the completion threshold
     * (bio + avatar_url + business_phone). Nullable so existing/incomplete
     * profiles read as "not yet completed". Persisting the timestamp makes the
     * ProfileCompleted event fire exactly once — re-saving a complete profile
     * never re-triggers the grant/notification listeners.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->timestamp('profile_completed_at')->nullable()->after('avatar_url');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn('profile_completed_at');
        });
    }
};
