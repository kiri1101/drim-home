<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function queryCountFor(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $count = count(DB::getQueryLog());

    DB::disableQueryLog();

    return $count;
}

it('does not scale queries with listing count on the public browse', function () {
    config(['catalogue.cache.ttl' => 0]);

    MarketActivity::factory()->active()->count(2)->create();

    $few = queryCountFor(fn () => $this->getJson('/api/v1/listings?per_page=50')->assertSuccessful());

    MarketActivity::factory()->active()->count(6)->create();

    $many = queryCountFor(fn () => $this->getJson('/api/v1/listings?per_page=50')->assertSuccessful());

    expect($many)->toBe($few);
});

it('does not scale queries with listing count on my-listings', function () {
    $agent = User::factory()->withRole('agent')->create();

    MarketActivity::factory()->active()->withPhotos()->count(2)->create(['user_id' => $agent->id]);
    $this->actingAs($agent->fresh())->getJson('/api/v1/my-listings?per_page=50')->assertSuccessful();

    $few = queryCountFor(fn () => $this->actingAs($agent->fresh())
        ->getJson('/api/v1/my-listings?per_page=50')->assertSuccessful());

    MarketActivity::factory()->active()->withPhotos()->count(6)->create(['user_id' => $agent->id]);

    $many = queryCountFor(fn () => $this->actingAs($agent->fresh())
        ->getJson('/api/v1/my-listings?per_page=50')->assertSuccessful());

    expect($many)->toBe($few);
});

it('does not scale queries with visit count on the visits list', function () {
    $renter = User::factory()->withRole('renter')->create();

    Visit::factory()->count(2)->create(['renter_id' => $renter->id]);

    $few = queryCountFor(fn () => $this->actingAs($renter->fresh())
        ->getJson('/api/v1/visits?per_page=50')->assertSuccessful());

    Visit::factory()->count(6)->create(['renter_id' => $renter->id]);

    $many = queryCountFor(fn () => $this->actingAs($renter->fresh())
        ->getJson('/api/v1/visits?per_page=50')->assertSuccessful());

    expect($many)->toBe($few);
});

it('does not scale queries with conversation count on the inbox', function () {
    $user = User::factory()->create();

    Conversation::factory()->withListing()->withParticipants($user)->count(2)->create();

    $few = queryCountFor(fn () => $this->actingAs($user->fresh())
        ->getJson('/api/v1/conversations?per_page=50')->assertSuccessful());

    Conversation::factory()->withListing()->withParticipants($user)->count(6)->create();

    $many = queryCountFor(fn () => $this->actingAs($user->fresh())
        ->getJson('/api/v1/conversations?per_page=50')->assertSuccessful());

    expect($many)->toBe($few);
});

it('does not scale queries with saved listing count', function () {
    $user = User::factory()->create();

    $save = function (User $user, int $count): void {
        MarketActivity::factory()->active()->count($count)->create()
            ->each(fn (MarketActivity $listing) => $this->actingAs($user->fresh())
                ->postJson("/api/v1/saved-listings/{$listing->uuid}")->assertSuccessful());
    };

    $save($user, 2);

    $few = queryCountFor(fn () => $this->actingAs($user->fresh())
        ->getJson('/api/v1/saved-listings?per_page=50')->assertSuccessful());

    $save($user, 6);

    $many = queryCountFor(fn () => $this->actingAs($user->fresh())
        ->getJson('/api/v1/saved-listings?per_page=50')->assertSuccessful());

    expect($many)->toBe($few);
});

it('always exposes currency and country on a listed item', function () {
    MarketActivity::factory()->active()->create();

    $this->getJson('/api/v1/listings')
        ->assertSuccessful()
        ->assertJsonPath('data.0.currency.iso_code', 'XAF')
        ->assertJsonPath('data.0.country.iso_code', 'CM');
});

it('always exposes currency and country on a single listing', function () {
    $listing = MarketActivity::factory()->active()->create();

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertSuccessful()
        ->assertJsonPath('data.currency.iso_code', 'XAF')
        ->assertJsonPath('data.country.iso_code', 'CM');
});
