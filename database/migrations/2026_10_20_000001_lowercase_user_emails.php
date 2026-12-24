<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $twins = DB::table('users')
            ->selectRaw('lower(trim(email)) as address')
            ->groupByRaw('lower(trim(email))')
            ->havingRaw('count(*) > 1')
            ->orderBy('address')
            ->pluck('address');

        if ($twins->isNotEmpty()) {
            throw new RuntimeException(
                'Addresses differing only by case: '.$twins->implode(', ').'. Merge or rename them first (#225).'
            );
        }

        DB::table('users')->update(['email' => DB::raw('lower(trim(email))')]);
        DB::table('users')->whereNotNull('pending_email')->update(['pending_email' => DB::raw('lower(trim(pending_email))')]);
    }

    public function down(): void {}
};
