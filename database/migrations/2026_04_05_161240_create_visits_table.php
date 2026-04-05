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
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('market_activity_id')->constrained()->restrictOnDelete();
            $table->foreignId('renter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('agent_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->decimal('visit_fee', 12, 2);
            $table->string('currency', 10)->default('XAF');
            $table->string('status');
            $table->string('escrow_status')->nullable();
            $table->timestamp('renter_confirmed_at')->nullable();
            $table->timestamp('agent_confirmed_at')->nullable();
            $table->timestamp('escrow_deadline_at')->nullable();
            $table->timestamp('auto_released_at')->nullable();
            $table->decimal('renter_latitude', 10, 7)->nullable();
            $table->decimal('renter_longitude', 10, 7)->nullable();
            $table->decimal('agent_latitude', 10, 7)->nullable();
            $table->decimal('agent_longitude', 10, 7)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'escrow_deadline_at']);
            $table->index(['renter_id', 'status']);
            $table->index(['agent_id', 'status']);
            $table->index(['scheduled_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
