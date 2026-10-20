<?php

declare(strict_types=1);

use App\Enums\DocumentType;
use App\Enums\SocialProvider;
use App\Enums\VerificationStatus;
use App\Exceptions\Auth\InvalidOAuthStateException;
use App\Exceptions\BusinessRuleException;
use App\Models\IdentityVerification;
use App\Models\Property;
use App\Models\Review;
use App\Models\User;
use App\Models\Visit;
use App\Services\Auth\OAuthStateService;
use App\Services\Auth\SocialAuthService;
use App\Services\Listing\MediaService;
use App\Services\Review\ReviewService;
use App\Services\Verification\VerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

uses(RefreshDatabase::class);

/*
 * The 2026-10 race-condition inventory (#239): the low findings (#237) and
 * the scheduler's locks (#231).
 *
 * The competing request is played by a query listener. It lands straight after
 * the read the race exploits and before the write that collides, outside any
 * savepoint the code under test opens: the order two real requests interleave in.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/**
 * Runs $competitor once, straight after the first query whose SQL contains $sql.
 */
function competeAfter(string $sql, Closure $competitor): void
{
    $done = false;

    DB::listen(function (QueryExecuted $query) use ($sql, $competitor, &$done): void {
        if ($done || ! str_contains($query->sql, $sql)) {
            return;
        }

        $done = true;
        $competitor();
    });
}

/**
 * @return list<string> the SQL a callback issued, in order
 */
function sqlIssuedBy(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $statements = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    return $statements;
}

// ── Identity submit: one pending verification per user ────────────

it('keeps one pending verification per user when two submissions race', function () {
    Storage::fake(config('verification.disk'));
    $user = User::factory()->create();

    competeAfter('from "identity_verifications" where "identity_verifications"."user_id"', fn () => IdentityVerification::factory()
        ->pending()
        ->create(['user_id' => $user->id]));

    expect(fn () => app(VerificationService::class)->submit($user, [
        'document_type' => DocumentType::CNI->value,
        'document_number' => 'CM7654321',
        'document_file' => UploadedFile::fake()->image('front.jpg'),
        'document_back_file' => UploadedFile::fake()->image('back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]))->toThrow(fn (BusinessRuleException $refused) => expect($refused->errorCode)->toBe('VERIFICATION_PENDING'));

    expect(IdentityVerification::query()->where('user_id', $user->id)->where('status', VerificationStatus::PENDING)->count())->toBe(1)
        ->and(Storage::disk(config('verification.disk'))->allFiles())->toBe([]);
});

// ── Review submit ─────────────────────────────────────────────────

it('answers a review that lost to a concurrent one with REVIEW_ALREADY_SUBMITTED, not a 500', function () {
    $renter = User::factory()->identityVerified()->create();
    $visit = Visit::factory()->bothConfirmed()->create(['renter_id' => $renter->id]);

    competeAfter('from "reviews" where "visit_id"', fn () => Review::factory()->create([
        'visit_id' => $visit->id,
        'reviewer_id' => $renter->id,
        'agent_id' => $visit->agent_id,
    ]));

    expect(fn () => app(ReviewService::class)->submit($renter, [
        'visit_id' => $visit->uuid,
        'listing_accuracy' => 5,
        'professionalism' => 4,
        'hidden_fees' => 5,
    ]))->toThrow(fn (BusinessRuleException $refused) => expect($refused->errorCode)->toBe('REVIEW_ALREADY_SUBMITTED'));

    expect(Review::query()->where('visit_id', $visit->id)->count())->toBe(1);
});

// ── First uploads to a property ───────────────────────────────────

it('locks the property before counting its photos, so two first uploads cannot both be primary', function () {
    Storage::fake('public');
    Queue::fake();
    $property = Property::factory()->create();

    $statements = sqlIssuedBy(fn () => app(MediaService::class)->uploadForProperty($property, [UploadedFile::fake()->image('front.jpg')]));

    $lock = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "properties"') && str_ends_with($sql, 'for update'));
    $count = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select count(*) as "aggregate" from "media"'));

    expect($lock)->not->toBeNull()
        ->and($count)->not->toBeNull()
        ->and($lock)->toBeLessThan($count);
});

// ── First social sign-in ──────────────────────────────────────────

it('signs in the account a concurrent first social sign-in created, instead of failing', function () {
    $socialUser = Mockery::mock(SocialiteUser::class);
    $socialUser->shouldReceive('getId')->andReturn('google-race');
    $socialUser->shouldReceive('getEmail')->andReturn('race@example.com');
    $socialUser->shouldReceive('getName')->andReturn('Race Winner');

    $driver = Mockery::mock();
    $driver->shouldReceive('stateless')->andReturnSelf();
    $driver->shouldReceive('with')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($socialUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    // The other callback creates the account after this one looked by email.
    competeAfter('from "users" where "email"', fn () => User::factory()->social(SocialProvider::Google)->create([
        'email' => 'race@example.com',
        'social_provider_id' => 'google-race',
    ]));

    $state = app(OAuthStateService::class)->issue()['state'];
    $result = app(SocialAuthService::class)->handleProviderCallback(SocialProvider::Google, 'code', $state);

    expect($result['is_new'])->toBeFalse()
        ->and($result['user']->email)->toBe('race@example.com')
        ->and(User::query()->where('email', 'race@example.com')->count())->toBe(1);
});

// ── OAuth state replay ────────────────────────────────────────────

it('lets one of two concurrent uses of an OAuth state through, never both', function () {
    // Redis, as in production: the array store has no atomic add.
    config()->set('cache.default', 'redis');
    $states = app(OAuthStateService::class);
    $state = $states->issue()['state'];
    $use = fn (): string => rescue(fn (): string => $states->consume($state) !== '' ? 'accepted' : 'refused', fn (InvalidOAuthStateException $refused): string => 'refused', report: false);

    // Where consume() reads before it writes, the second use runs in that gap.
    // An atomic add leaves no gap, so the second use then simply comes after.
    $second = null;
    Event::listen(CacheMissed::class, function (CacheMissed $missed) use (&$second, $use): void {
        if ($second === null && str_contains($missed->key, 'oauth.state.consumed')) {
            $second = 'pending';
            $second = $use();
        }
    });

    $first = $use();
    $second ??= $use();

    expect([$first, $second])->toBe(['accepted', 'refused']);
});

// ── #231 scheduler locks ──────────────────────────────────────────

it('keeps the scheduler’s overlap locks on the store that never evicts', function () {
    $this->artisan('schedule:list')->assertSuccessful();

    $events = app(Schedule::class)->events();

    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        expect($event->mutex->store)->toBe(config('cache.limiter'));
    }
});
