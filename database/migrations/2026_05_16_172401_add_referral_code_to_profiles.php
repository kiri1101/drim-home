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
            $table->string('referral_code', 12)->nullable()->unique();
        });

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

    private static function generateCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Profile::query()->where('referral_code', $code)->exists());

        return $code;
    }
};
