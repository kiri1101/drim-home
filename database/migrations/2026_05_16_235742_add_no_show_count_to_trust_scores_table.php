<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trust_scores', function (Blueprint $table): void {
            $table->unsignedInteger('no_show_count')->default(0)->after('reports_against');
        });
    }

    public function down(): void
    {
        Schema::table('trust_scores', function (Blueprint $table): void {
            $table->dropColumn('no_show_count');
        });
    }
};
