<?php

declare(strict_types=1);

use App\Enums\CampaignType;
use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Enums\PlanEndKind;
use App\Enums\ProfileStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Feature;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\PlanEnd;
use App\Models\PlatformSetting;
use App\Models\PromotionalCampaign;
use App\Models\Property;
use App\Models\SavedListing;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Notifications\ListingsUnpublishedNotification;
use App\Notifications\PlanEndingNotification;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\Setting\PlatformSettingService;
use App\Services\Subscription\FeatureGateService;
use App\Services\Subscription\PlanCoverageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    $this->travelTo('2027-06-01 08:00:00');
});

function endingAgent(int $listings = 4): User
{
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create(['first_name' => 'Jean']);
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->active()->count($listings)->create(['user_id' => $agent->id, 'property_id' => $property->id]);

    return $agent;
}

function endingPlanId(string $slug): int
{
    return (int) Plan::query()->where('slug', $slug)->value('id');
}

function offerUntil(User $agent, string $until, string $slug = 'agent-pro', array $with = []): UserGrant
{
    return UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => endingPlanId($slug),
        'source' => GrantSource::MANUAL,
        'expires_at' => $until,
        ...$with,
    ]);
}

function subscribedUntil(User $agent, string $until, string $slug = 'agent-pro', SubscriptionStatus $status = SubscriptionStatus::ACTIVE): UserSubscription
{
    return UserSubscription::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => endingPlanId($slug),
        'status' => $status,
        'started_at' => '2027-05-01 00:00:00',
        'ends_at' => $until,
    ]);
}

function remindOn(string $day): void
{
    test()->travelTo("{$day} 09:00:00");
    app(FeatureGateService::class)->flush();
    test()->artisan('plans:remind-ending')->assertSuccessful();
}

function daysTold(User $agent): array
{
    return Notification::sent($agent, PlanEndingNotification::class)
        ->map(fn (PlanEndingNotification $mail): int => $mail->daysLeft)->all();
}

it('reminds an agent 14, 7, 3 and 1 days before the listings come down, once each', function (): void {
    $agent = endingAgent();
    offerUntil($agent, '2027-06-30 23:00:00');

    foreach (range(20, 30) as $day) {
        remindOn("2027-06-{$day}");
    }
    foreach (range(1, 9) as $day) {
        remindOn("2027-07-0{$day}");
        remindOn("2027-07-0{$day}");
    }

    expect(daysTold($agent))->toBe([14, 7, 3, 1])
        ->and(PlanEnd::query()->sole()->comes_down_on->toDateString())->toBe('2027-07-08');
});

it('sends the missed reminder the next day, with the real number of days left', function (): void {
    $agent = endingAgent();
    offerUntil($agent, '2027-06-30 23:00:00');

    remindOn('2027-06-24');
    remindOn('2027-07-02');
    remindOn('2027-07-03');

    expect(daysTold($agent))->toBe([14, 6]);
});

it('starts again when the end date moves', function (): void {
    $agent = endingAgent();
    $offer = offerUntil($agent, '2027-06-30 23:00:00');
    remindOn('2027-06-24');

    $offer->update(['expires_at' => '2027-07-31 23:00:00']);
    remindOn('2027-07-01');
    remindOn('2027-07-25');

    expect(daysTold($agent))->toBe([14, 14]);
});

it('sends a single email to an agent who has nothing to lose', function (): void {
    $agent = endingAgent(2);
    offerUntil($agent, '2027-06-30 23:00:00');

    foreach (['2027-06-24', '2027-07-01', '2027-07-05', '2027-07-07'] as $day) {
        remindOn($day);
    }

    expect(daysTold($agent))->toBe([14]);
});

it('warns again an agent who went over the limit after that single email', function (): void {
    $agent = endingAgent(2);
    offerUntil($agent, '2027-06-30 23:00:00');
    remindOn('2027-06-24');

    MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
    ]);
    remindOn('2027-07-01');

    expect(daysTold($agent))->toBe([14, 7]);
});

it('counts from the latest end, whichever offer or subscription gives it', function (): void {
    $agent = endingAgent();
    offerUntil($agent, '2027-06-10 23:00:00');
    offerUntil($agent, '2027-06-20 23:00:00');
    subscribedUntil($agent, '2027-07-20 12:00:00');
    remindOn('2027-06-14');

    expect(daysTold($agent))->toBe([])
        ->and(app(PlanCoverageService::class)->current($agent)->comesDownOn()->toDateString())->toBe('2027-07-28')
        ->and(app(PlanCoverageService::class)->current($agent)->kind)->toBe(PlanEndKind::SUBSCRIPTION);
});

it('takes the later of two offers, whatever their order', function (array $ends): void {
    $agent = endingAgent();
    foreach ($ends as $end) {
        offerUntil($agent, $end);
    }

    expect(app(PlanCoverageService::class)->current($agent)->lastDay()->toDateString())->toBe('2027-06-20');
})->with([
    'later one first' => [['2027-06-20 12:00:00', '2027-06-10 12:00:00']],
    'later one last' => [['2027-06-10 12:00:00', '2027-06-20 12:00:00']],
]);

it('closes the end of an agent who lost nothing, so that it is never blamed later', function (): void {
    $agent = endingAgent(2);
    offerUntil($agent, '2027-06-30 23:00:00');
    remindOn('2027-06-24');

    $this->travelTo('2027-07-08 04:00:00');
    app(FeatureGateService::class)->flush();
    $this->artisan('listings:enforce-quota')->assertSuccessful();

    $end = PlanEnd::query()->sole();
    expect($end->closed_at)->not->toBeNull()
        ->and($end->drafted_count)->toBeNull();
});

it('announces the day the nightly check really runs', function (string $end, string $lastDay, string $comesDown): void {
    $agent = endingAgent();
    offerUntil($agent, $end);
    $coverage = app(PlanCoverageService::class)->current($agent);

    expect($coverage->lastDay()->toDateString())->toBe($lastDay)
        ->and($coverage->comesDownOn()->toDateString())->toBe($comesDown);

    $this->travelTo("{$comesDown} 04:00:00");
    app(FeatureGateService::class)->flush();
    expect(app(FeatureGateService::class)->effectivePlan($agent, PlanAudience::AGENT))->toBeNull();

    $this->travelTo(now()->subDay());
    app(FeatureGateService::class)->flush();
    expect(app(FeatureGateService::class)->effectivePlan($agent, PlanAudience::AGENT)?->slug)->toBe('agent-pro');
})->with([
    'midnight in Douala' => ['2027-06-30 23:00:00', '2027-06-30', '2027-07-08'],
    'the afternoon' => ['2027-06-30 14:00:00', '2027-06-30', '2027-07-08'],
    'before the nightly check' => ['2027-06-30 03:00:00', '2027-06-30', '2027-07-07'],
    'exactly at the nightly check' => ['2027-06-30 04:00:00', '2027-06-30', '2027-07-07'],
]);

it('leaves out renters, the free plan, cancelled subscriptions and suspended agents', function (): void {
    $renter = User::factory()->withRole('renter')->create();
    offerUntil($renter, '2027-06-30 23:00:00', 'renter-explorer');
    $free = endingAgent();
    offerUntil($free, '2027-06-30 23:00:00', 'agent-free');
    $cancelled = endingAgent();
    subscribedUntil($cancelled, '2027-06-30 23:00:00', status: SubscriptionStatus::CANCELLED);
    $suspended = endingAgent();
    offerUntil($suspended, '2027-06-30 23:00:00');
    $suspended->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();
    $reminded = endingAgent();
    subscribedUntil($reminded, '2027-06-30 23:00:00');

    remindOn('2027-06-24');

    Notification::assertSentTo($reminded, PlanEndingNotification::class);
    Notification::assertCount(1);
});

it('follows the number of extra days the admin set', function (): void {
    PlatformSetting::query()->where('key', 'subscription.grace_days')->update(['value' => '3']);
    app(PlatformSettingService::class)->flush();
    $agent = endingAgent();
    offerUntil($agent, '2027-06-30 23:00:00');

    expect(app(PlanCoverageService::class)->current($agent)->comesDownOn()->toDateString())->toBe('2027-07-04');
});

it('uses the days set in the configuration', function (): void {
    config(['subscription.reminder_days' => '10, 2']);
    $agent = endingAgent();
    offerUntil($agent, '2027-06-30 23:00:00');

    foreach (['2027-06-24', '2027-06-28', '2027-07-01', '2027-07-06', '2027-07-07'] as $day) {
        remindOn($day);
    }

    expect(daysTold($agent))->toBe([10, 2]);
});

it('says in French what ends, until when, and what will be kept', function (): void {
    $agent = endingAgent(0);
    foreach (['Studio à Akwa', 'Villa à Makepe', 'Duplex à Bonapriso'] as $title) {
        MarketActivity::factory()->active()->create([
            'user_id' => $agent->id,
            'property_id' => Property::factory()->create(['owner_id' => $agent->id, 'title' => $title])->id,
        ]);
    }
    $campaign = PromotionalCampaign::query()->create([
        'slug' => 'lancement', 'name' => 'Offre de lancement', 'type' => CampaignType::LAUNCH_PROMO,
        'plan_id' => endingPlanId('agent-pro'), 'config' => [], 'is_active' => true,
    ]);
    offerUntil($agent, '2027-06-30 23:00:00', with: ['campaign_id' => $campaign->id]);

    remindOn('2027-06-24');
    remindOn('2027-07-07');

    [$first, $last] = Notification::sent($agent, PlanEndingNotification::class)
        ->map(fn (PlanEndingNotification $mail) => $mail->toMail($agent))->all();

    expect($first->subject)->toBe('Choisissez les annonces à garder')
        ->and([$first->actionUrl, $last->actionUrl])->each->toEndWith('/agent/annonces/garder')
        ->and($first->introLines[0])->toBe('« Offre de lancement » se termine le 30 juin. Vos 3 annonces restent en ligne jusqu’au 7 juillet, puis la formule gratuite en permet 2.')
        ->and($last->subject)->toBe('Dernier jour pour choisir vos annonces')
        ->and($last->introLines[0])->toBe('Demain, 1 de vos 3 annonces passera en brouillon. Sans choix de votre part, nous garderons « Duplex à Bonapriso » et « Villa à Makepe ».');
});

it('reports the later end when two offers or subscriptions give the same plan', function (array $offers, array $subscriptions): void {
    $agent = endingAgent();
    foreach ($offers as $end) {
        offerUntil($agent, $end);
    }
    foreach ($subscriptions as $end) {
        subscribedUntil($agent, $end);
    }

    expect(app(FeatureGateService::class)->effectiveUntil($agent, PlanAudience::AGENT)->toDateString())->toBe('2027-07-30');
})->with([
    'two offers, later first' => [['2027-07-30 12:00:00', '2027-06-10 12:00:00'], []],
    'two offers, later last' => [['2027-06-10 12:00:00', '2027-07-30 12:00:00'], []],
    'two subscriptions, later first' => [[], ['2027-07-30 12:00:00', '2027-06-10 12:00:00']],
    'two subscriptions, later last' => [[], ['2027-06-10 12:00:00', '2027-07-30 12:00:00']],
    'the offer lasts longer' => [['2027-07-30 12:00:00'], ['2027-06-10 12:00:00']],
    'the subscription lasts longer' => [['2027-06-10 12:00:00'], ['2027-07-30 12:00:00']],
]);

function checkAt(string $moment): void
{
    test()->travelTo($moment);
    app(FeatureGateService::class)->flush();
    test()->artisan('listings:enforce-quota')->assertSuccessful();
}

function liveCount(User $agent): int
{
    return $agent->marketActivities()->where('status', 'active')->count();
}

it('follows a paid subscription through the extra days, although it is marked expired', function (): void {
    $agent = endingAgent(5);
    subscribedUntil($agent, '2027-06-30 14:00:00');

    foreach (['2027-06-24', '2027-07-01', '2027-07-05', '2027-07-07'] as $day) {
        $this->travelTo("{$day} 03:00:00");
        $this->artisan('subscriptions:expire-lapsed')->assertSuccessful();
        checkAt("{$day} 04:00:00");
        expect(liveCount($agent))->toBe(5);
        remindOn($day);
    }
    checkAt('2027-07-08 04:00:00');

    expect(daysTold($agent))->toBe([14, 7, 3, 1])
        ->and(liveCount($agent))->toBe(2);
});

it('keeps the extra days when the agent also has the free plan', function (string $freeUntil): void {
    $agent = endingAgent(5);
    offerUntil($agent, '2027-06-30 23:00:00');
    offerUntil($agent, $freeUntil, 'agent-free');

    checkAt('2027-07-07 04:00:00');
    expect(liveCount($agent))->toBe(5);

    checkAt('2027-07-08 04:00:00');
    expect(liveCount($agent))->toBe(2);
})->with([
    'still running' => ['2027-12-31 23:00:00'],
    'ended after the paid one' => ['2027-07-03 23:00:00'],
]);

it('never takes listings down before the announced day, even when the check runs late', function (): void {
    $agent = endingAgent(5);
    offerUntil($agent, '2027-06-30 04:00:30');
    expect(app(PlanCoverageService::class)->current($agent)->comesDownOn()->toDateString())->toBe('2027-07-08');

    checkAt('2027-07-07 04:00:45');
    expect(liveCount($agent))->toBe(5);

    checkAt('2027-07-08 04:00:45');
    expect(liveCount($agent))->toBe(2);
});

it('explains the end when no reminder prepared it, and closes the outdated ones', function (): void {
    $agent = endingAgent(5);
    $offer = offerUntil($agent, '2027-07-02 23:00:00');
    remindOn('2027-06-27');
    $offer->update(['expires_at' => '2027-06-18 23:00:00']);

    checkAt('2027-06-28 04:00:00');

    Notification::assertSentTo($agent, ListingsUnpublishedNotification::class,
        fn (ListingsUnpublishedNotification $mail): bool => str_contains($mail->toMail($agent)->introLines[0], 'Votre offre Agent Pro est terminée'));
    expect(PlanEnd::query()->where('drafted_count', 3)->sole()->comes_down_on->toDateString())->toBe('2027-06-26')
        ->and(PlanEnd::query()->whereNull('closed_at')->count())->toBe(0);
});

it('does not blame an old plan end when an admin lowers the limit later', function (): void {
    $agent = endingAgent(2);
    offerUntil($agent, '2027-06-30 23:00:00');
    remindOn('2027-06-24');
    checkAt('2027-07-08 04:00:00');
    Plan::query()->where('slug', 'agent-free')->sole()->features()->updateExistingPivot(
        Feature::query()->where('slug', 'max_active_listings')->value('id'), ['value' => json_encode(1)],
    );

    checkAt('2027-07-12 04:00:00');

    expect(liveCount($agent))->toBe(1);
    Notification::assertSentTo($agent, ListingsUnpublishedNotification::class,
        fn (ListingsUnpublishedNotification $mail): bool => $mail->toMail($agent)->introLines[0] === 'Votre formule permet 1 annonce en ligne. Vous gardez 1 annonce en ligne.');
});

it('tells the agent their own choice, best listing first', function (): void {
    $agent = endingAgent(0);
    [$first, $second, $third] = array_map(fn (string $title): MarketActivity => MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id, 'title' => $title])->id,
    ]), ['Un', 'Deux', 'Trois']);
    SavedListing::factory()->count(2)->create(['market_activity_id' => $first->id]);
    offerUntil($agent, '2027-06-30 23:00:00');
    $this->actingAs($agent)->putJson('/api/v1/my-listings/kept', ['listings' => [$second->uuid, $first->uuid]])->assertOk();

    remindOn('2027-06-24');

    remindOn('2027-07-07');

    [$mail, $last] = Notification::sent($agent, PlanEndingNotification::class)
        ->map(fn (PlanEndingNotification $sent) => $sent->toMail($agent))->all();
    expect($mail->introLines[1])->toBe('Vous garderez « Un » et « Deux ». Vous pouvez encore changer d’avis.')
        ->and([$mail->subject, $last->subject])->each->toBe('Votre choix d’annonces est enregistré')
        ->and([$mail->actionText, $last->actionText])->each->toBe('Changer mon choix');
});

it('still asks to choose when only part of the choice is made', function (): void {
    $agent = endingAgent(3);
    offerUntil($agent, '2027-06-30 23:00:00');
    $this->actingAs($agent)->putJson('/api/v1/my-listings/kept', ['listings' => [$agent->marketActivities()->first()->uuid]])->assertOk();

    remindOn('2027-06-24');
    remindOn('2027-07-07');

    [$first, $last] = Notification::sent($agent, PlanEndingNotification::class)
        ->map(fn (PlanEndingNotification $sent) => $sent->toMail($agent))->all();
    expect($first->subject)->toBe('Choisissez les annonces à garder')
        ->and($last->subject)->toBe('Dernier jour pour choisir vos annonces')
        ->and([$first->actionText, $last->actionText])->each->toBe('Choisir mes annonces');
});

it('asks for no choice when the free plan allows no listing', function (): void {
    $agent = endingAgent(3);
    Plan::query()->where('slug', 'agent-free')->sole()->features()->updateExistingPivot(
        Feature::query()->where('slug', 'max_active_listings')->value('id'), ['value' => json_encode(0)],
    );
    offerUntil($agent, '2027-06-30 23:00:00');

    remindOn('2027-06-24');
    checkAt('2027-07-08 04:00:00');

    $before = Notification::sent($agent, PlanEndingNotification::class)->sole()->toMail($agent);
    $after = Notification::sent($agent, ListingsUnpublishedNotification::class)->sole()->toMail($agent);
    expect($before->subject)->toBe('Vos annonces vont passer en brouillon')
        ->and($before->introLines)->toHaveCount(1)
        ->and($before->actionText)->toBeNull()
        ->and($after->introLines[1])->toBe('Vos 3 annonces sont dans vos brouillons et rien n’est supprimé.');
});

it('does not warn about agent listings when a renter plan ends', function (): void {
    $agent = endingAgent(5);
    offerUntil($agent, '2028-06-30 23:00:00');
    $renterPlan = subscribedUntil($agent, '2027-06-03 12:00:00', 'renter-explorer');

    expect((new SubscriptionExpiringNotification($renterPlan, 2))->toArray($agent)['listings_at_risk'])->toBe(0);
});

it('still warns and lets the agent choose on the last day when the plan ended early in the morning', function (): void {
    $agent = endingAgent(5);
    offerUntil($agent, '2027-06-30 06:00:00');
    remindOn('2027-07-04');

    remindOn('2027-07-07');

    expect(daysTold($agent))->toBe([4, 1]);
    $chosen = $agent->marketActivities()->value('uuid');
    $this->actingAs($agent)->putJson('/api/v1/my-listings/kept', ['listings' => [$chosen]])->assertOk();
    $this->actingAs($agent)->getJson('/api/v1/my-listings')->assertJsonPath('meta.plan_end.online_until', '2027-07-07');

    checkAt('2027-07-08 04:00:00');
    expect(liveCount($agent))->toBe(2)
        ->and(app(PlanCoverageService::class)->current($agent))->toBeNull();
});
