<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.5 — Greenfield payment_transactions table shaped for
     * subscription charges (the pre-pivot table was dropped in Phase 14).
     *
     * Differences from the historical schema:
     *   - No `wallet_id` (no wallet exists anymore).
     *   - No `visit_id` (visits no longer transact money).
     *   - `plan_id` instead — every subscription_charge points at the plan
     *     it pays for; nullable so future purposes can leave it null.
     *   - `purpose` is a string-backed PHP enum, currently
     *     `subscription_charge` only; future values slot in here.
     */
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('gateway')->default('cinetpay');
            $table->string('gateway_transaction_id')->nullable()->unique();
            $table->string('purpose', 32);
            $table->decimal('amount', 14, 2);
            $table->string('payment_method')->nullable();
            $table->string('status', 16);
            $table->jsonb('gateway_response')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
