<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->foreignId('currency_id')
                ->nullable()
                ->after('amount')
                ->constrained('currencies')
                ->restrictOnDelete();
        });

        // Defensive backfill — no-op on a fresh DB.
        DB::statement(
            'UPDATE payment_transactions
                SET currency_id = (SELECT id FROM currencies WHERE iso_code = payment_transactions.currency)
              WHERE currency_id IS NULL'
        );

        DB::statement('ALTER TABLE payment_transactions ALTER COLUMN currency_id SET NOT NULL');

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('currency', 10)->default('XAF');
        });

        DB::statement('ALTER TABLE payment_transactions ALTER COLUMN currency_id DROP NOT NULL');

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
    }
};
