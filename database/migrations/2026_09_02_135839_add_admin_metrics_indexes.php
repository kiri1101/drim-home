<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $indexes = [
        ['users_created_at_index', 'users', 'created_at'],
        ['user_subscriptions_status_ends_at_index', 'user_subscriptions', 'status, ends_at'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$name, $table, $columns]) {
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} ON {$table} ({$columns})");
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$name]) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
