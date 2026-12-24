<?php

declare(strict_types=1);

use App\Models\Country;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\TrustScore;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([RoleSeeder::class, LocationSeeder::class]);
});

function publishedAgent(array $profile = []): User
{
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    $agent->profile->update(array_merge([
        'agency_name' => 'Agence Horizon',
        'zone_coverage' => Location::query()->whereIn('name', ['Makepe Missoke', 'Bonamoussadi'])->orderByDesc('name')->pluck('uuid')->all(),
        'years_experience' => 6,
        'bio' => 'Ten years around Douala.',
    ], $profile));

    return $agent->fresh();
}

it('shows a published agent to a guest', function () {
    $agent = publishedAgent();

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $agent->uuid)
        ->assertJsonPath('data.profile.agency_name', 'Agence Horizon')
        ->assertJsonPath('data.profile.years_experience', 6)
        ->assertJsonPath('data.profile.zone_coverage', ['Makepe Missoke', 'Bonamoussadi'])
        ->assertJsonPath('data.profile.bio', 'Ten years around Douala.');
});

it('never exposes the agent contact details', function () {
    $agent = publishedAgent();
    $agent->update(['phone' => '+237600000000']);

    $body = $this->getJson("/api/v1/agents/{$agent->uuid}")->assertOk()->getContent();

    expect($body)->not->toContain($agent->email)
        ->and($body)->not->toContain('+237600000000')
        ->and($body)->not->toContain('pending_email')
        ->and($body)->not->toContain('has_password');
});

it('carries the trust score when the agent has one', function () {
    $agent = publishedAgent();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 92, 'total_reviews' => 7]);

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.trust.total_reviews', 7);
});

it('reports no trust score rather than inventing one', function () {
    $agent = publishedAgent();

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.trust', null);

    expect(TrustScore::query()->where('user_id', $agent->id)->exists())->toBeFalse();
});

it('counts the live listings on the profile', function () {
    $agent = publishedAgent();
    MarketActivity::factory()->active()->count(2)->create(['user_id' => $agent->id]);
    MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.live_listings_count', 2);
});

it('returns 404 for someone who is not an agent', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->getJson("/api/v1/agents/{$renter->uuid}")->assertNotFound();
});

it('returns 404 for an agent still waiting on identity approval', function () {
    $agent = User::factory()->withRole('agent')->create();

    $this->getJson("/api/v1/agents/{$agent->uuid}")->assertNotFound();
});

it('returns 404 once an admin revokes the agent publishing', function () {
    $admin = User::factory()->withRole('admin')->create();
    $agent = publishedAgent();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/agents/{$agent->uuid}/publishing/revoke", ['reason' => 'Listings that do not appear to exist.'])
        ->assertOk();

    $this->getJson("/api/v1/agents/{$agent->uuid}")->assertNotFound();
});

it('lists only the agent live listings', function () {
    $agent = publishedAgent();
    $live = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);
    MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);
    MarketActivity::factory()->archived()->create(['user_id' => $agent->id]);
    MarketActivity::factory()->active()->create();

    $response = $this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk();

    expect($response->json('data.*.id'))->toBe([$live->uuid]);
});

it('404s the listings of an agent with no public profile', function () {
    $agent = User::factory()->withRole('agent')->create();
    MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertNotFound();
});

it('geo-fences the listings the same way browsing does', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $td = Country::firstWhere('iso_code', 'TD');

    $agent = publishedAgent();
    MarketActivity::factory()->active()->create(['user_id' => $agent->id, 'country_id' => $cm->id]);

    $sameCountry = User::factory()->identityVerified()->inCountry($cm)->create();
    $elsewhere = User::factory()->identityVerified()->inCountry($td)->create();

    Sanctum::actingAs($sameCountry);
    expect($this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk()->json('data'))
        ->toHaveCount(1);

    Sanctum::actingAs($elsewhere);
    expect($this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk()->json('data'))
        ->toHaveCount(0);
});
