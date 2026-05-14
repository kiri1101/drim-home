<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 5.6 — gateway-funded booking.
     *
     * `purpose` distinguishes a plain wallet top-up from a payment that's
     * routed through the wallet specifically to fund a visit booking. The
     * webhook handler uses this to decide whether to merely credit the
     * wallet (topup) or also debit to escrow and flip a Visit (visit_booking).
     *
     * `visit_id` is the link that lets the webhook find the awaiting_payment
     * Visit to settle. Nullable because plain top-ups have no associated visit.
     */
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->string('purpose', 32)->default('topup')->after('gateway_transaction_id');
            $table->foreignId('visit_id')->nullable()->after('purpose')
                ->constrained('visits')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('visit_id');
            $table->dropColumn('purpose');
        });
    }
};
