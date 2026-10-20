<?php

declare(strict_types=1);

use App\Enums\VerificationStatus;
use App\Enums\VisitStatus;
use App\Events\Grants\IdentityVerified;
use App\Exceptions\BusinessRuleException;
use App\Models\IdentityVerification;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\IdentityRejectedNotification;
use App\Services\Auth\AuthService;
use App\Services\Listing\ListingService;
use App\Services\Verification\VerificationService;
use App\Services\Visit\VisitService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/*
 * The 2026-10 race-condition inventory (#239), medium findings.
 *
 * A race is reproduced by running the competing write at the moment it would
 * land: a row changed behind a model already loaded, or a second request
 * started from inside the first. Where safety comes from lock ordering, which
 * one connection cannot contend with itself, the test pins the order instead.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/**
 * The code of the BusinessRuleException a call throws, or null.
 */
function businessRuleCode(Closure $call): ?string
{
    try {
        $call();
    } catch (BusinessRuleException $refused) {
        return $refused->errorCode;
    }

    return null;
}

/** @return list<string> the SQL a callback issued, in order */
function statementsIssuedBy(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $statements = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    return $statements;
}

// ── #233 login lockout vs a parallel burst ────────────────────────

it('counts a login attempt before checking the password, so a parallel burst cannot outrun the lockout', function () {
    User::factory()->create(['email' => 'burst@example.com', 'password' => 'the-right-one']);
    $auth = app(AuthService::class);

    // Nine failures: one guess left before the account locks.
    foreach (range(1, 9) as $attempt) {
        rescue(fn () => $auth->login('burst@example.com', 'wrong'), report: false);
    }

    // A second guess arrives while the first is still being checked.
    $real = Hash::getFacadeRoot();
    $concurrentStatus = null;
    Hash::swap(new class($real, function () use ($auth, &$concurrentStatus): void {
        try {
            $auth->login('burst@example.com', 'also-wrong');
        } catch (ValidationException $refused) {
            $concurrentStatus = $refused->status;
        }
    })
    {
        private bool $raced = false;

        public function __construct(private object $real, private Closure $race) {}

        public function check(string $value, ?string $hashed, array $options = []): bool
        {
            if (! $this->raced) {
                $this->raced = true;
                ($this->race)();
            }

            return $this->real->check($value, $hashed, $options);
        }

        public function __call(string $method, array $arguments): mixed
        {
            return $this->real->{$method}(...$arguments);
        }
    });

    rescue(fn () => $auth->login('burst@example.com', 'wrong-again'), report: false);

    // The tenth attempt was the one in flight; the eleventh is refused unchecked.
    expect($concurrentStatus)->toBe(429);
});

// ── #234 visit cancel / dispute re-check after the lock ───────────

it('refuses to cancel a visit that was disputed after the model was loaded', function () {
    $visit = Visit::factory()->pending()->create();

    Visit::whereKey($visit->id)->update(['status' => VisitStatus::DISPUTED->value]);
    expect($visit->status)->toBe(VisitStatus::PENDING);

    expect(businessRuleCode(fn () => app(VisitService::class)->cancel($visit)))->toBe('VISIT_NOT_CANCELLABLE')
        ->and(Visit::find($visit->id)->status)->toBe(VisitStatus::DISPUTED);
});

it('refuses to dispute a visit that was completed after the model was loaded', function () {
    $visit = Visit::factory()->scheduled()->create();

    Visit::whereKey($visit->id)->update(['status' => VisitStatus::COMPLETED->value]);
    expect($visit->status)->toBe(VisitStatus::SCHEDULED);

    expect(businessRuleCode(fn () => app(VisitService::class)->dispute($visit)))->toBe('VISIT_NOT_DISPUTABLE')
        ->and(Visit::find($visit->id)->status)->toBe(VisitStatus::COMPLETED);
});

// ── #235 identity review: one admin's decision, not both ──────────

it('refuses to reject a verification another admin approved after the model was loaded', function () {
    Notification::fake();
    $admin = User::factory()->withRole('admin')->create();
    $verification = IdentityVerification::factory()->pending()->create();

    IdentityVerification::whereKey($verification->id)->update(['status' => VerificationStatus::APPROVED->value]);
    expect($verification->status)->toBe(VerificationStatus::PENDING);

    expect(businessRuleCode(fn () => app(VerificationService::class)->reject($verification, $admin, 'Blurry document')))
        ->toBe('VERIFICATION_NOT_PENDING')
        ->and(IdentityVerification::find($verification->id)->status)->toBe(VerificationStatus::APPROVED);

    Notification::assertNotSentTo($verification->user, IdentityRejectedNotification::class);
});

it('refuses to approve a verification another admin rejected after the model was loaded', function () {
    Event::fake([IdentityVerified::class]);
    $admin = User::factory()->withRole('admin')->create();
    $verification = IdentityVerification::factory()->pending()->create();

    IdentityVerification::whereKey($verification->id)->update(['status' => VerificationStatus::REJECTED->value]);
    expect($verification->status)->toBe(VerificationStatus::PENDING);

    expect(businessRuleCode(fn () => app(VerificationService::class)->approve($verification, $admin)))
        ->toBe('VERIFICATION_NOT_PENDING')
        ->and(IdentityVerification::find($verification->id)->status)->toBe(VerificationStatus::REJECTED);

    Event::assertNotDispatched(IdentityVerified::class);
});

// ── #236 publish quota under the agent's lock ─────────────────────

it('locks the agent before counting their live listings, so two publishes cannot both pass the quota', function () {
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    $statements = statementsIssuedBy(fn () => app(ListingService::class)->publish($listing));

    $lock = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "users"') && str_ends_with($sql, 'for update'));
    $count = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select count(*) as "aggregate" from "market_activities"'));

    expect($lock)->not->toBeNull()
        ->and($count)->not->toBeNull()
        ->and($lock)->toBeLessThan($count);
});

it('refuses a second publish of the same listing once the first holds the lock', function () {
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);
    $stale = MarketActivity::find($listing->id);

    app(ListingService::class)->publish($listing);

    expect(businessRuleCode(fn () => app(ListingService::class)->publish($stale)))->toBe('LISTING_ALREADY_ACTIVE');
});
