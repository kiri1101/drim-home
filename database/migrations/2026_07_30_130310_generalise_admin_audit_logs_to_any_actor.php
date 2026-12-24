<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('admin_audit_logs', 'audit_logs');

        DB::statement('ALTER TABLE audit_logs RENAME COLUMN admin_id TO actor_id');
        DB::statement('ALTER TABLE audit_logs ALTER COLUMN actor_id DROP NOT NULL');
    }

    public function down(): void
    {
        $unrepresentable = DB::table('audit_logs')->whereNull('actor_id')->count();

        if ($unrepresentable > 0) {
            throw new RuntimeException(
                "Cannot reverse: {$unrepresentable} audit rows have no actor and the old column was NOT NULL."
            );
        }

        DB::statement('ALTER TABLE audit_logs ALTER COLUMN actor_id SET NOT NULL');
        DB::statement('ALTER TABLE audit_logs RENAME COLUMN actor_id TO admin_id');

        Schema::rename('audit_logs', 'admin_audit_logs');
    }
};
