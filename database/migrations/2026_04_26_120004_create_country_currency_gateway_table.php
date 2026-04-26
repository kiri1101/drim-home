<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_currency_gateway', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_gateway_id')->constrained()->restrictOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(
                ['country_id', 'currency_id', 'payment_gateway_id'],
                'ccg_unique_triple'
            );
            $table->index(['country_id', 'currency_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('country_currency_gateway');
    }
};
