<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// ── Audit finding HIGH-2 (#30) — missing composite search index ───
//
// The geo-fenced browse always runs
//   WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC, id DESC
// and on PostgreSQL `foreignId()->constrained()` creates the FK but NOT an
// index, unlike MySQL/InnoDB. So country_id was unindexed and no composite
// matched the access path, leaving a seq scan plus a sort on every browse.
//
// Column *order* is the thing worth pinning — a composite only serves this
// query while country_id leads and created_at trails.

// indexDefinitionsFor() lives in tests/Pest.php — shared with the other Wave 3
// index findings.

/**
 * Enough listings, spread across countries and statuses, for the planner to
 * have a real opinion — then ANALYZE so it actually holds one.
 *
 * ⚠️ This is not decoration. The plan assertion below used to run against an
 * empty table, where every candidate index costs within ~0.04 of every other and
 * the winner is decided by cost-model noise rather than by which index is
 * better. That is a coin flip, and it landed differently on CI (PostgreSQL 16)
 * than locally (15.17) the moment an unrelated change perturbed the estimates —
 * a red build caused by nothing that mattered.
 *
 * Rows are bulk-inserted against one user and one property because the assertion
 * is about the *shape* of the data the planner sees, not about relationships.
 */
function seedListingsForPlanner(): void
{
    $user = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $user->id]);
    $currencyId = Currency::query()->firstWhere('iso_code', 'XAF')?->id;

    /** @var list<int> $countryIds */
    $countryIds = Country::query()->orderBy('id')->limit(4)->pluck('id')->all();
    $statuses = [
        MarketActivityStatus::ACTIVE->value,
        MarketActivityStatus::DRAFT->value,
        MarketActivityStatus::ARCHIVED->value,
    ];

    $rows = [];

    for ($i = 0; $i < 600; $i++) {
        $rows[] = [
            'uuid' => (string) Str::uuid(),
            'property_id' => $property->id,
            'user_id' => $user->id,
            'type' => MarketActivityType::RENT->value,
            'price' => 100000,
            'visit_fee' => 3000,
            'currency_id' => $currencyId,
            'country_id' => $countryIds[$i % count($countryIds)],
            'status' => $statuses[$i % count($statuses)],
            'created_at' => now()->subMinutes($i),
            'updated_at' => now(),
        ];
    }

    DB::table('market_activities')->insert($rows);
    DB::statement('ANALYZE market_activities');
}

it('indexes market_activities on country_id, status and created_at in that order', function () {
    $matching = array_filter(
        indexDefinitionsFor('market_activities'),
        fn (string $definition): bool => str_contains($definition, '(country_id, status, created_at)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('serves the geo-fenced browse from the composite index with at most an incremental sort', function () {
    seedListingsForPlanner();

    // enable_seqscan=off removes the small-table shortcut, so the plan shows
    // whether an index *can* serve this predicate and ordering at all — which
    // is the question the finding actually asks. Scoped to the transaction the
    // test already runs in, so it cannot leak into another test.
    DB::statement('SET LOCAL enable_seqscan = off');
    DB::statement('SET LOCAL enable_sort = off');

    $countryId = Country::query()->orderBy('id')->value('id');

    /*
     * The SQL is captured from ListingService::search() itself rather than
     * written out here. A hand-written copy is what went stale once already:
     * the id tiebreaker was added to the app and this test kept explaining a
     * query the application no longer ran. LIMIT is part of that query — the
     * browse is paginated, and pagination is what makes the ordering worth
     * indexing.
     */
    DB::enableQueryLog();
    app(ListingService::class)->search([], $countryId);
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    $page = collect($log)->first(
        fn (array $entry): bool => str_starts_with($entry['query'], 'select * from "market_activities"')
            && str_contains($entry['query'], 'limit 15'),
    );

    expect($page)->not->toBeNull();

    $sql = DB::connection()->getQueryGrammar()->substituteBindingsIntoRawSql($page['query'], $page['bindings']);

    // Pin the capture to the query this test claims to be about, so a change to
    // the app's ordering cannot silently turn this into a different assertion.
    expect($sql)->toContain('order by "created_at" desc, "id" desc');

    $plan = collect(DB::select("EXPLAIN {$sql}"))->pluck('QUERY PLAN')->implode("\n");

    /*
     * The deployed composite is (country_id, status, created_at) and carries no
     * id, so PostgreSQL adds an Incremental Sort that orders only within runs of
     * equal created_at — usually one row, measured at ~0.08 ms. That is
     * acceptable; a *full* sort of the match set is not. "Presorted Key" is what
     * distinguishes the two: it appears only when the index already delivers
     * created_at order. Extending the index to (…, created_at, id) belongs with
     * the keyset-pagination work.
     */
    expect($plan)->toContain('market_activities_country_id_status_created_at_index')
        ->and($plan)->not->toContain('Seq Scan');

    if (str_contains($plan, 'Sort Key')) {
        expect($plan)->toContain('Presorted Key: created_at');
    }
});
