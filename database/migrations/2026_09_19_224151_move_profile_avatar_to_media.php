<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->foreignId('avatar_media_id')->nullable()->after('bio')->constrained('media')->nullOnDelete();

            $table->index('avatar_media_id');

            $table->dropColumn('avatar_url');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('avatar_media_id');
            $table->string('avatar_url')->nullable()->after('bio');
        });
    }
};
