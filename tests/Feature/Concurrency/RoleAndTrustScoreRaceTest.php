<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\TrustScore;
use App\Models\User;
use App\Services\Admin\UserModerationService;
use App\Services\Review\TrustScoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('treats a role assigned by a concurrent click as assigned, not as an error', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $role = Role::query()->where('name', 'agent')->firstOrFail();

    $otherClick = fn () => $target->roles()->syncWithoutDetaching([$role->id]);
    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced, $otherClick): void {
        if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from "role_user"')) {
            $raced = true;
            $otherClick();
        }
    });

    $assigned = app(UserModerationService::class)->assignRole($target, $role, $admin);

    if (! $raced) {
        $raced = true;
        $otherClick();
    }

    expect($assigned->roles->pluck('name')->all())->toContain('agent')
        ->and(DB::table('role_user')->where('user_id', $target->id)->where('role_id', $role->id)->count())->toBe(1);
});

it('reads the counters after taking the lock, so a no-show landing mid-recompute is in the score', function () {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 50, 'no_show_count' => 0]);

    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced, $agent): void {
        if (! $raced && str_contains($query->sql, 'from "trust_scores"')) {
            $raced = true;
            TrustScore::query()->where('user_id', $agent->id)->increment('no_show_count');
        }
    });

    app(TrustScoreService::class)->recompute($agent->id);

    $expected = (float) config('trust.base_score') + config('trust.weights.no_show');

    expect($raced)->toBeTrue()
        ->and((float) TrustScore::query()->where('user_id', $agent->id)->value('score'))->toBe($expected);
});

it('locks the trust score row before writing the score, so two recomputes take turns', function () {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(TrustScoreService::class)->recompute($agent->id);
    $statements = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $lock = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "trust_scores"') && str_ends_with($sql, 'for update'));
    $write = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'update "trust_scores" set'));

    expect($lock)->not->toBeNull()
        ->and($write)->not->toBeNull()
        ->and($lock)->toBeLessThan($write);
});
