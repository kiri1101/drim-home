<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Feature;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function agentFreePlan(): Plan
{
    return Plan::query()->where('slug', 'agent-free')->firstOrFail();
}

function featureValueOf(string $planSlug, string $featureSlug): mixed
{
    $value = Plan::query()->where('slug', $planSlug)->firstOrFail()
        ->features()->where('slug', $featureSlug)->first()?->pivot?->value;

    return $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
}

// ---- The new default --------------------------------------------------------

it('seeds the free agent allowance at two active listings', function () {
    expect(featureValueOf('agent-free', 'max_active_listings'))->toBe(2);
});

// ---- The registry: read + authorization -------------------------------------

it('lists every plan with its feature values for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/plans')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonStructure([
            'data' => [['id', 'slug', 'name', 'audience', 'tier_rank', 'price', 'features']],
        ]);
});

it('forbids non-admin callers on read and write', function () {
    $renter = User::factory()->withRole('renter')->create();
    $plan = agentFreePlan();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/plans')
        ->assertForbidden();

    $this->actingAs($renter)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 9])
        ->assertForbidden();
});

// ---- The write --------------------------------------------------------------

it('updates a feature value and returns the plan carrying it', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 4])
        ->assertOk()
        ->assertJsonPath('data.features.max_active_listings', 4);

    expect(featureValueOf('agent-free', 'max_active_listings'))->toBe(4);
});

it('creates the pivot row when the plan does not yet carry the feature', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    // agent-free is seeded with no listing_analytics pivot at all.
    expect(featureValueOf('agent-free', 'listing_analytics'))->toBeNull();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/listing_analytics", ['value' => true])
        ->assertOk()
        ->assertJsonPath('data.features.listing_analytics', true);

    expect(featureValueOf('agent-free', 'listing_analytics'))->toBeTrue();
});

it('keeps -1 valid as the unlimited sentinel', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => -1])
        ->assertOk()
        ->assertJsonPath('data.features.max_active_listings', -1);
});

it('rejects a value that violates the feature value_type', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 'lots'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('value');

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/listing_analytics", ['value' => 'yes-please'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('value');
});

it('rejects an integer below the unlimited sentinel', function () {
    // -1 means unlimited; nothing below it has a meaning. Left unguarded, -5
    // makes ListingQuotaService compare `0 >= -5` and block the agent from
    // publishing anything, with no error anywhere to explain why.
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => -5])
        ->assertStatus(422)
        ->assertJsonValidationErrors('value');
});

it('404s on a feature slug that does not exist', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/no_such_feature", ['value' => 1])
        ->assertNotFound();
});

it('audits a feature change with the before and after', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 3])
        ->assertOk();

    $log = AuditLog::query()->where('action', 'plan_feature.updated')->sole();

    expect($log->actor_id)->toBe($admin->id)
        ->and($log->metadata['plan'])->toBe('agent-free')
        ->and($log->metadata['feature'])->toBe('max_active_listings')
        ->and($log->metadata['from'])->toBe(2)
        ->and($log->metadata['to'])->toBe(3);
});

// ---- Real enforcement: the edit changes behavior at the call site ------------

it('enforces an admin-raised allowance at the publish endpoint', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->active()->count(2)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
    $draft = MarketActivity::factory()->draft()->withPhotos()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    // At the seeded allowance of 2, a third listing is refused.
    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$draft->uuid}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED');

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 3])
        ->assertOk();

    $this->actingAs($agent)
        ->postJson("/api/v1/listings/{$draft->uuid}/publish")
        ->assertOk();
});

// ---- The seeder must not clobber what an admin configured -------------------

it('does not clobber an admin-configured feature value when the seeder re-runs', function () {
    $admin = User::factory()->withRole('admin')->create();
    $plan = agentFreePlan();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 7])
        ->assertOk();

    $this->seed(PlanSeeder::class);

    expect(featureValueOf('agent-free', 'max_active_listings'))->toBe(7);
});

it('still applies a seeded default to a plan that does not yet carry the feature', function () {
    // The create path has to keep working, or a feature value added to the seeder
    // could never reach a deployment that already has the plan row.
    $plan = agentFreePlan();
    $plan->features()->detach(
        Feature::query()->where('slug', 'max_active_listings')->firstOrFail()->id,
    );
    expect(featureValueOf('agent-free', 'max_active_listings'))->toBeNull();

    $this->seed(PlanSeeder::class);

    expect(featureValueOf('agent-free', 'max_active_listings'))->toBe(2);
});
