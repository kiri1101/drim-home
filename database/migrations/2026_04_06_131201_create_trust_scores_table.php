<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trust_scores', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('score', 5, 2)->default(50.00);
            $table->unsignedInteger('total_reviews')->default(0);
            $table->decimal('avg_rating', 3, 2)->nullable();
            $table->unsignedInteger('disputes_won')->default(0);
            $table->unsignedInteger('disputes_lost')->default(0);
            $table->unsignedInteger('reports_against')->default(0);
            $table->timestamp('last_computed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('score');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trust_scores');
    }
};
