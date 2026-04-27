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
        Schema::table('profiles', function (Blueprint $table) {
            $table->foreignId('country_id')
                ->nullable()
                ->after('user_id')
                ->constrained('countries')
                ->restrictOnDelete();
        });

        // Defensive backfill — no-op on a fresh DB.
        DB::statement(
            "UPDATE profiles SET country_id = (SELECT id FROM countries WHERE iso_code = 'CM') WHERE country_id IS NULL"
        );

        DB::statement('ALTER TABLE profiles ALTER COLUMN country_id SET NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE profiles ALTER COLUMN country_id DROP NOT NULL');

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('country_id');
        });
    }
};
