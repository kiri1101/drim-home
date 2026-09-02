<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/*
 * Issues #33 and #34. Three admin queries had no usable index: the two
 * new-user counts on the dashboard, the active-subscription count, and the user
 * search — which used four leading-wildcard ILIKEs and so could not use any
 * btree at all.
 *
 * The search index is the one that can break silently. It is built on a SQL
 * *expression*, and PostgreSQL only consults an expression index when the query
 * is written against that same expression. Edit User::SEARCH_EXPRESSION without
 * shipping a matching migration and the search keeps returning correct rows
 * while quietly reverting to a sequential scan of the largest table. Nothing but
 * a plan assertion catches that.
 */

/**
 * The query plan PostgreSQL would use, with sequential scans penalised.
 *
 * Test tables hold a handful of rows, where a seq scan is genuinely the cheapest
 * plan no matter what indexes exist — so an unpenalised EXPLAIN here proves
 * nothing. Penalising it asks the question we actually care about: *can* this
 * query reach the index at all? `SET LOCAL` keeps the setting inside the
 * RefreshDatabase transaction so it cannot leak into another test.
 */
function planFor(Builder $query): string
{
    DB::statement('SET LOCAL enable_seqscan = off');

    return collect(DB::select('EXPLAIN '.$query->toRawSql()))
        ->map(fn (object $row): string => $row->{'QUERY PLAN'})
        ->implode("\n");
}

it('serves the admin user search from the trigram index', function () {
    User::factory()->count(5)->create();

    // If this fails, User::SEARCH_EXPRESSION and the expression the index was
    // built on have drifted apart — see 2026_09_02_135840_add_trigram_search_index_to_users.
    expect(planFor(User::query()->search('jane doe')))
        ->toContain('users_search_trgm_index');
});

it('serves the dashboard new-user counts from an index on created_at', function () {
    User::factory()->count(5)->create();

    expect(planFor(User::query()->where('created_at', '>=', now()->subDays(7))))
        ->toContain('users_created_at_index');
});

it('serves the admin directory ordering from the same created_at index', function () {
    // `latest()` was an unindexed sort on every page of the user directory. The
    // index added for the dashboard counts serves it backwards, for free.
    User::factory()->count(5)->create();

    expect(planFor(User::query()->latest()->limit(15)))
        ->toContain('users_created_at_index');
});

it('serves the active-subscription count from the status/ends_at composite', function () {
    /*
     * `user_subscriptions` already had `(user_id, status)` and `(ends_at)`, and
     * neither works here: a btree is only searchable from its leading column, so
     * the first cannot start at `status` and the second cannot narrow on it. The
     * composite leads with the equality predicate and closes with the range one.
     */
    $plan = Plan::factory()->forAgents(7)->create();
    $user = User::factory()->create();

    /*
     * Seeded and ANALYZEd rather than asserted on three rows, because unlike the
     * `users` cases above this one has a genuine competitor: the pre-existing
     * `(ends_at)` index *can* answer the range predicate on its own. On an empty
     * table the two cost within a rounding error of each other and the winner is
     * decided by cost-model noise — which is exactly how the sibling
     * `SearchIndexTest` assertion passed locally on PostgreSQL 15 and failed on
     * CI's 16. With real statistics the composite wins because it is better.
     */
    $rows = [];

    for ($i = 0; $i < 300; $i++) {
        $rows[] = [
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => $i % 3 === 0 ? 'active' : 'expired',
            'started_at' => now()->subDays(60),
            'ends_at' => now()->addDays($i - 150),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    DB::table('user_subscriptions')->insert($rows);
    DB::statement('ANALYZE user_subscriptions');

    $query = UserSubscription::query()
        ->where('status', 'active')
        ->where('ends_at', '>', now());

    expect(planFor($query))->toContain('user_subscriptions_status_ends_at_index');
});
