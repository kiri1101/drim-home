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
        // Drop the legacy single-wallet-per-user constraint.
        Schema::table('wallets', function (Blueprint $table) {
            $table->dropUnique('wallets_user_id_unique');
        });

        // Flip currency_id to NOT NULL now that backfill ran in the previous migration.
        DB::statement('ALTER TABLE wallets ALTER COLUMN currency_id SET NOT NULL');

        Schema::table('wallets', function (Blueprint $table) {
            $table->unique(['user_id', 'currency_id']);
            $table->dropColumn('currency');
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->string('currency', 10)->default('XAF');
            $table->dropUnique(['user_id', 'currency_id']);
        });

        DB::statement('ALTER TABLE wallets ALTER COLUMN currency_id DROP NOT NULL');

        Schema::table('wallets', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }
};
