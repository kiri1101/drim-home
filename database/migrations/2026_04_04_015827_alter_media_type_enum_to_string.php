<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Convert media.type from PostgreSQL enum to varchar string.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE media ALTER COLUMN type TYPE varchar(255) USING type::text');
        DB::statement('DROP TYPE IF EXISTS media_type_check');
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE media ALTER COLUMN type TYPE varchar(255)');
    }
};
