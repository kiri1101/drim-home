<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('market_activities')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'active')
            ->whereIn('property_id', DB::table('properties')->whereNotNull('deleted_at')->select('id'))
            ->update(['deleted_at' => now()]);
    }

    public function down(): void {}
};
