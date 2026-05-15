<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 14 — Pure SaaS pivot. The platform no longer holds user balances.
     * Drop the wallets table now that no FK references remain (payment_transactions
     * and wallet_transactions were dropped in the preceding migrations).
     */
    public function up(): void
    {
        Schema::dropIfExists('wallets');
    }

    /**
     * Recreate the post-Phase-5.5 wallet schema: per-currency uniqueness on
     * (user_id, currency_id), NOT NULL currency_id FK.
     */
    public function down(): void
    {
        Schema::create('wallets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->decimal('balance', 14, 2)->default(0);
            $table->boolean('is_frozen')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'currency_id']);
        });
    }
};
