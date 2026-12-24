<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->text('endpoint');

            $table->string('public_key');
            $table->string('auth_token');

            $table->string('user_agent', 512)->nullable();

            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        DB::statement(
            'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS push_subscriptions_endpoint_unique
                ON push_subscriptions (md5(endpoint))'
        );

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS push_subscriptions_user_index
                ON push_subscriptions (user_id)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
