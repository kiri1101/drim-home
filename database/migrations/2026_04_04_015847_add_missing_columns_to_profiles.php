<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add agency/agent-related columns to profiles table.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('agency_name')->nullable()->after('status');
            $table->jsonb('zone_coverage')->nullable()->after('agency_name');
            $table->smallInteger('years_experience')->nullable()->after('zone_coverage');
            $table->text('bio')->nullable()->after('years_experience');
            $table->string('avatar_url')->nullable()->after('bio');
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn([
                'agency_name',
                'zone_coverage',
                'years_experience',
                'bio',
                'avatar_url',
            ]);
        });
    }
};
