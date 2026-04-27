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
        Schema::table('wallets', function (Blueprint $table) {
            $table->foreignId('currency_id')
                ->nullable()
                ->after('user_id')
                ->constrained('currencies')
                ->restrictOnDelete();
        });

        // Defensive backfill — no-op on a fresh DB. Required so the follow-up
        // migration can flip currency_id to NOT NULL safely.
        DB::statement(
            "UPDATE wallets SET currency_id = (SELECT id FROM currencies WHERE iso_code = 'XAF') WHERE currency_id IS NULL"
        );
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
    }
};
