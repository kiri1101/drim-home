<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Http\Resources\V1\IdentityVerificationResource;
use App\Http\Resources\V1\ReportResource;
use App\Http\Resources\V1\ReviewResource;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\IdentityVerification;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\Review;
use App\Models\TwoFactorCredential;
use App\Models\User;
use App\Notifications\AdminTwoFactorNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    $this->travelTo(now()->startOfMinute());
    config(['throttle.two_factor_per_minute' => 100, 'throttle.two_factor_per_hour' => 100]);
    $this->admin = User::factory()->withRole('admin')->create();
});

function signInToken(User $user): string
{
    return test()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => fake()->uuid()])
        ->assertOk()
        ->json('token');
}

function withSession(string $token, string $method, string $path, array $body = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->json($method, "/api/v1{$path}", $body);
}

function codeAt(string $secret, int $stepsFromNow = 0): string
{
    return (new Google2FA)->oathTotp($secret, intdiv(now()->timestamp, 30) + $stepsFromNow);
}

function turnOnTwoFactor(User $user): array
{
    $token = signInToken($user);
    $secret = withSession($token, 'POST', '/auth/two-factor')->assertCreated()->json('data.secret');
    $codes = withSession($token, 'POST', '/auth/two-factor/confirm', ['code' => codeAt($secret)])->assertOk()->json('data.recovery_codes');
    test()->travel(1)->minutes();

    return ['token' => $token, 'secret' => $secret, 'codes' => $codes];
}

it('puts the second step in front of every admin route, after the role check', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/admin/'));

    expect($routes->count())->toBeGreaterThan(30);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        $role = array_search('role:admin', $middleware, true) ?: array_search('role:superadmin', $middleware, true);

        expect($middleware)->toContain('two-factor')
            ->and($role)->toBeInt()
            ->and(array_search('two-factor', $middleware, true))->toBeGreaterThan($role);
    }
});

it('refuses a password-only session, then opens the admin routes once the protection is on', function (): void {
    $token = signInToken($this->admin);

    withSession($token, 'GET', '/admin/verifications')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_SETUP_REQUIRED');
    withSession($token, 'GET', '/auth/two-factor')->assertOk()->assertExactJson(['data' => ['enabled' => false, 'confirmed' => false]]);

    $setup = withSession($token, 'POST', '/auth/two-factor')->assertCreated()->json('data');

    expect($setup['qr_code'])->toStartWith('<?xml')->toContain('<svg');
    withSession($token, 'GET', '/admin/verifications')->assertForbidden();

    $codes = withSession($token, 'POST', '/auth/two-factor/confirm', ['code' => codeAt($setup['secret'])])
        ->assertOk()
        ->json('data.recovery_codes');

    expect($codes)->toHaveCount(8)->and(array_unique($codes))->toHaveCount(8);
    withSession($token, 'GET', '/admin/verifications')->assertOk();
    withSession($token, 'GET', '/auth/two-factor')->assertExactJson(['data' => ['enabled' => true, 'confirmed' => true]]);
    Notification::assertSentTo($this->admin, AdminTwoFactorNotification::class, fn ($mail): bool => $mail->action === AuditAction::TwoFactorEnabled);
});

it('asks for a code again at every sign-in, for that session only', function (): void {
    ['token' => $first, 'secret' => $secret] = turnOnTwoFactor($this->admin);
    $second = signInToken($this->admin);

    withSession($second, 'GET', '/admin/verifications')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
    withSession($second, 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret)])->assertNoContent();
    withSession($second, 'GET', '/admin/verifications')->assertOk();
    withSession($first, 'GET', '/admin/verifications')->assertOk();
    withSession(signInToken($this->admin), 'GET', '/admin/verifications')->assertForbidden();
});

it('asks for a code again once the confirmation is too old', function (): void {
    config(['auth.two_factor.confirmed_for_minutes' => 480]);
    ['token' => $token] = turnOnTwoFactor($this->admin);

    $this->travel(478)->minutes();
    withSession($token, 'GET', '/admin/verifications')->assertOk();
    $this->travel(2)->minutes();
    withSession($token, 'GET', '/admin/verifications')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
});

it('accepts a code from one step ago or ahead, and nothing further', function (int $steps, bool $accepted): void {
    ['secret' => $secret] = turnOnTwoFactor($this->admin);

    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret, $steps)])
        ->assertStatus($accepted ? 204 : 422);
})->with([[-2, false], [-1, true], [0, true], [1, true], [2, false]]);

it('refuses a code that was already used, also the one that turned the protection on', function (): void {
    $token = signInToken($this->admin);
    $secret = withSession($token, 'POST', '/auth/two-factor')->json('data.secret');
    $code = codeAt($secret);
    withSession($token, 'POST', '/auth/two-factor/confirm', ['code' => $code])->assertOk();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => $code])->assertUnprocessable();

    $this->travel(1)->minutes();
    $next = codeAt($secret);
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => $next])->assertNoContent();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => $next])->assertUnprocessable();
});

it('refuses the code of another admin', function (): void {
    turnOnTwoFactor($this->admin);
    $other = turnOnTwoFactor(User::factory()->withRole('admin')->create());
    $token = signInToken($this->admin);

    withSession($token, 'POST', '/auth/two-factor/challenge', ['code' => codeAt($other['secret'])])->assertUnprocessable();
    withSession($token, 'POST', '/auth/two-factor/challenge', ['recovery_code' => $other['codes'][0]])->assertUnprocessable();
    withSession($token, 'GET', '/admin/verifications')->assertForbidden();
});

it('accepts each recovery code once, however it is typed, and says so by email', function (): void {
    ['codes' => $codes] = turnOnTwoFactor($this->admin);
    $typed = ' '.strtoupper(str_replace('-', ' ', $codes[2])).' ';
    $token = signInToken($this->admin);

    withSession($token, 'POST', '/auth/two-factor/challenge', ['recovery_code' => $typed])->assertNoContent();
    withSession($token, 'GET', '/admin/verifications')->assertOk();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['recovery_code' => $codes[2]])->assertUnprocessable();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['recovery_code' => $codes[3]])->assertNoContent();

    Notification::assertSentTo($this->admin, AdminTwoFactorNotification::class, fn ($mail): bool => $mail->action === AuditAction::TwoFactorRecoveryUsed);
    expect(AuditLog::query()->where('action', AuditAction::TwoFactorRecoveryUsed->value)->count())->toBe(2);
});

it('never lets a password-only session replace a protection that is on', function (): void {
    ['secret' => $secret] = turnOnTwoFactor($this->admin);
    $token = signInToken($this->admin);

    withSession($token, 'POST', '/auth/two-factor')->assertUnprocessable()->assertJsonPath('code', 'TWO_FACTOR_ALREADY_ON');
    withSession($token, 'POST', '/auth/two-factor/confirm', ['code' => codeAt($secret)])->assertUnprocessable()->assertJsonPath('code', 'TWO_FACTOR_ALREADY_ON');
    withSession($token, 'GET', '/admin/verifications')->assertForbidden();
});

it('refuses a challenge before the protection was confirmed', function (): void {
    $token = signInToken($this->admin);
    $secret = withSession($token, 'POST', '/auth/two-factor')->json('data.secret');

    withSession($token, 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret)])->assertUnprocessable()->assertJsonPath('code', 'TWO_FACTOR_SETUP_REQUIRED');
    withSession($token, 'GET', '/admin/verifications')->assertForbidden();
});

it('stops guessing, per account and whatever the session', function (int $perMinute, int $perHour, int $minutesBetween): void {
    ['secret' => $secret] = turnOnTwoFactor($this->admin);
    $tokens = [signInToken($this->admin), signInToken($this->admin)];
    $this->travel(2)->hours();
    config(['throttle.two_factor_per_minute' => $perMinute, 'throttle.two_factor_per_hour' => $perHour]);

    foreach (range(0, 2) as $try) {
        withSession($tokens[$try % 2], 'POST', '/auth/two-factor/challenge', ['code' => 'x'])->assertUnprocessable();
        $this->travel($minutesBetween)->minutes();
    }

    withSession($tokens[1], 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret)])->assertTooManyRequests();
})->with(['per minute' => [3, 100, 0], 'per hour' => [100, 3, 2]]);

it('keeps the key and the codes out of the database in readable form', function (): void {
    ['secret' => $secret, 'codes' => $codes] = turnOnTwoFactor($this->admin);
    $stored = json_encode(DB::table('two_factor_credentials')->get()).json_encode(DB::table('audit_logs')->get());

    expect($stored)->not->toContain($secret);

    foreach ($codes as $code) {
        expect($stored)->not->toContain($code)->not->toContain(str_replace('-', '', $code));
    }

    expect(TwoFactorCredential::query()->sole()->toArray())->not->toHaveKeys(['secret'])->not->toHaveKeys(['recovery_code_hashes']);
});

it('closes the second-step routes to anyone who is not an admin', function (): void {
    $token = signInToken(User::factory()->withRole('agent')->create());

    withSession($token, 'POST', '/auth/two-factor')->assertForbidden();
    withSession($token, 'POST', '/auth/two-factor/challenge', ['code' => '123456'])->assertForbidden();
});

it('lets only the superadmin reset another admin, who is signed out and starts again', function (): void {
    ['token' => $lost] = turnOnTwoFactor($this->admin);
    ['token' => $admin] = turnOnTwoFactor(User::factory()->withRole('admin')->create());
    $owner = User::factory()->withRole('superadmin')->create();
    ['token' => $super] = turnOnTwoFactor($owner);
    $path = "/admin/users/{$this->admin->uuid}/two-factor/reset";

    withSession($admin, 'POST', $path)->assertForbidden();
    withSession($lost, 'GET', '/admin/verifications')->assertOk();
    withSession(signInToken($owner), 'POST', $path)->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_REQUIRED');
    withSession($super, 'POST', $path)->assertNoContent();

    withSession($lost, 'GET', '/auth/me')->assertUnauthorized();
    withSession(signInToken($this->admin), 'GET', '/admin/verifications')->assertForbidden()->assertJsonPath('code', 'TWO_FACTOR_SETUP_REQUIRED');
    Notification::assertSentTo($this->admin, AdminTwoFactorNotification::class, fn ($mail): bool => $mail->action === AuditAction::TwoFactorReset);

    $line = AuditLog::query()->where('action', AuditAction::TwoFactorReset->value)->sole();
    expect($line->actor_id)->toBe($owner->id)->and($line->target_id)->toBe($this->admin->id);
});

it('resets the superadmin only from the server', function (): void {
    $owner = User::factory()->withRole('superadmin')->create();
    ['token' => $token] = turnOnTwoFactor($owner);

    withSession($token, 'POST', "/admin/users/{$owner->uuid}/two-factor/reset")->assertUnprocessable()->assertJsonPath('code', 'TWO_FACTOR_RESET_ON_SERVER');
    withSession($token, 'GET', '/admin/verifications')->assertOk();

    $this->artisan('two-factor:reset', ['email' => 'nobody@example.test'])->assertFailed();
    $this->artisan('two-factor:reset', ['email' => $owner->email])->assertSuccessful();

    withSession($token, 'GET', '/auth/me')->assertUnauthorized();
    expect(AuditLog::query()->where('action', AuditAction::TwoFactorReset->value)->sole()->actor_id)->toBeNull();
});

it('gives no admin view outside the admin routes to a password-only session', function (): void {
    ['token' => $confirmed] = turnOnTwoFactor($this->admin);
    $passwordOnly = signInToken($this->admin);
    $sees = function (string $token): bool {
        withSession($token, 'GET', '/auth/me')->assertOk();

        return request()->user()->actsAsAdmin();
    };

    expect($sees($confirmed))->toBeTrue()->and($sees($passwordOnly))->toBeFalse();

    $review = Review::factory()->create(['is_visible' => false]);
    withSession($confirmed, 'GET', '/auth/me');
    expect(request()->user()->can('view', $review))->toBeTrue();
    withSession($passwordOnly, 'GET', '/auth/me');
    expect(request()->user()->can('view', $review))->toBeFalse();
});

it('shows an admin’s extra fields only after the second step', function (Closure $resource, string $field): void {
    ['token' => $confirmed] = turnOnTwoFactor($this->admin);
    $passwordOnly = signInToken($this->admin);
    $made = $resource();
    $fields = function (string $token) use ($made): array {
        withSession($token, 'GET', '/auth/me')->assertOk();

        return $made->resolve(request());
    };

    expect($fields($confirmed))->toHaveKey($field)->and($fields($passwordOnly))->not->toHaveKey($field);
})->with([
    'report' => [fn () => new ReportResource(Report::factory()->create()), 'resolution_notes'],
    'review' => [fn () => new ReviewResource(Review::factory()->create()), 'is_visible'],
    'identity' => [fn () => new IdentityVerificationResource(IdentityVerification::factory()->pending()->create(['user_id' => User::factory()->withRole('agent')])->load('user')), 'agent_details'],
]);

it('shows the listings of every country only after the second step', function (): void {
    [$own, $other] = [Country::firstWhere('iso_code', 'CM'), Country::firstWhere('iso_code', 'TD')];
    $this->admin->profile->update(['country_id' => $own->id]);
    MarketActivity::factory()->active()->create(['country_id' => $own->id]);
    MarketActivity::factory()->active()->count(2)->create(['country_id' => $other->id]);
    ['token' => $confirmed] = turnOnTwoFactor($this->admin);

    withSession($confirmed, 'GET', '/listings')->assertOk()->assertJsonCount(3, 'data');
    withSession(signInToken($this->admin), 'GET', '/listings')->assertOk()->assertJsonCount(1, 'data');
});

it('locks the account before it reads the codes, so two requests can’t share one', function (): void {
    ['secret' => $secret] = turnOnTwoFactor($this->admin);
    $token = signInToken($this->admin);
    DB::enableQueryLog();
    withSession($token, 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret)])->assertNoContent();

    $queries = array_column(DB::getQueryLog(), 'query');
    $lock = array_find_key($queries, fn (string $sql): bool => str_contains($sql, '"users"') && str_ends_with($sql, 'for update'));
    $read = array_find_key($queries, fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from "two_factor_credentials"'));
    expect($lock)->toBeInt()->and($read)->toBeGreaterThan($lock);
});

it('keeps codes out of the trace of a failure', function (string $field): void {
    $ignored = ini_set('zend.exception_ignore_args', '0');
    ['codes' => $codes, 'secret' => $secret] = turnOnTwoFactor($this->admin);
    $token = signInToken($this->admin);
    $given = $field === 'code' ? codeAt($secret) : $codes[0];
    $class = $field === 'code' ? TwoFactorCredential::class : AuditLog::class;
    $class::saving(fn () => throw new RuntimeException('forced'));

    $trace = withSession($token, 'POST', '/auth/two-factor/challenge', [$field => $given])->assertServerError()->exceptions->last()->getTraceAsString();
    ini_set('zend.exception_ignore_args', (string) $ignored);

    $ours = implode("\n", array_filter(explode("\n", $trace), fn (string $line): bool => ! str_contains($line, 'Foundation/Testing/')));
    expect($ours)->toContain('TwoFactorService->challenge')->not->toContain($given);
})->with(['code', 'recovery_code']);

it('still gives the recovery codes when the email can’t be sent', function (): void {
    $token = signInToken($this->admin);
    $secret = withSession($token, 'POST', '/auth/two-factor')->json('data.secret');
    $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andThrow(new RuntimeException('queue down'));

    withSession($token, 'POST', '/auth/two-factor/confirm', ['code' => codeAt($secret)])->assertOk()->assertJsonCount(8, 'data.recovery_codes');
});

it('accepts a form that sends the other field empty, and refuses two empty ones', function (): void {
    ['secret' => $secret, 'codes' => $codes] = turnOnTwoFactor($this->admin);

    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret), 'recovery_code' => ''])->assertNoContent();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => null, 'recovery_code' => $codes[0]])->assertNoContent();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => '', 'recovery_code' => ''])->assertUnprocessable();
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', ['code' => codeAt($secret, 1), 'recovery_code' => $codes[1]])->assertUnprocessable();
});

it('survives a planned key change, and stays closed with a clear answer after a lost key', function (): void {
    ['secret' => $secret, 'codes' => $codes] = turnOnTwoFactor($this->admin);
    [$old, $new] = [config('app.key'), 'base64:'.base64_encode(random_bytes(32))];
    $change = function (array $previous) use ($new): void {
        config(['app.key' => $new, 'app.previous_keys' => $previous]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        Model::encryptUsing(app('encrypter'));
    };
    $challenge = fn (array $body) => withSession(signInToken($this->admin), 'POST', '/auth/two-factor/challenge', $body);

    $change([$old]);
    $challenge(['recovery_code' => $codes[0]])->assertNoContent();
    $challenge(['code' => codeAt($secret)])->assertNoContent();

    TwoFactorCredential::query()->update(['secret' => 'made with another key']);
    $challenge(['code' => codeAt($secret, 1)])->assertUnprocessable()->assertJsonPath('code', 'TWO_FACTOR_RESET_NEEDED');
    TwoFactorCredential::query()->update(['confirmed_at' => null]);
    withSession(signInToken($this->admin), 'POST', '/auth/two-factor')->assertCreated();
    Model::encryptUsing(null);
});
