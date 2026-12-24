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
            $table->timestamp('processed_at')->nullable()->after('size');
            $table->unsignedInteger('width')->nullable()->after('processed_at');
            $table->unsignedInteger('height')->nullable()->after('width');

            $table->string('original_path')->nullable()->after('height');

            $table->decimal('exif_lat', 10, 7)->nullable()->after('original_path');
            $table->decimal('exif_long', 10, 7)->nullable()->after('exif_lat');
            $table->timestamp('exif_captured_at')->nullable()->after('exif_long');
        });

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_mediable_lookup_index
                ON media (mediable_type, mediable_id)'
        );

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_unprocessed_index
                ON media (id) WHERE processed_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_unprocessed_index');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_mediable_lookup_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn([
                'processed_at',
                'width',
                'height',
                'original_path',
                'exif_lat',
                'exif_long',
                'exif_captured_at',
            ]);
        });
    }
};
