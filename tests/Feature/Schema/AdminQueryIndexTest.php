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

function planFor(Builder $query): string
{
    DB::statement('SET LOCAL enable_seqscan = off');

    return collect(DB::select('EXPLAIN '.$query->toRawSql()))
        ->map(fn (object $row): string => $row->{'QUERY PLAN'})
        ->implode("\n");
}

it('serves the admin user search from the trigram index', function () {
    User::factory()->count(5)->create();

    expect(planFor(User::query()->search('jane doe')))
        ->toContain('users_search_trgm_index');
});

it('serves the dashboard new-user counts from an index on created_at', function () {
    User::factory()->count(5)->create();

    expect(planFor(User::query()->where('created_at', '>=', now()->subDays(7))))
        ->toContain('users_created_at_index');
});

it('serves the admin directory ordering from the same created_at index', function () {
    User::factory()->count(5)->create();

    expect(planFor(User::query()->latest()->limit(15)))
        ->toContain('users_created_at_index');
});

it('serves the active-subscription count from the status/ends_at composite', function () {
    $plan = Plan::factory()->forAgents(7)->create();
    $user = User::factory()->create();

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
