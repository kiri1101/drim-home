<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private const INDEX = 'identity_verifications_one_pending_per_user_unique';

    public function up(): void
    {
        $duplicates = DB::select(
            "SELECT user_id, COUNT(*) AS copies
               FROM identity_verifications
              WHERE status = 'pending' AND deleted_at IS NULL
           GROUP BY user_id HAVING COUNT(*) > 1"
        );

        if ($duplicates !== []) {
            throw new RuntimeException(
                'Cannot build '.self::INDEX.': these users have more than one pending verification: '
                .implode(', ', array_map(static fn (object $row): string => "user {$row->user_id} (x{$row->copies})", $duplicates))
                .'. Nothing has been changed. Decide each pair in the admin queue first (which one stands is a reviewer\'s call), then run this again.'
            );
        }

        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_class c JOIN pg_index i ON i.indexrelid = c.oid WHERE c.relname = ? AND i.indisvalid = false',
            [self::INDEX],
        );

        if ($invalid !== null) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::INDEX);
        }

        DB::statement(
            'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS '.self::INDEX.'
                ON identity_verifications (user_id)
             WHERE status = \'pending\' AND deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::INDEX);
    }
};
