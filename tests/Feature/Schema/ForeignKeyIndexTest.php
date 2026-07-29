<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Issue #90. On PostgreSQL a foreign key creates a constraint and nothing else,
 * so an FK column is unindexed unless someone adds one explicitly. That gap
 * produced three findings one at a time (#30, #31, #89) before a sweep showed 38
 * of 70 FKs had no index.
 *
 * Fixing 38 stops the bleeding; it does not stop the 39th. This test pins the
 * whole set: any FK that is neither indexed nor on the allowlist below fails CI,
 * and skipping one deliberately means writing the reason down here.
 */

/**
 * FKs that are deliberately NOT indexed, each with the reason.
 *
 * Three grounds for skipping:
 *   BOUNDED  — reference/config table of at most a few hundred rows. The planner
 *              will prefer a sequential scan anyway, so an index is pure write
 *              cost.
 *   ATTRIB   — records who did something. Never filtered on, and the parent
 *              (a user) is soft-deleted, so no referential-integrity scan fires.
 *   UNUSED   — no query filters on it today. Revisit if one appears; the cost of
 *              adding an index later is one migration.
 *
 * @return list<string>
 */
function allowlistedUnindexedForeignKeys(): array
{
    return [
        // BOUNDED — reference data, a few hundred rows at most.
        'countries.default_currency_id',
        'country_currency.currency_id',
        'country_currency_gateway.currency_id',
        'country_currency_gateway.payment_gateway_id',
        'plans.currency_id',
        'plan_feature.feature_id',
        'promotional_campaigns.created_by',
        'promotional_campaigns.plan_id',

        // ATTRIB — "who performed this", never a query predicate.
        'identity_verifications.reviewed_by',
        'messages.deleted_by',
        'reports.reviewed_by',
        'user_grants.granted_by',
        'verification_audit_logs.performed_by',
        'visit_dispute_resolutions.admin_id',

        // UNUSED — no current query filters on these.
        'market_activities.currency_id',   // listings are never filtered by currency
        'payment_transactions.currency_id', // nor are payments
        'payment_transactions.plan_id',     // revenue-by-plan reporting does not exist yet
        'profiles.country_id',              // the geo-fence reads one user's own profile, by user_id
        'search_preferences.location_id',   // alert matching is not implemented
        'search_preferences.property_type_id',
    ];
}

it('has an index on every foreign key that is not deliberately allowlisted', function () {
    $unindexed = array_map(
        fn (object $row): string => "{$row->tbl}.{$row->col}",
        DB::select(<<<'SQL'
            SELECT
                c.conrelid::regclass::text AS tbl,
                a.attname                  AS col
            FROM pg_constraint c
            JOIN pg_attribute a
              ON a.attrelid = c.conrelid
             AND a.attnum   = ANY (c.conkey)
            WHERE c.contype = 'f'
              AND NOT EXISTS (
                  SELECT 1
                  FROM pg_index i
                  WHERE i.indrelid = c.conrelid
                    AND i.indkey[0] = a.attnum
              )
            ORDER BY 1, 2
        SQL),
    );

    $allowlist = allowlistedUnindexedForeignKeys();

    $unexpected = array_values(array_diff($unindexed, $allowlist));

    expect($unexpected)->toBe([], sprintf(
        "These foreign keys have no index leading with the FK column:\n  %s\n\n".
        'On PostgreSQL an FK is not an index. Either add one (CONCURRENTLY, outside a transaction) '.
        'or add it to allowlistedUnindexedForeignKeys() with the reason.',
        implode("\n  ", $unexpected),
    ));
});

it('keeps the allowlist free of entries that have since been indexed', function () {
    // Guards the other direction: an allowlist entry that gained an index is a
    // stale justification, and stale justifications are how the list rots into
    // something nobody trusts.
    $unindexed = array_map(
        fn (object $row): string => "{$row->tbl}.{$row->col}",
        DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS tbl, a.attname AS col
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY (c.conkey)
            WHERE c.contype = 'f'
              AND NOT EXISTS (
                  SELECT 1 FROM pg_index i
                  WHERE i.indrelid = c.conrelid AND i.indkey[0] = a.attnum
              )
        SQL),
    );

    $stale = array_values(array_diff(allowlistedUnindexedForeignKeys(), $unindexed));

    expect($stale)->toBe([], 'These are allowlisted as unindexed but now have an index — remove them: '.implode(', ', $stale));
});

it('indexes the agent listing lookup with user_id leading', function () {
    // Issue #89 specifically: GET /my-listings filters user_id, and column order
    // is the part a later migration can silently break.
    $definitions = indexDefinitionsFor('market_activities');

    expect(collect($definitions)->contains(fn (string $d): bool => str_contains($d, '(user_id, status)')))
        ->toBeTrue('market_activities needs an index leading with user_id: '.implode(' | ', $definitions));
});
