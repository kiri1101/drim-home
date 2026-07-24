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
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

    // One suspended account.
    $suspended = User::factory()->create();
    $suspended->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    // Moderation queues.
    IdentityVerification::factory()->pending()->create();
    Report::factory()->create(); // default PENDING
    Visit::factory()->disputed()->create();

    // Subscriptions (pinned agent plan; tier_rank 5 avoids the seeded 0–2).
    $agentPlan = Plan::factory()->forAgents(5)->create();
    UserSubscription::factory()->create(['plan_id' => $agentPlan->id, 'ends_at' => now()->addDays(30)]);
    UserSubscription::factory()->create(['plan_id' => $agentPlan->id, 'ends_at' => now()->addDays(5)]);

    // One active grant.
    UserGrant::factory()->create(['plan_id' => $agentPlan->id]);

    // Revenue: one completed (counted) + one pending (ignored). plan_id is
    // pinned to the existing plan — PaymentTransactionFactory would otherwise
    // roll a random Plan and risk the (audience, tier_rank) unique collision.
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
