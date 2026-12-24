<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $indexes = [
        'conversation_participants_user_id_conversation_id_index' => 'conversation_participants (user_id, conversation_id)',
        'conversations_updated_at_index' => 'conversations (updated_at)',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $target) {
            $this->dropInvalidNamesake($name);

            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} ON {$target}");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }

    private function dropInvalidNamesake(string $name): void
    {
        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_class c
               JOIN pg_index i ON i.indexrelid = c.oid
              WHERE c.relname = ? AND i.indisvalid = false',
            [$name],
        );

        if ($invalid !== null) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
