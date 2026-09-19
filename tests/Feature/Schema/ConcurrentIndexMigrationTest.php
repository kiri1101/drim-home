<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * The standing rule from #90: every migration that adds an index to a table
 * that already exists builds it CONCURRENTLY.
 *
 * A plain CREATE INDEX holds an ACCESS EXCLUSIVE lock on the table for the whole
 * build, blocking every read and write to it. That is invisible on an empty
 * database, which is exactly how this became a three-migration problem instead
 * of a one-migration one: each was individually waved through as it landed,
 * because on a development machine each was genuinely harmless.
 *
 * This test is the thing that stops a fourth. It also documents, in the
 * allowlist below, the cases where the rule legitimately cannot apply.
 */

/**
 * Migrations that add an index or unique constraint to an existing table
 * without CONCURRENTLY, each with the reason it is allowed to.
 *
 * Two grounds for allowing one:
 *
 *   COLUMN     — the index is added in the same `ALTER TABLE` as the column it
 *                indexes. A concurrent build needs that column already
 *                committed, so complying means splitting one migration into
 *                two — for a lock that is instantaneous on the empty table
 *                these all ran against.
 *   CONSTRAINT — `$table->unique()` compiles to `ADD CONSTRAINT`, which has no
 *                concurrent form. Complying means `CREATE UNIQUE INDEX
 *                CONCURRENTLY` followed by `ADD CONSTRAINT … USING INDEX`,
 *                which changes the object type and the `down()` that drops it.
 *
 * Both grounds share a premise worth stating: **on the first deploy every one of
 * these runs against an empty table**, so the lock costs nothing. They are
 * listed rather than rewritten because the rewrite would be churn with real
 * risk and no benefit. A migration written *after* launch has neither excuse.
 *
 * @return array<string, string> migration basename => reason
 */
function allowlistedNonConcurrentIndexMigrations(): array
{
    return [
        // COLUMN — indexes `name` in the same ALTER that adds it. `locations` is
        // also bounded reference data, a few hundred rows at most.
        '2026_04_04_015846_add_missing_columns_to_locations.php' => 'COLUMN',

        // COLUMN + CONSTRAINT — adds both social_provider columns, then a unique
        // constraint across the pair.
        '2026_04_04_015848_add_social_auth_columns_to_users.php' => 'COLUMN, CONSTRAINT',

        // COLUMN + CONSTRAINT — adds `uuid` to every table and makes it unique.
        // Also backfills, so it could never have been lock-free anyway.
        '2026_04_04_212511_add_uuid_to_all_tables.php' => 'COLUMN, CONSTRAINT',

        // COLUMN + CONSTRAINT — adds idempotency_key, then a unique constraint
        // over (user_id, idempotency_key) plus a status index.
        '2026_04_05_115221_add_idempotency_key_and_status_index_to_payment_transactions.php' => 'COLUMN, CONSTRAINT',

        // CONSTRAINT — index-only, but `unique()` is a constraint, not an index.
        '2026_04_05_115705_add_unique_user_id_to_profiles.php' => 'CONSTRAINT',

        // CONSTRAINT — also rewrites wallet rows, so it is a data migration that
        // happens to end in a unique constraint.
        '2026_04_27_100001_migrate_wallets_to_per_currency_unique.php' => 'CONSTRAINT',

        // COLUMN + CONSTRAINT — adds referral_code and makes it unique.
        '2026_05_16_172401_add_referral_code_to_profiles.php' => 'COLUMN, CONSTRAINT',

        // COLUMN + CONSTRAINT — adds avatar_media_id with its foreign key in the
        // same ALTER, and drops the avatar_url column it replaces (#135).
        '2026_09_19_224151_move_profile_avatar_to_media.php' => 'COLUMN, CONSTRAINT',
    ];
}

/**
 * A migration's source with comments removed.
 *
 * Stripping them is not cosmetic. Several of these migrations *discuss*
 * `CREATE INDEX` and `Schema::table()->index()` in their docblocks — explaining
 * why they no longer do it — so a plain text scan flags the files that were
 * fixed and reports nothing about the ones that were not.
 */
function migrationSourceWithoutComments(string $path): string
{
    $code = '';

    foreach (token_get_all((string) file_get_contents($path)) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $code .= is_array($token) ? $token[1] : $token;
    }

    return $code;
}

/**
 * Only `up()` is scanned. `down()` legitimately rebuilds whatever `up()` dropped
 * — the escrow migration re-creates the index it removes — and a rollback is a
 * deliberate, supervised act, not something that runs unattended on a live box.
 */
function migrationUpBody(string $code): string
{
    $start = mb_strpos($code, 'function up(): void');

    if ($start === false) {
        return '';
    }

    $end = mb_strpos($code, 'function down(): void', $start);

    return mb_substr($code, $start, $end === false ? null : $end - $start);
}

/**
 * Index-building that would take an ACCESS EXCLUSIVE lock, or an empty list.
 *
 * @return list<string>
 */
function blockingIndexBuildsIn(string $path): array
{
    $up = migrationUpBody(migrationSourceWithoutComments($path));
    $found = [];

    if (preg_match_all('/CREATE\s+(?:UNIQUE\s+)?INDEX(?!\s+CONCURRENTLY)/i', $up) > 0) {
        $found[] = 'raw CREATE INDEX without CONCURRENTLY';
    }

    /*
     * Indexes declared inside `Schema::create()` are fine: the table is being
     * created, so it is empty and the lock is instantaneous. Only `Schema::table()`
     * touches something that may already hold rows.
     */
    $segments = preg_split(
        '/(Schema::(?:create|table|dropIfExists)\()/',
        $up,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    ) ?: [];

    $inAlter = false;

    foreach ($segments as $segment) {
        if (preg_match('/Schema::(create|table|dropIfExists)\(/', $segment, $matches) === 1) {
            $inAlter = $matches[1] === 'table';

            continue;
        }

        if ($inAlter && preg_match_all('/->(index|unique|fullText|spatialIndex)\(/', $segment, $verbs) > 0) {
            $found[] = 'Schema::table()->'.implode('()/', array_unique($verbs[1])).'()';
        }

        $inAlter = false;
    }

    return $found;
}

it('builds every index on an existing table concurrently', function () {
    $violations = [];

    foreach (glob(database_path('migrations/*.php')) ?: [] as $path) {
        $name = basename($path);

        if (array_key_exists($name, allowlistedNonConcurrentIndexMigrations())) {
            continue;
        }

        $blocking = blockingIndexBuildsIn($path);

        if ($blocking !== []) {
            $violations[$name] = $blocking;
        }
    }

    expect($violations)->toBe(
        [],
        "These migrations build an index on an existing table without CONCURRENTLY, which locks it\n"
        ."against all reads and writes for the duration of the build. Use raw SQL with\n"
        ."CREATE INDEX CONCURRENTLY and \$withinTransaction = false, or add the migration to\n"
        .'allowlistedNonConcurrentIndexMigrations() with the reason.',
    );
});

it('runs the reworked index migrations outside a transaction', function () {
    // CREATE INDEX CONCURRENTLY cannot run inside one, and Laravel wraps
    // PostgreSQL migrations by default — so dropping this property silently
    // turns every one of these back into a blocking build.
    $migrations = [
        '2026_07_07_120000_add_wave1_concurrency_constraints.php',
        '2026_07_26_153457_add_search_index_to_market_activities.php',
        '2026_07_26_160632_add_participant_lookup_indexes_to_conversations.php',
    ];

    foreach ($migrations as $name) {
        $migration = require database_path("migrations/{$name}");

        expect($migration->withinTransaction)->toBeFalse("{$name} must run outside a transaction");
    }
});

it('refuses to build the Wave-1 unique indexes while duplicate rows exist', function () {
    /*
     * A concurrent unique build validates existing rows at the *end* of its
     * second pass, and this migration cannot run in a transaction — so without
     * an up-front probe a single duplicate aborts it after minutes of work,
     * leaving the indexes built before it committed and an invalid one behind.
     */
    DB::statement('DROP INDEX media_one_primary_per_parent_unique');

    // mediable_id is polymorphic and carries no foreign key, so an arbitrary id
    // is enough to make two primaries collide on one parent.
    Media::factory()->count(2)->create([
        'mediable_type' => Property::class,
        'mediable_id' => 424242,
        'is_primary' => true,
    ]);

    $migration = require database_path('migrations/2026_07_07_120000_add_wave1_concurrency_constraints.php');

    try {
        $migration->up();
        $this->fail('Expected the migration to refuse to run while duplicates exist.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())
            // Which invariant broke…
            ->toContain('media_one_primary_per_parent_unique')
            ->toContain('more than one primary image on the same parent record')
            // …and which rows broke it, so the operator can act without a query.
            ->toContain('424242')
            // And that they have lost nothing by hitting this.
            ->toContain('Nothing has been changed');
    }

    // Aborting before any build is the point: no index was created, so a retry
    // after cleanup starts from a known state rather than a partial one.
    expect(DB::select("SELECT 1 FROM pg_class WHERE relname = 'media_one_primary_per_parent_unique'"))
        ->toBe([]);
});

it('lets the Wave-1 probes pass on a clean database', function () {
    // The negative case matters as much: a probe that reported duplicates on
    // healthy data would block every deploy. `up()` itself is not called here —
    // its CREATE INDEX CONCURRENTLY cannot run inside the test transaction —
    // but every probe query is exercised exactly as the migration runs them.
    $migration = require database_path('migrations/2026_07_07_120000_add_wave1_concurrency_constraints.php');

    $probes = (fn (): array => $this->duplicateProbes)->call($migration);

    expect($probes)->toHaveCount(7);

    foreach ($probes as $name => [, $probe]) {
        expect(DB::select($probe))->toBe([], "probe for {$name} reported duplicates on a clean database");
    }
});
