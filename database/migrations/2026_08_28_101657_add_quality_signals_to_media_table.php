<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->char('perceptual_hash', 16)->nullable()->after('height');

            $table->float('sharpness')->nullable()->after('perceptual_hash');
        });

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_hash_lookup_index
                ON media (mediable_type, mediable_id)
             WHERE perceptual_hash IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_hash_lookup_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['perceptual_hash', 'sharpness']);
        });
    }
};
