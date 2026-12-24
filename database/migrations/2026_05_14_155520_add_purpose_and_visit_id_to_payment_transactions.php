<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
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
