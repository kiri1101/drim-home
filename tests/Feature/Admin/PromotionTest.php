<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\MarketActivityStatus;
use App\Enums\ProfileStatus;
use App\Enums\SubscriptionStatus;
use App\Jobs\WarnOfStoppedPromotion;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\Property;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Notifications\PlanEndingNotification;
use App\Notifications\PromotionStartedNotification;
use App\Services\Subscription\FeatureGateService;
use App\Services\Subscription\PromotionDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    $this->travelTo('2027-01-10 08:00:00');
    $this->admin = User::factory()->withRole('admin')->create(['first_name' => 'Clarisse']);
});

function promoPlan(string $slug = 'agent-pro'): Plan
{
    return Plan::query()->where('slug', $slug)->sole();
}

function promoAgent(int $listings = 0, array $attributes = [], ?Location $location = null): User
{
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create($attributes);

    if ($listings > 0 || $location !== null) {
        $property = Property::factory()->create(['owner_id' => $agent->id, ...($location === null ? [] : ['location_id' => $location->id])]);
        MarketActivity::factory()->active()->count($listings)->create(['user_id' => $agent->id, 'property_id' => $property->id]);
    }

    return $agent;
}

function promoFields(array $with = []): array
{
    return [
        'name' => 'Offre de lancement',
        'plan' => promoPlan()->uuid,
        'first_day' => '2027-01-15',
        'last_day' => '2027-06-30',
        ...$with,
    ];
}

function promoCall(string $method, string $path = '', array $data = []): TestResponse
{
    return test()->actingAs(test()->admin)->json($method, "/api/v1/admin/promotions{$path}", $data);
}

function createPromo(array $with = []): PromotionalCampaign
{
    $id = promoCall('POST', '', promoFields($with))->assertCreated()->json('data.id');

    return PromotionalCampaign::query()->where('uuid', $id)->sole();
}

function hourlyCheck(string $moment): void
{
    test()->travelTo($moment);
    app(FeatureGateService::class)->flush();
    test()->artisan('promotions:give')->assertSuccessful();
}

function promoGrants(PromotionalCampaign $promotion): array
{
    return UserGrant::query()->where('campaign_id', $promotion->id)->orderBy('user_id')->pluck('user_id')->all();
}

it('is reserved to admins', function (): void {
    $promotion = createPromo();
    $path = "/api/v1/admin/promotions/{$promotion->uuid}";
    $calls = [
        ['GET', '/api/v1/admin/promotions'], ['POST', '/api/v1/admin/promotions'], ['POST', '/api/v1/admin/promotions/preview'],
        ['GET', $path], ['PUT', $path], ['PUT', "{$path}/last-day"], ['POST', "{$path}/stop"], ['DELETE', $path],
    ];

    foreach ($calls as [$method, $url]) {
        $this->actingAs(promoAgent())->json($method, $url)->assertForbidden();
    }

    expect($promotion->fresh()->trashed())->toBeFalse();
});

it('gives the plan from midnight on the first day to the end of the last day, in Cameroon time', function (): void {
    $agent = promoAgent();
    promoAgent(attributes: [])->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();
    User::factory()->withRole('renter')->create();
    $promotion = createPromo();

    hourlyCheck('2027-01-14 22:59:59');
    expect(promoGrants($promotion))->toBe([]);

    hourlyCheck('2027-01-14 23:00:00');

    $grant = UserGrant::query()->where('campaign_id', $promotion->id)->sole();
    expect($grant->user_id)->toBe($agent->id)
        ->and($grant->plan_id)->toBe(promoPlan()->id)
        ->and($grant->source)->toBe(GrantSource::PROMOTION)
        ->and($grant->uuid)->not->toBeEmpty()
        ->and($grant->expires_at->toIso8601String())->toBe('2027-06-30T23:00:00+00:00');
});

it('starts at once when the first day is today', function (): void {
    $agent = promoAgent();

    expect(promoGrants(createPromo(['first_day' => '2027-01-10'])))->toBe([$agent->id]);
});

it('gives the plan once each, also to agents who join or come back later', function (): void {
    $first = promoAgent();
    $suspended = promoAgent();
    $suspended->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();
    $promotion = createPromo(['first_day' => '2027-01-10']);
    $late = promoAgent();
    $suspended->profile->forceFill(['status' => ProfileStatus::ACTIVE])->save();

    hourlyCheck('2027-02-01 10:00:00');
    hourlyCheck('2027-02-01 11:00:00');

    expect(promoGrants($promotion))->toBe([$first->id, $suspended->id, $late->id]);
    Notification::assertSentToTimes($first, PromotionStartedNotification::class, 1);
    Notification::assertSentToTimes($late, PromotionStartedNotification::class, 1);

    UserGrant::query()->where('user_id', $late->id)->delete();
    $tooLate = promoAgent();
    hourlyCheck('2027-02-01 12:00:00');
    expect(promoGrants($promotion))->toBe([$first->id, $suspended->id, $tooLate->id]);

    promoAgent();
    hourlyCheck('2027-06-30 23:00:00');
    expect(promoGrants($promotion))->toHaveCount(3);
});

it('gives the plan to a group larger than one batch, and warns them all when it stops', function (): void {
    config(['subscription.promotion_batch' => 2]);
    collect(range(1, 5))->each(fn () => promoAgent());

    $promotion = createPromo(['first_day' => '2027-01-10']);
    expect(promoGrants($promotion))->toHaveCount(5);

    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk();
    Notification::assertSentTimes(PlanEndingNotification::class, 5);
});

it('limits the group to the neighbourhoods and sign-up days chosen', function (): void {
    [$makepe, $akwa, $elsewhere] = Location::factory()->count(3)->create()->all();
    $first = promoAgent(1, ['created_at' => '2026-10-31 23:00:00'], $makepe);
    $last = promoAgent(1, ['created_at' => '2026-12-01 22:59:59'], $akwa);
    promoAgent(1, ['created_at' => '2026-10-31 22:59:59'], $makepe);
    promoAgent(1, ['created_at' => '2026-12-01 23:00:00'], $akwa);
    promoAgent(1, ['created_at' => '2026-11-15 12:00:00'], $elsewhere);
    promoAgent(0, ['created_at' => '2026-11-15 12:00:00']);
    $removed = promoAgent(1, ['created_at' => '2026-11-15 12:00:00'], $makepe);
    $removed->properties()->delete();
    $group = ['neighbourhoods' => [$makepe->uuid, $akwa->uuid], 'registered_from' => '2026-11-01', 'registered_until' => '2026-12-01'];

    promoCall('POST', '/preview', $group)->assertOk()
        ->assertJsonPath('data.agents', 2)
        ->assertJsonPath('data.all_agents', 7);
    promoCall('POST', '/preview', ['neighbourhoods' => [$makepe->uuid, $akwa->uuid]])->assertJsonPath('data.agents', 4);
    promoCall('POST', '/preview', ['registered_until' => '2026-10-31'])->assertJsonPath('data.agents', 1);

    $promotion = createPromo(['first_day' => '2027-01-10', ...$group]);
    expect(promoGrants($promotion))->toBe([$first->id, $last->id]);
    promoCall('GET', "/{$promotion->uuid}")->assertOk()
        ->assertJsonPath('data.group.neighbourhoods', collect([$akwa, $makepe])->sortBy('name')->map(fn (Location $l): array => ['id' => $l->uuid, 'name' => $l->name])->values()->all())
        ->assertJsonPath('data.group.registered_from', '2026-11-01')
        ->assertJsonPath('data.group.registered_until', '2026-12-01');
});

it('announces every date before the promotion is created', function (): void {
    promoCall('POST', '/preview', ['first_day' => '2027-01-15', 'last_day' => '2027-06-30'])->assertOk()
        ->assertJsonPath('data.schedule', [
            'last_day' => '2027-06-30',
            'reminders' => ['2027-06-24', '2027-07-01', '2027-07-05', '2027-07-07'],
            'online_until' => '2027-07-07',
            'comes_down_on' => '2027-07-08',
        ])
        ->assertJsonPath('data.free_listings', 2);
    promoCall('POST', '/preview', ['first_day' => '2027-06-28', 'last_day' => '2027-06-30'])
        ->assertJsonPath('data.schedule.reminders', ['2027-06-28', '2027-07-01', '2027-07-05', '2027-07-07']);
    expect(PromotionalCampaign::query()->where('type', 'promotion')->count())->toBe(0);
});

it('refuses a promotion that makes no sense', function (array $fields, string $error): void {
    $fields = array_map(fn (mixed $value): mixed => $value instanceof Closure ? $value() : $value, $fields);

    promoCall('POST', '', promoFields($fields))->assertUnprocessable()->assertJsonValidationErrors([$error]);

    expect(PromotionalCampaign::query()->where('type', 'promotion')->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'starts in the past' => [['first_day' => '2027-01-09'], 'first_day'],
    'no end' => [['last_day' => null], 'last_day'],
    'ends before it starts' => [['last_day' => '2027-01-14'], 'last_day'],
    'a renter plan' => [['plan' => fn (): string => tap(promoPlan('renter-premium'))->update(['is_active' => true])->uuid], 'plan'],
    'the free plan' => [['plan' => fn (): string => promoPlan('agent-free')->uuid], 'plan'],
    'a plan off sale' => [['plan' => fn (): string => promoPlan('agent-premium')->uuid], 'plan'],
    'a name with a hidden character' => [['name' => "Off\u{0}re"], 'name'],
    'longer than allowed' => [['last_day' => '2029-01-15'], 'last_day'],
    'sign-up days before the calendar' => [['registered_from' => '0000-01-01'], 'registered_from'],
    'sign-up end before the calendar' => [['registered_until' => '0000-01-01'], 'registered_until'],
    'a town' => [['neighbourhoods' => fn (): array => [Location::factory()->city()->create()->uuid]], 'neighbourhoods.0'],
    'sign-up days reversed' => [['registered_from' => '2026-12-02', 'registered_until' => '2026-12-01'], 'registered_until'],
]);

it('creates one promotion when the same form is sent twice', function (): void {
    $promotion = createPromo();

    promoCall('POST', '', promoFields(['name' => ' offre  DE lancement ']))->assertUnprocessable()->assertJsonValidationErrors(['name']);
    createPromo(['name' => 'Offre de lancement +']);
    createPromo(['name' => str_repeat('щ', 100)]);
    createPromo(['first_day' => '2027-01-16']);

    promoCall('DELETE', "/{$promotion->uuid}")->assertNoContent();
    createPromo();
});

it('changes everything before the first day and nothing but the end after it', function (): void {
    $agent = promoAgent();
    promoAgent();
    $promotion = createPromo();
    $edit = promoFields(['name' => 'Offre de mars', 'first_day' => '2027-03-01', 'last_day' => '2027-03-31', 'registered_until' => '2026-01-01']);
    $agent->forceFill(['created_at' => '2025-06-01'])->save();

    promoCall('PUT', "/{$promotion->uuid}", $edit)->assertOk()
        ->assertJsonPath('data.name', 'Offre de mars')
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.agents_count', 1);
    hourlyCheck('2027-02-28 22:00:00');
    expect(promoGrants($promotion))->toBe([]);

    hourlyCheck('2027-02-28 23:00:00');
    expect(promoGrants($promotion))->toBe([$agent->id]);

    promoCall('PUT', "/{$promotion->uuid}", [...$edit, 'first_day' => '2027-03-02'])
        ->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_STARTED');
    promoCall('DELETE', "/{$promotion->uuid}")
        ->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_STARTED');
    expect($promotion->fresh()->trashed())->toBeFalse()
        ->and($promotion->fresh()->starts_at->toIso8601String())->toBe('2027-02-28T23:00:00+00:00');
});

it('moves the end for every agent who has the promotion, and for those who join later', function (): void {
    [$one, $two] = [promoAgent(), promoAgent()];
    $promotion = createPromo(['first_day' => '2027-01-10']);
    $other = UserGrant::factory()->create(['user_id' => $one->id, 'plan_id' => promoPlan()->id, 'expires_at' => '2027-02-01 00:00:00']);

    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-08-31'])->assertOk()
        ->assertJsonPath('data.last_day', '2027-08-31')
        ->assertJsonPath('data.schedule.comes_down_on', '2027-09-08');
    $late = promoAgent();
    hourlyCheck('2027-07-15 10:00:00');

    $ends = UserGrant::query()->where('campaign_id', $promotion->id)->orderBy('user_id')->get();
    expect($ends->pluck('user_id')->all())->toBe([$one->id, $two->id, $late->id])
        ->and($ends->map(fn (UserGrant $grant): string => $grant->expires_at->toDateTimeString())->unique()->all())->toBe(['2027-08-31 23:00:00'])
        ->and($other->fresh()->expires_at->toDateString())->toBe('2027-02-01');

    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2029-01-10'])->assertUnprocessable()->assertJsonValidationErrors(['last_day']);
    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-07-14'])->assertUnprocessable()->assertJsonValidationErrors(['last_day']);
    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-07-15'])->assertOk();
    $this->travelTo('2027-07-15 23:00:00');
    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-09-30'])
        ->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_NOT_RUNNING');
});

it('stops early, keeps 7 more days, and warns the same day then 3 and 1 days before', function (): void {
    $agent = promoAgent(5);
    $small = promoAgent(1);
    $promotion = createPromo(['first_day' => '2027-01-10']);
    $this->travelTo('2027-03-03 10:00:00');

    promoCall('GET', "/{$promotion->uuid}")
        ->assertJsonPath('data.if_stopped_now.online_until', '2027-03-10')
        ->assertJsonPath('data.if_stopped_now.agents', 1)
        ->assertJsonPath('data.if_stopped_now.listings', 3);
    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk()
        ->assertJsonPath('data.status', 'ended')
        ->assertJsonPath('data.last_day', '2027-03-03')
        ->assertJsonPath('data.schedule.online_until', '2027-03-10')
        ->assertJsonPath('data.schedule.reminders', ['2027-03-03', '2027-03-08', '2027-03-10']);

    Notification::assertSentToTimes($agent, PlanEndingNotification::class, 1);
    promoAgent();
    foreach (range(3, 11) as $day) {
        $this->travelTo("2027-03-{$day} 04:00:00");
        app(FeatureGateService::class)->flush();
        $this->artisan('listings:enforce-quota')->assertSuccessful();
        expect($agent->marketActivities()->where('status', MarketActivityStatus::ACTIVE->value)->count())->toBe($day < 11 ? 5 : 2);
        $this->travelTo("2027-03-{$day} 12:00:00");
        $this->artisan('plans:remind-ending')->assertSuccessful();
        $this->artisan('promotions:give')->assertSuccessful();
    }

    expect(Notification::sent($agent, PlanEndingNotification::class)->map->daysLeft->all())->toBe([8, 3, 1])
        ->and(Notification::sent($small, PlanEndingNotification::class))->toHaveCount(1)
        ->and(promoGrants($promotion))->toHaveCount(2);
    promoCall('GET', "/{$promotion->uuid}")
        ->assertJsonPath('data.impact', ['done' => true, 'agents' => 1, 'listings' => 3])
        ->assertJsonPath('data.if_stopped_now', null);
    promoCall('POST', "/{$promotion->uuid}/stop")->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_NOT_RUNNING');
});

it('counts the listings that came down even if no reminder was sent', function (): void {
    promoAgent(5);
    $promotion = createPromo(['first_day' => '2027-01-10', 'last_day' => '2027-01-10']);

    $this->travelTo('2027-01-18 04:00:00');
    app(FeatureGateService::class)->flush();
    $this->artisan('listings:enforce-quota')->assertSuccessful();

    promoCall('GET', "/{$promotion->uuid}")->assertJsonPath('data.impact', ['done' => true, 'agents' => 1, 'listings' => 3]);
});

it('stops a promotion before its first day only by deleting it', function (): void {
    $promotion = createPromo();

    promoCall('POST', "/{$promotion->uuid}/stop")->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_NOT_RUNNING');
    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-08-31'])->assertUnprocessable()->assertJsonPath('code', 'PROMOTION_NOT_RUNNING');
    promoCall('DELETE', "/{$promotion->uuid}")->assertNoContent();

    promoAgent();
    hourlyCheck('2027-02-01 10:00:00');
    expect(promoGrants($promotion))->toBe([]);
    promoCall('GET', "/{$promotion->uuid}")->assertNotFound();
});

it('leaves out of the numbers and the emails an agent covered by something longer', function (): void {
    $agent = promoAgent(5);
    $paying = promoAgent(4);
    $trial = promoAgent(4);
    UserSubscription::factory()->create(['user_id' => $paying->id, 'plan_id' => promoPlan()->id, 'status' => SubscriptionStatus::ACTIVE, 'ends_at' => '2027-12-31 00:00:00']);
    UserGrant::factory()->create(['user_id' => $trial->id, 'plan_id' => promoPlan()->id, 'expires_at' => '2027-04-01 00:00:00']);
    $promotion = createPromo(['first_day' => '2027-01-10']);

    expect(promoGrants($promotion))->toHaveCount(3);
    Notification::assertSentTo([$agent, $trial], PromotionStartedNotification::class);
    Notification::assertNotSentTo($paying, PromotionStartedNotification::class);
    promoCall('GET', "/{$promotion->uuid}")
        ->assertJsonPath('data.agents_count', 3)
        ->assertJsonPath('data.impact', ['done' => false, 'agents' => 2, 'listings' => 5])
        ->assertJsonPath('data.if_stopped_now.agents', 1)
        ->assertJsonPath('data.if_stopped_now.listings', 3);

    $this->travelTo('2027-03-03 10:00:00');
    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk();
    Notification::assertSentTo($agent, PlanEndingNotification::class);
    Notification::assertNotSentTo([$paying, $trial], PlanEndingNotification::class);
});

it('writes who did what to the audit log', function (): void {
    $promotion = createPromo();
    promoCall('PUT', "/{$promotion->uuid}", promoFields(['name' => 'Nouveau nom']))->assertOk();
    $this->travelTo('2027-01-15 10:00:00');
    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-08-31'])->assertOk();
    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk();
    $deleted = createPromo(['first_day' => '2027-02-01']);
    promoCall('DELETE', "/{$deleted->uuid}")->assertNoContent();

    $logs = AuditLog::query()->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['promotion.created', 'promotion.updated', 'promotion.last_day_changed', 'promotion.stopped', 'promotion.created', 'promotion.deleted'])
        ->and($logs->pluck('actor_id')->unique()->all())->toBe([$this->admin->id])
        ->and($logs[0]->target_id)->toBe($promotion->id)
        ->and($logs[2]->metadata)->toBe(['to' => '2027-08-31', 'from' => '2027-06-30']);
});

it('lists promotions apart from the automatic offers, which cannot touch them', function (): void {
    promoAgent();
    $ended = createPromo(['name' => 'Janvier', 'first_day' => '2027-01-10', 'last_day' => '2027-01-11']);
    $this->travelTo('2027-01-13 08:00:00');
    $running = createPromo(['name' => 'En cours', 'first_day' => '2027-01-13']);
    $scheduled = createPromo(['name' => 'Plus tard', 'first_day' => '2027-09-01', 'last_day' => '2027-09-30']);

    promoCall('GET')->assertOk()
        ->assertJsonPath('data.*.id', [$scheduled->uuid, $running->uuid, $ended->uuid])
        ->assertJsonPath('data.*.status', ['scheduled', 'running', 'ended'])
        ->assertJsonPath('data.1.created_by', 'Clarisse')
        ->assertJsonPath('data.1.days_left', 168);
    $this->actingAs($this->admin)->getJson('/api/v1/admin/campaigns')->assertJsonCount(8, 'data');
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/campaigns/{$running->uuid}", ['ends_at' => null])->assertNotFound();
    $offer = PromotionalCampaign::query()->where('slug', 'signup-trial-agent')->sole();
    promoCall('POST', "/{$offer->uuid}/stop")->assertNotFound();
    expect($running->fresh()->ends_at)->not->toBeNull();
});

it('writes the start email in French, for the morning, and drops it if the promotion stopped', function (): void {
    $agent = promoAgent(0, ['first_name' => 'Jean']);
    $promotion = createPromo();
    hourlyCheck('2027-01-14 23:00:00');

    $sent = Notification::sent($agent, PromotionStartedNotification::class)->sole();
    $mail = $sent->toMail($agent);
    expect($mail->subject)->toBe('Agent Pro vous est offert jusqu’au 30 juin')
        ->and($mail->greeting)->toBe('Bonjour Jean,')
        ->and($mail->introLines)->toBe(['Avec « Offre de lancement », vous publiez autant d’annonces que vous voulez jusqu’au 30 juin. Vous n’avez rien à payer.'])
        ->and($mail->actionUrl)->toEndWith('/agent/annonces')
        ->and($sent->withDelay($agent)['mail']->toDateTimeString())->toBe('2027-01-15 09:00:00')
        ->and($sent->shouldSend($agent, 'mail'))->toBeTrue();

    $this->travelTo('2027-01-15 09:30:00');
    expect($sent->withDelay($agent)['mail']->lessThanOrEqualTo(now()))->toBeTrue();
    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk();
    expect($sent->shouldSend($agent, 'mail'))->toBeFalse();
});

it('switches an automatic offer off without taking anything back, and refuses absurd values', function (): void {
    $offer = PromotionalCampaign::query()->where('slug', 'signup-trial-agent')->sole();
    $grant = UserGrant::factory()->create(['user_id' => promoAgent()->id, 'campaign_id' => $offer->id, 'plan_id' => $offer->plan_id, 'expires_at' => '2027-02-01 00:00:00']);
    $patch = fn (array $data): TestResponse => $this->actingAs($this->admin)->patchJson("/api/v1/admin/campaigns/{$offer->uuid}", $data);

    $patch(['is_active' => false])->assertOk()->assertJsonPath('data.disabled_at', '2027-01-10T08:00:00.000000Z');
    $this->travel(1)->days();
    $patch(['is_active' => false])->assertJsonPath('data.disabled_at', '2027-01-10T08:00:00.000000Z');
    expect($grant->fresh()->expires_at->toDateString())->toBe('2027-02-01');
    $patch(['is_active' => true])->assertJsonPath('data.disabled_at', null);

    $patch(['config' => ['days_from_signup' => 0]])->assertUnprocessable()->assertJsonValidationErrors(['config.days_from_signup']);
    $patch(['config' => ['surprise' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['config']);
    expect($offer->fresh()->config)->toBe(['days_from_signup' => 30]);
});

it('sends one email the day a promotion stops, even if the daily reminder runs first', function (): void {
    $agent = promoAgent(5);
    $promotion = createPromo(['first_day' => '2027-01-10']);
    $this->travelTo('2027-03-03 08:30:00');
    Queue::fake();
    promoCall('POST', "/{$promotion->uuid}/stop")->assertOk();
    Queue::assertPushed(WarnOfStoppedPromotion::class);

    foreach (range(3, 10) as $day) {
        $this->travelTo("2027-03-{$day} 09:00:00");
        $this->artisan('plans:remind-ending')->assertSuccessful();
        app(PromotionDeliveryService::class)->warnNextBatch($promotion->fresh(), 0);
    }

    expect(Notification::sent($agent, PlanEndingNotification::class)->map->daysLeft->all())->toBe([8, 3, 1]);
});

it('does not write "nothing to pay" to an agent who is paying', function (): void {
    $paying = promoAgent();
    UserSubscription::factory()->create(['user_id' => $paying->id, 'plan_id' => promoPlan()->id, 'status' => SubscriptionStatus::ACTIVE, 'ends_at' => '2027-02-05 12:00:00']);
    $free = promoAgent();
    UserSubscription::factory()->create(['user_id' => $free->id, 'plan_id' => promoPlan('agent-free')->id, 'status' => SubscriptionStatus::ACTIVE, 'ends_at' => '2027-12-31 12:00:00']);
    $promotion = createPromo(['first_day' => '2027-01-10']);

    expect(promoGrants($promotion))->toBe([$paying->id, $free->id]);
    Notification::assertSentTo($free, PromotionStartedNotification::class);
    hourlyCheck('2027-02-06 10:00:00');
    Notification::assertNotSentTo($paying, PromotionStartedNotification::class);
});

it('sends a start email later when it could not be queued the first time', function (): void {
    [$first, $second] = [promoAgent(), promoAgent()];
    $failing = true;
    $this->mock(Dispatcher::class)->shouldReceive('send')->andReturnUsing(function ($to, $notification) use (&$failing, $first): void {
        if ($failing && $to->is($first)) {
            throw new RuntimeException('The queue is down.');
        }

        Notification::send($to, $notification);
    });
    createPromo(['first_day' => '2027-01-10']);
    Notification::assertNotSentTo($first, PromotionStartedNotification::class);

    $failing = false;
    hourlyCheck('2027-01-10 11:00:00');
    hourlyCheck('2027-01-10 12:00:00');

    Notification::assertSentToTimes($first, PromotionStartedNotification::class, 1);
    Notification::assertSentToTimes($second, PromotionStartedNotification::class, 1);
});

it('never shows a reminder older than the change of the last day, nor an end that has not happened', function (): void {
    promoAgent(5);
    $promotion = createPromo(['first_day' => '2027-01-10']);
    $this->travelTo('2027-03-03 08:00:00');

    promoCall('PUT', "/{$promotion->uuid}/last-day", ['last_day' => '2027-03-05'])
        ->assertJsonPath('data.schedule.reminders', ['2027-03-03', '2027-03-06', '2027-03-10', '2027-03-12']);

    $this->travelTo('2027-03-13 03:59:59');
    promoCall('GET', "/{$promotion->uuid}")->assertJsonPath('data.impact', ['done' => false, 'agents' => 1, 'listings' => 3]);
});

it('never queues itself forever when the batch size is wrong', function (): void {
    config(['subscription.promotion_batch' => 0]);
    promoAgent();

    expect(promoGrants(createPromo(['first_day' => '2027-01-10'])))->toHaveCount(1);
});
