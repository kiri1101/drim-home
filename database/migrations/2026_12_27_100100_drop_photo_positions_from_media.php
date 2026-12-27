<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['exif_lat', 'exif_long']);
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->decimal('exif_lat', 10, 7)->nullable();
            $table->decimal('exif_long', 10, 7)->nullable();
        });
    }
};
