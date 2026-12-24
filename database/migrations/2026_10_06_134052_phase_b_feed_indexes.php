<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private const AVAILABLE_FROM_INDEX = 'market_activities_available_from_id_index';

    private const DUPLICATE_MEDIA_INDEX = 'media_mediable_lookup_index';

    public function up(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::AVAILABLE_FROM_INDEX);
        DB::statement('CREATE INDEX CONCURRENTLY '.self::AVAILABLE_FROM_INDEX.' ON market_activities (available_from, id)');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::DUPLICATE_MEDIA_INDEX);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::AVAILABLE_FROM_INDEX);

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::DUPLICATE_MEDIA_INDEX);
        DB::statement('CREATE INDEX CONCURRENTLY '.self::DUPLICATE_MEDIA_INDEX.' ON media (mediable_type, mediable_id)');
    }
};
