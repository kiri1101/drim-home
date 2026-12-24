<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function allowlistedUnindexedForeignKeys(): array
{
    return [
        'countries.default_currency_id',
        'country_currency.currency_id',
        'country_currency_gateway.currency_id',
        'country_currency_gateway.payment_gateway_id',
        'plans.currency_id',
        'plan_feature.feature_id',
        'promotional_campaigns.created_by',
        'promotional_campaigns.plan_id',

        'identity_verifications.reviewed_by',
        'messages.deleted_by',
        'reports.reviewed_by',
        'user_grants.granted_by',
        'verification_audit_logs.performed_by',
        'visit_dispute_resolutions.admin_id',

        'market_activities.currency_id',
        'payment_transactions.currency_id',
        'payment_transactions.plan_id',
        'profiles.country_id',
        'search_preferences.location_id',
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
    $definitions = indexDefinitionsFor('market_activities');

    expect(collect($definitions)->contains(fn (string $d): bool => str_contains($d, '(user_id, status)')))
        ->toBeTrue('market_activities needs an index leading with user_id: '.implode(' | ', $definitions));
});
