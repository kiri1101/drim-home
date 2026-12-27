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
        Schema::create('agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document', 16);
            $table->string('version', 40);
            $table->string('action', 16);
            $table->timestamp('created_at');
            $table->index(['user_id', 'document', 'id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION refuse_agreement_change() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND pg_trigger_depth() > 1 THEN
                    RETURN OLD;
                END IF;

                RAISE EXCEPTION 'A recorded agreement never changes and goes only with its account.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER agreements_never_change BEFORE UPDATE OR DELETE ON agreements
                FOR EACH ROW EXECUTE FUNCTION refuse_agreement_change();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');

        DB::unprepared('DROP FUNCTION IF EXISTS refuse_agreement_change()');
    }
};
