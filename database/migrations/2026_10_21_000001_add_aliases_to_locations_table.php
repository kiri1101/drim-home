<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Other names a location goes by (#167): spellings people type ("Ndobong" for
 * Ndogbong) and names a place had before the review renamed it ("Makepe").
 * Search and the agents' neighbourhood picker match on them as well as on the
 * name.
 *
 * Nullable, and null means "never set": the seeder fills only a null value, so
 * an alias list an admin edits later is never overwritten. No index, because
 * nothing filters on it in SQL: the picker matches against the cached tree.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->jsonb('aliases')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('aliases');
        });
    }
};
