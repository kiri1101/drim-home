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
        Schema::table('market_activities', function (Blueprint $table) {
            $table->foreignId('currency_id')
                ->nullable()
                ->after('price')
                ->constrained('currencies')
                ->restrictOnDelete();

            $table->foreignId('country_id')
                ->nullable()
                ->after('currency_id')
                ->constrained('countries')
                ->restrictOnDelete();

            $table->decimal('visit_fee', 12, 2)
                ->nullable()
                ->after('country_id');
        });

        // Defensive backfill — no-op on a fresh DB. Required so we can flip
        // these columns to NOT NULL.
        DB::statement(
            "UPDATE market_activities SET
                currency_id = (SELECT id FROM currencies WHERE iso_code = 'XAF'),
                country_id  = (SELECT id FROM countries  WHERE iso_code = 'CM'),
                visit_fee   = 3000
             WHERE currency_id IS NULL OR country_id IS NULL OR visit_fee IS NULL"
        );

        DB::statement('ALTER TABLE market_activities ALTER COLUMN currency_id SET NOT NULL');
        DB::statement('ALTER TABLE market_activities ALTER COLUMN country_id  SET NOT NULL');
        DB::statement('ALTER TABLE market_activities ALTER COLUMN visit_fee   SET NOT NULL');

        Schema::table('market_activities', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }

    public function down(): void
    {
        Schema::table('market_activities', function (Blueprint $table) {
            $table->string('currency', 10)->default('XAF');
        });

        DB::statement('ALTER TABLE market_activities ALTER COLUMN currency_id DROP NOT NULL');
        DB::statement('ALTER TABLE market_activities ALTER COLUMN country_id  DROP NOT NULL');
        DB::statement('ALTER TABLE market_activities ALTER COLUMN visit_fee   DROP NOT NULL');

        Schema::table('market_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn('visit_fee');
        });
    }
};
