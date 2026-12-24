<?php

declare(strict_types=1);

use App\Enums\ProfileStatus;
use App\Models\IdentityVerification;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Report;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Models\Visit;
use App\Services\Admin\AdminMetricsService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('rejects unauthenticated callers', function () {
    $this->getJson('/api/v1/admin/metrics/overview')->assertUnauthorized();
});

it('forbids non-admin callers', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/metrics/overview')
        ->assertForbidden();
});

it('returns the overview structure', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'users' => ['total', 'by_role', 'suspended', 'new_last_7_days', 'new_last_30_days'],
                'queues' => ['pending_verifications', 'pending_reports', 'disputed_visits'],
                'subscriptions' => ['active', 'by_audience', 'expiring_within_7_days'],
                'grants' => ['active'],
                'revenue',
                'generated_at',
            ],
        ]);
});

it('aggregates the dashboard metrics accurately', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->withRole('agent')->count(2)->create();
    User::factory()->withRole('renter')->create();

    $suspended = User::factory()->create();
    $suspended->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    IdentityVerification::factory()->pending()->create();
    Report::factory()->create();
    Visit::factory()->disputed()->create();

    $agentPlan = Plan::factory()->forAgents(5)->create();
    UserSubscription::factory()->create(['plan_id' => $agentPlan->id, 'ends_at' => now()->addDays(30)]);
    UserSubscription::factory()->create(['plan_id' => $agentPlan->id, 'ends_at' => now()->addDays(5)]);

    UserGrant::factory()->create(['plan_id' => $agentPlan->id]);

    PaymentTransaction::factory()->completed()->create(['plan_id' => $agentPlan->id, 'amount' => '5000.00']);
    PaymentTransaction::factory()->create(['plan_id' => $agentPlan->id]);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->assertOk()
        ->assertJsonPath('data.users.by_role.admin', 1)
        ->assertJsonPath('data.users.by_role.agent', 2)
        ->assertJsonPath('data.users.by_role.renter', 1)
        ->assertJsonPath('data.users.suspended', 1)
        ->assertJsonPath('data.queues.pending_verifications', 1)
        ->assertJsonPath('data.queues.pending_reports', 1)
        ->assertJsonPath('data.queues.disputed_visits', 1)
        ->assertJsonPath('data.subscriptions.active', 2)
        ->assertJsonPath('data.subscriptions.by_audience.agent', 2)
        ->assertJsonPath('data.subscriptions.expiring_within_7_days', 1)
        ->assertJsonPath('data.grants.active', 1)
        ->assertJsonPath('data.revenue.0.currency', 'XAF')
        ->assertJsonPath('data.revenue.0.all_time', 5000);
});

it('serves a repeated dashboard load from the cached snapshot', function () {
    $admin = User::factory()->withRole('admin')->create();

    $first = $this->actingAs($admin)->getJson('/api/v1/admin/metrics/overview')->assertOk();

    User::factory()->count(3)->create();

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $second = $this->actingAs($admin)->getJson('/api/v1/admin/metrics/overview')->assertOk();

    expect($second->json('data.users.total'))->toBe($first->json('data.users.total'))
        ->and($second->json('data.generated_at'))->toBe($first->json('data.generated_at'))
        ->and(implode(' ', $queries))->not->toContain('payment_transactions');
});

it('recomputes the snapshot once it is flushed', function () {
    $admin = User::factory()->withRole('admin')->create();

    $before = $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->json('data.users.total');

    User::factory()->count(3)->create();
    app(AdminMetricsService::class)->flush();

    $after = $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->json('data.users.total');

    expect($after)->toBe($before + 3);
});

it('caches a snapshot that survives the cache store production actually uses', function () {
    config(['cache.default' => 'database']);

    $metrics = app(AdminMetricsService::class);
    $metrics->flush();

    $computed = $metrics->overview();
    $cached = $metrics->overview();

    expect($cached)->toEqual($computed)
        ->and(json_encode($cached))->not->toContain('__PHP_Incomplete_Class');
});

it('reports every plan audience even when nobody is subscribed', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->assertOk()
        ->assertJsonPath('data.subscriptions.by_audience', ['agent' => 0, 'renter' => 0]);
});
