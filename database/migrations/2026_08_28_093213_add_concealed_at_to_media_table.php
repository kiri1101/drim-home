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
            $table->timestamp('concealed_at')->nullable()->after('processed_at');
        });

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_concealed_index
                ON media (id) WHERE concealed_at IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_concealed_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('concealed_at');
        });
    }
};
