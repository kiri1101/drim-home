<?php

declare(strict_types=1);

use App\Models\Profile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            // Short, URL-safe, non-PII referral code. UUIDs would work but feel
            // bulky in a shareable URL.
            $table->string('referral_code', 12)->nullable()->unique();
        });

        // Backfill any existing profiles with a generated code so the NOT NULL
        // flip below succeeds.
        Profile::query()->whereNull('referral_code')->cursor()->each(function (Profile $profile): void {
            $profile->referral_code = static::generateCode();
            $profile->saveQuietly();
        });

        DB::statement('ALTER TABLE profiles ALTER COLUMN referral_code SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn('referral_code');
        });
    }

    /**
     * Mirror of Profile::generateReferralCode() — duplicated here so the
     * migration doesn't depend on app code that may evolve.
     */
    private static function generateCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Profile::query()->where('referral_code', $code)->exists());

        return $code;
    }
};
