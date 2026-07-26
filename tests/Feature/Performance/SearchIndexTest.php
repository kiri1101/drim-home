<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// ── Audit finding HIGH-2 (#30) — missing composite search index ───
//
// The geo-fenced browse always runs
//   WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC
// and on PostgreSQL `foreignId()->constrained()` creates the FK but NOT an
// index, unlike MySQL/InnoDB. So country_id was unindexed and no composite
// matched the access path, leaving a seq scan plus a sort on every browse.
//
// Why these tests assert the index rather than an EXPLAIN plan on real data:
// the planner correctly prefers a sequential scan on a near-empty table, so a
// "must not Seq Scan" assertion would either be a lie or need thousands of
// seeded rows per run. Column *order* is the thing worth pinning — a composite
// only serves this query while country_id leads and created_at trails.

/** @return list<string> every index definition on the table */
function indexDefinitionsFor(string $table): array
{
    return array_map(
        fn (object $row): string => $row->indexdef,
        DB::select('SELECT indexdef FROM pg_indexes WHERE tablename = ?', [$table]),
    );
}

it('indexes market_activities on country_id, status and created_at in that order', function () {
    $matching = array_filter(
        indexDefinitionsFor('market_activities'),
        fn (string $definition): bool => str_contains($definition, '(country_id, status, created_at)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('can serve the geo-fenced browse from an index without sorting', function () {
    // enable_seqscan=off removes the small-table shortcut, so the plan shows
    // whether an index *can* serve this predicate and ordering at all — which
    // is the question the finding actually asks. Scoped to the transaction the
    // test already runs in, so it cannot leak into another test.
    DB::statement('SET LOCAL enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT * FROM market_activities
         WHERE status = 'active' AND country_id = 1
         ORDER BY created_at DESC"
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('market_activities_country_id_status_created_at_index')
        ->and($plan)->not->toContain('Sort Key');
});
