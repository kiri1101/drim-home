<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staging column for an email-address change.
     *
     * The address the user asked for lives here until they prove control of it;
     * `users.email` is not touched before then. Writing the new address straight
     * to `email` would move the account's login identity on request alone, so
     * anyone holding a session could take the account over and the real owner
     * would be locked out with no way to discover why.
     *
     * Deliberately NOT unique: two people may request the same address, and only
     * the first to confirm should get it. The unique constraint on `users.email`
     * is the real arbiter, enforced at confirmation time.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('pending_email')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('pending_email');
        });
    }
};
