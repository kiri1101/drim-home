<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demo data only (Phase C1): rows that share one set of stock-photo files
     * under demo/{pool_key}/ instead of owning their own derivatives. About
     * 37,500 demo rows point at 80 photos; real files per row would mean
     * roughly 225,000 files.
     *
     * Never set in production: `app:verify-production-safety` fails if any row
     * carries one. No index, because nothing queries by it. A nullable column
     * without a default is a metadata-only change on PostgreSQL, so it takes
     * no table rewrite and no long lock.
     */
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->string('pool_key', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('pool_key');
        });
    }
};
