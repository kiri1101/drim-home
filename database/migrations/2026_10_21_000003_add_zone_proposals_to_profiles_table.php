<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Areas an agent works in that the Douala list doesn't have yet (#167).
 *
 * `zone_coverage` now holds references to the reviewed list, so a place it
 * lacks needs somewhere to go: here, as the agent typed it, for an admin to
 * add to the list (#226). Nullable jsonb, no index: nothing filters on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->jsonb('zone_proposals')->nullable()->after('zone_coverage');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn('zone_proposals');
        });
    }
};
