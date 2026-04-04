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
        Schema::create('renter_situations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('situation');
            $table->string('searching_for')->nullable();
            $table->string('current_city')->nullable();
            $table->string('current_neighborhood')->nullable();
            $table->string('current_property_type')->nullable();
            $table->decimal('current_rent', 12, 2)->nullable();
            $table->string('current_rent_currency', 10)->default('XAF');
            $table->jsonb('extra_data')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('renter_situations');
    }
};
