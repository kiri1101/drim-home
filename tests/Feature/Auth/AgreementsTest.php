<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAgreements;
use App\Models\Agreement;
use App\Models\IdentityVerification;
use App\Models\Role;
use App\Models\User;
use App\Services\Agreement\AgreementService;
use App\Services\Auth\OAuthStateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    config([
        'agreements.required' => true,
        'agreements.versions.terms' => 'terms-2',
        'agreements.versions.privacy' => 'privacy-5',
        'agreements.versions.identity' => 'identity-3',
        'agreements.versions.adult' => '18',
    ]);
});

function currentAgreements(array $changes = []): array
{
    return [...['terms' => 'terms-2', 'privacy' => 'privacy-5', 'adult' => '18'], ...$changes];
}

function signUpAgreeingTo(string $path, array $agreements): array
{
    return [
        'first_name' => 'Awa',
        'last_name' => 'Test',
        'email' => 'awa@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'country_iso_code' => 'CM',
        ...($path === '/api/v1/auth/register/agent' ? [
            'phone' => '677000000',
            'phone_code' => '+237',
            'agency_name' => 'Awa Immo',
            'zone_proposals' => ['Bonapriso'],
        ] : []),
        ...($agreements === [] ? [] : ['agreements' => $agreements]),
    ];
}

function recordAgreements(User $user, array $agreements): void
{
    foreach ($agreements as $document => $version) {
        Agreement::factory()->for($user)->create(['document' => $document, 'version' => $version]);
    }
}

function googleSendsBack(string $id, string $email): string
{
    $socialUser = Mockery::mock(SocialiteUser::class);
    $socialUser->shouldReceive('getId')->andReturn($id);
    $socialUser->shouldReceive('getEmail')->andReturn($email);
    $socialUser->shouldReceive('getName')->andReturn('Awa Test');

    $driver = Mockery::mock();
    $driver->shouldReceive('stateless', 'with')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($socialUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    return app(OAuthStateService::class)->issue()['state'];
}

dataset('sign-up routes', ['/api/v1/auth/register', '/api/v1/auth/register/agent']);

it('refuses a sign-up that misses one agreement or carries an old version', function (string $path, string $document, ?string $version) {
    $agreements = currentAgreements([$document => $version]);

    $this->postJson($path, signUpAgreeingTo($path, array_filter($agreements)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors("agreements.{$document}");

    expect(User::count())->toBe(0)->and(Agreement::count())->toBe(0);
})->with('sign-up routes')->with([
    'no terms' => ['terms', null],
    'no privacy policy' => ['privacy', null],
    'not an adult' => ['adult', null],
    'old terms' => ['terms', 'terms-1'],
    'old privacy policy' => ['privacy', 'privacy-4'],
]);

it('refuses a sign-up with no agreements at all', function (string $path) {
    $this->postJson($path, signUpAgreeingTo($path, []))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['agreements.terms', 'agreements.privacy', 'agreements.adult']);

    expect(User::count())->toBe(0);
})->with('sign-up routes');

it('records each agreement with its version at sign-up', function (string $path) {
    $this->postJson($path, signUpAgreeingTo($path, currentAgreements()))
        ->assertCreated()
        ->assertJsonPath('data.agreements_needed', []);

    $user = User::sole();

    expect(Agreement::where('user_id', $user->id)->orderBy('document')->get()
        ->map(fn (Agreement $agreement): array => [$agreement->document->value, $agreement->version, $agreement->action->value])->all())
        ->toBe([['adult', '18', 'given'], ['privacy', 'privacy-5', 'given'], ['terms', 'terms-2', 'given']]);
})->with('sign-up routes');

it('lets people sign up without agreements while the rule is switched off', function (string $path) {
    config(['agreements.required' => false]);

    $this->postJson($path, signUpAgreeingTo($path, []))->assertCreated();

    expect(User::count())->toBe(1)->and(Agreement::count())->toBe(0);
})->with('sign-up routes');

it('creates no account from Google without the agreements', function () {
    $state = googleSendsBack('google-1', 'awa@example.com');

    $this->postJson('/api/v1/auth/social/google/callback', ['code' => 'c', 'state' => $state, 'agreements' => ['terms' => 'terms-2']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'AGREEMENTS_REQUIRED')
        ->assertJsonPath('meta.documents', ['privacy', 'adult']);

    expect(User::count())->toBe(0)->and(Agreement::count())->toBe(0);
});

it('records the agreements of a new account from Google', function () {
    $state = googleSendsBack('google-1', 'awa@example.com');

    $this->postJson('/api/v1/auth/social/google/callback', ['code' => 'c', 'state' => $state, 'agreements' => currentAgreements()])
        ->assertCreated()
        ->assertJsonPath('data.agreements_needed', []);

    expect(Agreement::where('user_id', User::sole()->id)->count())->toBe(3);
});

it('still signs in an existing Google account that has not agreed yet', function () {
    User::factory()->create(['email' => 'awa@example.com', 'social_provider' => 'google', 'social_provider_id' => 'google-1']);
    $state = googleSendsBack('google-1', 'awa@example.com');

    $this->postJson('/api/v1/auth/social/google/callback', ['code' => 'c', 'state' => $state])
        ->assertOk()
        ->assertJsonPath('data.agreements_needed', ['terms', 'privacy', 'adult']);
});

it('records the agreements an existing Google account sends, without asking again', function () {
    $user = User::factory()->create(['email' => 'awa@example.com', 'social_provider' => 'google', 'social_provider_id' => 'google-1']);
    $state = googleSendsBack('google-1', 'awa@example.com');

    $this->postJson('/api/v1/auth/social/google/callback', ['code' => 'c', 'state' => $state, 'agreements' => currentAgreements()])
        ->assertOk()
        ->assertJsonPath('data.agreements_needed', []);

    expect(Agreement::where('user_id', $user->id)->count())->toBe(3);
});

it('covers every signed-in route except the ones people need before agreeing', function () {
    $router = app('router');

    $signedIn = collect($router->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => in_array(Authenticate::class.':sanctum', $router->gatherRouteMiddleware($route), true));

    $open = $signedIn
        ->reject(fn (Route $route): bool => in_array(EnsureAgreements::class, $router->gatherRouteMiddleware($route), true))
        ->map(fn (Route $route): string => $route->methods()[0].' '.$route->uri())
        ->sort()->values()->all();

    expect($signedIn->map(fn (Route $route): string => $route->uri()))->toContain('api/v1/broadcasting/auth', 'api/v1/conversations')
        ->and($open)->toBe([
            'DELETE api/v1/auth/agreements/{document}',
            'DELETE api/v1/auth/sessions/{id}',
            'GET api/user',
            'GET api/v1/auth/agreements',
            'GET api/v1/auth/me',
            'GET api/v1/auth/sessions',
            'POST api/v1/auth/agreements',
            'POST api/v1/auth/email/change',
            'POST api/v1/auth/email/resend',
            'POST api/v1/auth/logout',
            'POST api/v1/auth/logout-everywhere',
        ]);
});

it('stops an existing account until it agrees to the current versions', function () {
    $user = User::factory()->create();
    recordAgreements($user, currentAgreements(['terms' => 'terms-1']));

    $this->actingAs($user)->getJson('/api/v1/saved-listings')
        ->assertForbidden()
        ->assertJsonPath('code', 'AGREEMENTS_REQUIRED')
        ->assertJsonPath('meta.documents', ['terms']);

    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_needed', ['terms']);

    $this->postJson('/api/v1/auth/agreements', ['agreements' => ['terms' => 'terms-1']])->assertUnprocessable();
    $this->getJson('/api/v1/saved-listings')->assertForbidden();

    $this->postJson('/api/v1/auth/agreements', ['agreements' => ['terms' => 'terms-2']])
        ->assertOk()
        ->assertJsonPath('data.needed', []);
    $this->getJson('/api/v1/saved-listings')->assertOk();
});

it('leaves everyone alone while the rule is switched off', function () {
    config(['agreements.required' => false]);

    $this->actingAs(User::factory()->create())->getJson('/api/v1/saved-listings')->assertOk();
});

it('does not count what another person agreed to', function () {
    recordAgreements(User::factory()->create(), currentAgreements());

    $this->actingAs(User::factory()->create())->getJson('/api/v1/saved-listings')->assertForbidden();
});

it('lets staff work without the public agreements', function () {
    $admin = User::factory()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->sole());

    $this->actingAs($admin)->getJson('/api/v1/auth/two-factor')->assertOk();
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_needed', []);
});

it('keeps the history when someone takes an agreement back', function () {
    $user = User::factory()->create();
    recordAgreements($user, currentAgreements());

    $this->actingAs($user)->deleteJson('/api/v1/auth/agreements/privacy')->assertOk()->assertJsonPath('data.needed', ['privacy']);
    $this->getJson('/api/v1/saved-listings')->assertForbidden();

    expect(Agreement::where('document', 'privacy')->orderBy('id')->get()
        ->map(fn (Agreement $agreement): array => [$agreement->version, $agreement->action->value])->all())
        ->toBe([['privacy-5', 'given'], ['privacy-5', 'withdrawn']]);

    $this->postJson('/api/v1/auth/agreements', ['agreements' => ['privacy' => 'privacy-5']])
        ->assertOk()
        ->assertJsonPath('data.needed', []);
    $this->getJson('/api/v1/saved-listings')->assertOk();
});

it('records nothing when there is no agreement to take back', function () {
    $this->actingAs(User::factory()->create())->deleteJson('/api/v1/auth/agreements/terms')->assertOk();
    $this->deleteJson('/api/v1/auth/agreements/adult')->assertNotFound();

    expect(Agreement::count())->toBe(0);
});

it('never changes or deletes a recorded agreement', function () {
    $user = User::factory()->create();
    recordAgreements($user, ['terms' => 'terms-1']);

    expect(fn () => Agreement::sole()->update(['version' => 'terms-2']))->toThrow(LogicException::class)
        ->and(fn () => Agreement::sole()->delete())->toThrow(LogicException::class)
        ->and(Agreement::sole()->version)->toBe('terms-1');
});

it('records an agreement once when two requests arrive together', function () {
    $user = User::factory()->create();
    $waited = false;

    DB::listen(function (QueryExecuted $query) use ($user, &$waited): void {
        if (! $waited && str_contains($query->sql, 'from "users"') && str_contains($query->sql, 'for update')) {
            $waited = true;
            recordAgreements($user, ['terms' => 'terms-2']);
        }
    });

    app(AgreementService::class)->record($user, ['terms' => 'terms-2']);

    expect($waited)->toBeTrue()->and(Agreement::count())->toBe(1);
});

it('keeps recorded agreements safe from direct queries, until the account goes', function () {
    $user = User::factory()->create();
    recordAgreements($user, ['terms' => 'terms-1']);

    expect(fn () => DB::transaction(fn () => Agreement::query()->update(['version' => 'terms-2'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => Agreement::query()->delete()))->toThrow(QueryException::class)
        ->and(Agreement::sole()->version)->toBe('terms-1');

    DB::table('users')->where('id', $user->id)->delete();

    expect(Agreement::count())->toBe(0);
});

it('lets someone who has not agreed correct an unconfirmed address only', function () {
    Notification::fake();
    $confirmed = User::factory()->create(['password' => 'password123']);
    $unconfirmed = User::factory()->unverified()->create(['password' => 'password123']);

    $this->actingAs($confirmed)->postJson('/api/v1/auth/email/change', ['email' => 'new@example.com', 'password' => 'password123'])
        ->assertForbidden()
        ->assertJsonPath('code', 'AGREEMENTS_REQUIRED');
    $this->actingAs($unconfirmed)->postJson('/api/v1/auth/email/change', ['email' => 'right@example.com', 'password' => 'password123'])
        ->assertAccepted();

    expect($confirmed->fresh()->pending_email)->toBeNull()
        ->and($unconfirmed->fresh()->pending_email)->toBe('right@example.com');
});

it('keeps no identity agreement when the documents are refused', function () {
    Storage::fake(config('verification.disk'));
    $user = User::factory()->create();
    recordAgreements($user, currentAgreements());
    IdentityVerification::creating(fn () => throw new RuntimeException('database down'));

    $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'passport',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('passport.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
        'identity_agreement' => 'identity-3',
    ])->assertServerError();

    expect(Agreement::where('document', 'identity')->count())->toBe(0)
        ->and(Storage::disk(config('verification.disk'))->allFiles())->toBe([]);
});

it('erases the identity photos and withdraws a waiting request when the agreement is taken back', function () {
    Storage::fake(config('verification.disk'));
    $disk = Storage::disk(config('verification.disk'));
    $user = User::factory()->create();
    $approved = IdentityVerification::factory()->approved()->create(['user_id' => $user->id, 'selfie_path' => 'verifications/a.jpg']);
    $waiting = IdentityVerification::factory()->pending()->create(['user_id' => $user->id, 'selfie_path' => 'verifications/b.jpg']);
    $other = IdentityVerification::factory()->pending()->create(['selfie_path' => 'verifications/c.jpg']);
    collect(['a', 'b', 'c'])->each(fn (string $name) => $disk->put("verifications/{$name}.jpg", 'photo'));
    recordAgreements($user, currentAgreements(['identity' => 'identity-3']));

    $this->actingAs($user)->deleteJson('/api/v1/auth/agreements/identity')->assertOk();

    expect($disk->allFiles())->toBe(['verifications/c.jpg'])
        ->and($approved->fresh()->status->value)->toBe('approved')
        ->and($approved->fresh()->selfie_path)->toBeNull()
        ->and($waiting->fresh()->trashed())->toBeTrue()
        ->and($waiting->auditLogs()->sole()->action->value)->toBe('withdrawn')
        ->and($other->fresh()->selfie_path)->not->toBeNull();
});

it('takes identity documents only with their own agreement', function (?string $version, bool $accepted) {
    Storage::fake(config('verification.disk'));
    $user = User::factory()->create();
    recordAgreements($user, currentAgreements());

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'passport',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('passport.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
        ...($version === null ? [] : ['identity_agreement' => $version]),
    ]);

    $accepted
        ? $response->assertCreated()
        : $response->assertUnprocessable()->assertJsonValidationErrors('identity_agreement');

    expect(Storage::disk(config('verification.disk'))->allFiles())->toHaveCount($accepted ? 2 : 0)
        ->and(Agreement::where('user_id', $user->id)->where('document', 'identity')->pluck('version')->all())
        ->toBe($accepted ? ['identity-3'] : []);
})->with([
    'none' => [null, false],
    'old version' => ['identity-2', false],
    'current version' => ['identity-3', true],
]);
