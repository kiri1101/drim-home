<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Browser push endpoints, one row per installed app per device (#115).
 *
 * Runs outside a transaction for CREATE INDEX CONCURRENTLY (epic #83 invariant).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            /*
             * The push service URL the browser hands us. `text` rather than a
             * bounded string: the spec sets no limit, and FCM has lengthened
             * these before — truncating one silently breaks delivery to that
             * device with no error anywhere.
             */
            $table->text('endpoint');

            // ECDH public key and auth secret from the browser's subscription.
            // Together with our VAPID key they encrypt the payload (RFC 8291) —
            // the push service itself never sees the plaintext.
            $table->string('public_key');
            $table->string('auth_token');

            /*
             * Which device this is, so a user revoking access can tell them apart.
             * Nullable: the header is not guaranteed, and a missing one is not a
             * reason to refuse a subscription.
             */
            $table->string('user_agent', 512)->nullable();

            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        /*
         * An endpoint identifies one browser subscription globally, so it can
         * belong to exactly one row. Enforced in the database rather than only in
         * the service, because the failure it prevents — a shared device
         * delivering one person's notifications to another — is the kind that
         * must not depend on a code path being taken.
         *
         * Hashed: a btree entry is capped near 2704 bytes and these are
         * unbounded, so indexing the raw column would work until the day a push
         * service issued a long endpoint and inserts started failing.
         */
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
