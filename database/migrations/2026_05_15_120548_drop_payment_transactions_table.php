<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 14 — Pure SaaS pivot. The old top-up / visit-booking payment flow
     * is retired. Phase 11 will introduce a fresh `payment_transactions` schema
     * shaped for subscription charges, so we drop the table cleanly here.
     */
    public function up(): void
    {
        Schema::dropIfExists('payment_transactions');
    }

    /**
     * Reverse to the cumulative pre-drop schema (all migrations from
     * 2026_04_05_021339 through 2026_05_14_155520 collapsed).
     */
    public function down(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->string('gateway')->default('cinetpay');
            $table->string('gateway_transaction_id')->nullable()->unique();
            $table->string('purpose', 32)->default('topup');
            $table->foreignId('visit_id')->nullable()->constrained('visits')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('payment_method')->nullable();
            $table->string('status');
            $table->jsonb('gateway_response')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index('status');
        });
    }
};
