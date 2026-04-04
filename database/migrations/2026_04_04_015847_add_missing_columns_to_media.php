<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add mime_type, size, and alt_text columns to media table.
     */
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('mime_type')->nullable()->after('url');
            $table->unsignedInteger('size')->nullable()->after('mime_type');
            $table->string('alt_text')->nullable()->after('size');
        });
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['mime_type', 'size', 'alt_text']);
        });
    }
};
