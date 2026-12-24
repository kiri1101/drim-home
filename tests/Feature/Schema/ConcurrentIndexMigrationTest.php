<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function allowlistedNonConcurrentIndexMigrations(): array
{
    return [
        '2026_04_04_015846_add_missing_columns_to_locations.php' => 'COLUMN',

        '2026_04_04_015848_add_social_auth_columns_to_users.php' => 'COLUMN, CONSTRAINT',

        '2026_04_04_212511_add_uuid_to_all_tables.php' => 'COLUMN, CONSTRAINT',

        '2026_04_05_115221_add_idempotency_key_and_status_index_to_payment_transactions.php' => 'COLUMN, CONSTRAINT',

        '2026_04_05_115705_add_unique_user_id_to_profiles.php' => 'CONSTRAINT',

        '2026_04_27_100001_migrate_wallets_to_per_currency_unique.php' => 'CONSTRAINT',

        '2026_05_16_172401_add_referral_code_to_profiles.php' => 'COLUMN, CONSTRAINT',

        '2026_09_19_224151_move_profile_avatar_to_media.php' => 'COLUMN, CONSTRAINT',
    ];
}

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

function migrationUpBody(string $code): string
{
    $start = mb_strpos($code, 'function up(): void');

    if ($start === false) {
        return '';
    }

    $end = mb_strpos($code, 'function down(): void', $start);

    return mb_substr($code, $start, $end === false ? null : $end - $start);
}

function blockingIndexBuildsIn(string $path): array
{
    $up = migrationUpBody(migrationSourceWithoutComments($path));
    $found = [];

    if (preg_match_all('/CREATE\s+(?:UNIQUE\s+)?INDEX(?!\s+CONCURRENTLY)/i', $up) > 0) {
        $found[] = 'raw CREATE INDEX without CONCURRENTLY';
    }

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
    DB::statement('DROP INDEX media_one_primary_per_parent_unique');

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
            ->toContain('media_one_primary_per_parent_unique')
            ->toContain('more than one primary image on the same parent record')
            ->toContain('424242')
            ->toContain('Nothing has been changed');
    }

    expect(DB::select("SELECT 1 FROM pg_class WHERE relname = 'media_one_primary_per_parent_unique'"))
        ->toBe([]);
});

it('lets the Wave-1 probes pass on a clean database', function () {
    $migration = require database_path('migrations/2026_07_07_120000_add_wave1_concurrency_constraints.php');

    $probes = (fn (): array => $this->duplicateProbes)->call($migration);

    expect($probes)->toHaveCount(7);

    foreach ($probes as $name => [, $probe]) {
        expect(DB::select($probe))->toBe([], "probe for {$name} reported duplicates on a clean database");
    }
});
