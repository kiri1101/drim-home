<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_activities', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable();
            $table->timestamp('kept_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('market_activities', function (Blueprint $table): void {
            $table->dropColumn(['published_at', 'kept_at']);
        });
    }
};
