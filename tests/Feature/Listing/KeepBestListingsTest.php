<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\MarketActivityStatus;
use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Plan;
use App\Models\PlanEnd;
use App\Models\Property;
use App\Models\SavedListing;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\Visit;
use App\Notifications\ListingsUnpublishedNotification;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function keepAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function keepListing(User $agent, array $attributes = []): MarketActivity
{
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
    ]);

    $listing->forceFill($attributes)->save();

    return $listing;
}

function savedBy(MarketActivity $listing, int $people): void
{
    SavedListing::factory()->count($people)->create(['market_activity_id' => $listing->id]);
}

function visitsAsked(MarketActivity $listing, int $people): void
{
    Visit::factory()->count($people)->create([
        'market_activity_id' => $listing->id,
        'agent_id' => $listing->user_id,
    ]);
}

function stillLive(User $agent): array
{
    return $agent->marketActivities()
        ->where('status', MarketActivityStatus::ACTIVE->value)
        ->orderBy('id')->pluck('id')->all();
}

function sweepNow(): void
{
    test()->artisan('listings:enforce-quota')->assertSuccessful();
}

function keepChoice(User $agent, array $listings)
{
    return test()->actingAs($agent)->putJson('/api/v1/my-listings/kept', [
        'listings' => array_map(fn (MarketActivity $listing): string => $listing->uuid, $listings),
    ]);
}

it('keeps the most saved listings first', function (): void {
    $agent = keepAgent();
    $two = keepListing($agent);
    $none = keepListing($agent);
    $three = keepListing($agent);
    $one = keepListing($agent);
    savedBy($two, 2);
    savedBy($three, 3);
    savedBy($one, 1);
    visitsAsked($none, 5);

    sweepNow();

    expect(stillLive($agent))->toBe([$two->id, $three->id])
        ->and($none->fresh()->status)->toBe(MarketActivityStatus::DRAFT);
});

it('separates equally saved listings by visit requests, then by the newest publication', function (): void {
    $agent = keepAgent();
    $older = keepListing($agent, ['published_at' => now()->subDays(9)]);
    $newer = keepListing($agent, ['published_at' => now()->subDay()]);
    $visited = keepListing($agent, ['published_at' => now()->subDays(30)]);
    $oldest = keepListing($agent, ['published_at' => now()->subDays(20)]);
    visitsAsked($visited, 1);

    sweepNow();

    expect(stillLive($agent))->toBe([$newer->id, $visited->id])
        ->and($older->fresh()->status)->toBe(MarketActivityStatus::DRAFT)
        ->and($oldest->fresh()->status)->toBe(MarketActivityStatus::DRAFT);
});

it('ignores the agent\'s own interest, repeated requests and removed saves', function (): void {
    $agent = keepAgent();
    $honest = keepListing($agent, ['published_at' => now()->subDays(9)]);
    $alsoHonest = keepListing($agent, ['published_at' => now()->subDays(8)]);
    $pushed = keepListing($agent, ['published_at' => now()->subDay()]);
    savedBy($honest, 1);
    savedBy($alsoHonest, 1);
    visitsAsked($honest, 2);
    visitsAsked($alsoHonest, 2);

    $fan = User::factory()->create();
    SavedListing::factory()->create(['market_activity_id' => $pushed->id, 'user_id' => $agent->id]);
    SavedListing::factory()->create(['market_activity_id' => $pushed->id, 'user_id' => $fan->id]);
    SavedListing::factory()->count(3)->create(['market_activity_id' => $pushed->id])->each->delete();
    Visit::factory()->count(5)->create([
        'market_activity_id' => $pushed->id,
        'agent_id' => $agent->id,
        'renter_id' => $fan->id,
        'status' => VisitStatus::CANCELLED,
    ]);
    Visit::factory()->create(['market_activity_id' => $pushed->id, 'agent_id' => $agent->id, 'renter_id' => $agent->id]);

    sweepNow();

    expect(stillLive($agent))->toBe([$honest->id, $alsoHonest->id]);
});

it('keeps what the agent chose, and completes a shorter choice with the most popular', function (): void {
    $agent = keepAgent();
    $popular = keepListing($agent);
    $lessPopular = keepListing($agent);
    $chosen = keepListing($agent);
    savedBy($popular, 5);
    savedBy($lessPopular, 4);

    keepChoice($agent, [$chosen])->assertOk()->assertJsonPath('data.kept', [$chosen->uuid]);
    sweepNow();

    expect(stillLive($agent))->toBe([$popular->id, $chosen->id]);
});

it('keeps the photos of the kept listings public and hides the others', function (): void {
    $agent = keepAgent();
    $kept = keepListing($agent);
    $alsoKept = keepListing($agent);
    $gone = keepListing($agent);
    savedBy($kept, 2);
    savedBy($alsoKept, 1);
    $keptPhoto = Media::factory()->processed()->forProperty($kept->property)->create();
    $gonePhoto = Media::factory()->processed()->forProperty($gone->property)->create();

    sweepNow();

    expect($keptPhoto->fresh()->concealed_at)->toBeNull()
        ->and($gonePhoto->fresh()->concealed_at)->not->toBeNull();
});

it('replaces the earlier choice, and an empty choice clears it', function (): void {
    $agent = keepAgent();
    $first = keepListing($agent);
    $second = keepListing($agent);
    keepListing($agent);

    keepChoice($agent, [$first])->assertOk();
    keepChoice($agent, [$second])->assertOk();
    expect($agent->marketActivities()->whereNotNull('kept_at')->pluck('id')->all())->toBe([$second->id]);

    keepChoice($agent, [])->assertOk()->assertJsonPath('data.kept', []);
    expect($agent->marketActivities()->whereNotNull('kept_at')->count())->toBe(0);
});

it('refuses more listings than the free plan allows and changes nothing', function (): void {
    $agent = keepAgent();
    $listings = [keepListing($agent), keepListing($agent), keepListing($agent)];
    keepChoice($agent, [$listings[0]])->assertOk();

    keepChoice($agent, $listings)->assertUnprocessable()
        ->assertJsonPath('code', 'KEEP_LIMIT_REACHED')
        ->assertJsonPath('meta.limit', 2);

    expect($agent->marketActivities()->whereNotNull('kept_at')->pluck('id')->all())->toBe([$listings[0]->id]);
});

it('refuses a listing that belongs to someone else or is not online', function (): void {
    $agent = keepAgent();
    $own = keepListing($agent);
    $draft = keepListing($agent, ['status' => MarketActivityStatus::DRAFT->value]);
    $foreign = keepListing(keepAgent());

    keepChoice($agent, [$own, $foreign])->assertUnprocessable()->assertJsonPath('code', 'LISTING_NOT_LIVE');
    keepChoice($agent, [$own, $draft])->assertUnprocessable()->assertJsonPath('code', 'LISTING_NOT_LIVE');

    expect(MarketActivity::query()->whereNotNull('kept_at')->count())->toBe(0);
});

it('refuses the choice to anyone who is not an agent', function (): void {
    $renter = User::factory()->withRole('renter')->create();

    keepChoice($renter, [])->assertForbidden();
});

it('forgets an old choice and records the date when a listing is published again', function (): void {
    config(['media.min_photos_to_publish' => 0]);
    $agent = keepAgent();
    $listing = keepListing($agent, [
        'status' => MarketActivityStatus::DRAFT->value,
        'kept_at' => now()->subMonth(),
        'published_at' => now()->subMonth(),
    ]);

    $this->freezeSecond();
    $this->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/publish")->assertOk();

    expect($listing->fresh()->kept_at)->toBeNull()
        ->and($listing->fresh()->published_at->equalTo(now()))->toBeTrue();
});

it('shows the agent what ends, when, and what each listing counts for', function (): void {
    $this->travelTo('2027-06-20 10:00:00');
    $agent = keepAgent();
    $listing = keepListing($agent);
    savedBy($listing, 2);
    visitsAsked($listing, 1);
    UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->value('id'),
        'source' => GrantSource::SIGNUP,
        'expires_at' => '2027-06-30 23:00:00',
    ]);
    keepChoice($agent, [$listing])->assertOk();

    $this->actingAs($agent)->getJson('/api/v1/my-listings')->assertOk()
        ->assertJsonPath('data.0.is_kept', true)
        ->assertJsonPath('data.0.saves_count', 2)
        ->assertJsonPath('data.0.visit_requests_count', 1)
        ->assertJsonPath('meta.plan_end', [
            'kind' => 'offer',
            'name' => 'Agent Pro',
            'last_day' => '2027-06-30',
            'online_until' => '2027-07-07',
            'comes_down_on' => '2027-07-08',
            'has_ended' => false,
            'is_near' => false,
            'keep_limit' => 2,
            'kept_count' => 1,
        ])
        ->assertJsonPath('meta.last_plan_end', null);
});

it('tells the agent afterwards how many stayed online, in the page and by email', function (): void {
    $this->travelTo('2027-06-24 09:00:00');
    $agent = keepAgent();
    collect(range(1, 5))->each(fn () => keepListing($agent));
    UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->value('id'),
        'source' => GrantSource::SIGNUP,
        'expires_at' => '2027-06-30 23:00:00',
    ]);
    $this->artisan('plans:remind-ending')->assertSuccessful();

    $this->travelTo('2027-07-07 04:00:00');
    app(FeatureGateService::class)->flush();
    sweepNow();
    expect(stillLive($agent))->toHaveCount(5);

    $this->travelTo('2027-07-08 04:00:00');
    app(FeatureGateService::class)->flush();
    sweepNow();
    expect(stillLive($agent))->toHaveCount(2);

    Notification::assertSentTo($agent, ListingsUnpublishedNotification::class,
        fn (ListingsUnpublishedNotification $mail): bool => $mail->unpublishedCount() === 3
            && str_contains(implode(' ', $mail->toMail($agent)->introLines), 'Votre offre Agent Pro est terminée'));
    expect(PlanEnd::query()->where('user_id', $agent->id)->whereNull('closed_at')->count())->toBe(0);

    $this->actingAs($agent)->getJson('/api/v1/my-listings')->assertOk()
        ->assertJsonPath('meta.plan_end', null)
        ->assertJsonPath('meta.last_plan_end', [
            'kind' => 'offer',
            'name' => 'Agent Pro',
            'came_down_on' => '2027-07-08',
            'kept_count' => 2,
            'drafted_count' => 3,
        ]);
});

it('does not reveal the choice or the counts to the public', function (): void {
    $agent = keepAgent();
    $listing = keepListing($agent);
    keepChoice($agent, [$listing])->assertOk();

    $this->actingAs(User::factory()->withRole('renter')->create())
        ->getJson("/api/v1/listings/{$listing->uuid}")->assertOk()
        ->assertJsonMissingPath('data.is_kept')
        ->assertJsonMissingPath('data.saves_count');
});
