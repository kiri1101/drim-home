<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * #225: addresses are matched in one form only, trimmed and lowercased, and
 * this brings the rows already stored to that form.
 *
 * Two rows that differ only by case would collide on users_email_unique once
 * lowercased. Merging two accounts is a human decision (which one keeps the
 * listings, the visits, the trust score?), so the migration changes nothing
 * and names them instead. No index is created, so CONCURRENTLY doesn't apply.
 */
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

    /**
     * Lowercasing can't be undone, and nothing needs undoing: the stored form
     * is the one every lookup now uses.
     */
    public function down(): void {}
};
