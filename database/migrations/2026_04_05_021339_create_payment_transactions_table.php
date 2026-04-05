<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only payment transaction log — no SoftDeletes.
     */
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->string('gateway')->default('cinetpay');
            $table->string('gateway_transaction_id')->nullable()->unique();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 10)->default('XAF');
            $table->string('payment_method')->nullable();
            $table->string('status');
            $table->jsonb('gateway_response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
