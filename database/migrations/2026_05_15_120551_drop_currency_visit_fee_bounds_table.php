<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 14 — Pure SaaS pivot. visit_fee is now informational (settled
     * off-platform between renter and agent), so admin-tunable platform bounds
     * are no longer enforced.
     */
    public function up(): void
    {
        Schema::dropIfExists('currency_visit_fee_bounds');
    }

    public function down(): void
    {
        Schema::create('currency_visit_fee_bounds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('currency_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('min_fee', 12, 2);
            $table->decimal('max_fee', 12, 2);
            $table->decimal('default_fee', 12, 2);
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
