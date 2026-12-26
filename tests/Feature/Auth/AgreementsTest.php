<?php

declare(strict_types=1);

use App\Models\Agreement;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\OAuthStateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
});

it('keeps the history when someone takes an agreement back', function () {
    $user = User::factory()->create();
    recordAgreements($user, currentAgreements());

    $this->actingAs($user)->deleteJson('/api/v1/auth/agreements/privacy')->assertOk()->assertJsonPath('data.needed', ['privacy']);
    $this->getJson('/api/v1/saved-listings')->assertForbidden();

    expect(Agreement::where('document', 'privacy')->orderBy('id')->get()
        ->map(fn (Agreement $agreement): array => [$agreement->version, $agreement->action->value])->all())
        ->toBe([['privacy-5', 'given'], ['privacy-5', 'withdrawn']]);
});

it('records nothing when there is no agreement to take back', function () {
    $this->actingAs(User::factory()->create())->deleteJson('/api/v1/auth/agreements/terms')->assertOk();
    $this->deleteJson('/api/v1/auth/agreements/adult')->assertNotFound();

    expect(Agreement::count())->toBe(0);
});

it('never changes a recorded agreement', function () {
    $user = User::factory()->create();
    recordAgreements($user, ['terms' => 'terms-1']);

    expect(fn () => Agreement::sole()->update(['version' => 'terms-2']))->toThrow(LogicException::class)
        ->and(Agreement::sole()->version)->toBe('terms-1');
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
