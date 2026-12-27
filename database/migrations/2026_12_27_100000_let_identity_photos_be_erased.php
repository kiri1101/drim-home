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
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->string('document_path')->nullable()->change();
            $table->string('selfie_path')->nullable()->change();
            $table->timestamp('photos_due_at')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('identity_verifications')->whereNull('document_path')->update(['document_path' => '']);
        DB::table('identity_verifications')->whereNull('selfie_path')->update(['selfie_path' => '']);

        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->string('document_path')->nullable(false)->change();
            $table->string('selfie_path')->nullable(false)->change();
            $table->dropColumn('photos_due_at');
        });
    }
};
