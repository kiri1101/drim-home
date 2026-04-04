<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('market_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->comment('the user who listed the property for rent or sale')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('type')->index();
            $table->decimal('price', 12, 2)->index();
            $table->string('currency', 10)->default('XAF');
            $table->string('status')->index();
            $table->date('available_from')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['property_id', 'status', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('market_activities');
    }
};
