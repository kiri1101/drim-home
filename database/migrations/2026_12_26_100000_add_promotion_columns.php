<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotional_campaigns', function (Blueprint $table): void {
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
        });

        Schema::table('plan_ends', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->nullable()->constrained('promotional_campaigns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_ends', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('campaign_id');
        });

        Schema::table('promotional_campaigns', function (Blueprint $table): void {
            $table->dropColumn(['stopped_at', 'disabled_at']);
        });
    }
};
