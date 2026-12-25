<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\Profile\ProfileService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

const NAME_LOCKED = 'Votre identité est vérifiée : votre nom ne peut plus être modifié.';

function namedUser(UserRole $role = UserRole::Renter): User
{
    return User::factory()->phoneVerified()->withRole($role->value)->create([
        'first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'phone' => '677000001', 'phone_code' => '+237',
    ]);
}

function namedVerifiedAgent(): User
{
    $agent = namedUser(UserRole::Agent);
    IdentityVerification::factory()->approved()->for($agent)->create();

    return $agent;
}

it('changes the names and the phone, and nothing that was not sent', function () {
    $user = namedUser();

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['first_name' => 'Aminata', 'phone' => '699000002', 'bio' => 'Bonjour'])
        ->assertOk()
        ->assertJsonPath('data.bio', 'Bonjour');

    expect($user->fresh())
        ->first_name->toBe('Aminata')
        ->last_name->toBe('Mbarga')
        ->phone->toBe('699000002')
        ->phone_code->toBe('+237');
});

it('refuses a verified agent\'s new name, and saves nothing else from the request', function (string $field) {
    $agent = namedVerifiedAgent();

    $this->actingAs($agent)
        ->patchJson('/api/v1/profile', [$field => 'Autre', 'phone' => '699000002', 'bio' => 'Bonjour'])
        ->assertUnprocessable()
        ->assertJsonPath('errors', [$field => [NAME_LOCKED]]);

    expect($agent->fresh())
        ->first_name->toBe('Aïcha')
        ->last_name->toBe('Mbarga')
        ->phone->toBe('677000001')
        ->and($agent->profile->fresh()->bio)->toBeNull();
})->with(['first_name', 'last_name']);

it('lets a verified agent change the phone while sending the same names', function () {
    $agent = namedVerifiedAgent();

    $this->actingAs($agent)
        ->patchJson('/api/v1/profile', ['first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'phone' => '699000002'])
        ->assertOk();

    expect($agent->fresh()->phone)->toBe('699000002');
});

it('refuses an agent\'s new name while their documents are under review', function () {
    $agent = namedUser(UserRole::Agent);
    IdentityVerification::factory()->rejected()->for($agent)->create();
    IdentityVerification::factory()->pending()->for($agent)->create();

    $this->actingAs($agent)
        ->patchJson('/api/v1/profile', ['first_name' => 'Autre'])
        ->assertUnprocessable()
        ->assertJsonPath('errors', ['first_name' => ['Vos documents sont en cours de vérification : votre nom ne peut pas être modifié pour l’instant.']]);

    expect($agent->fresh()->first_name)->toBe('Aïcha');
});

it('lets an agent with nothing under review or approved correct their name', function (bool $rejected) {
    $agent = namedUser(UserRole::Agent);
    if ($rejected) {
        IdentityVerification::factory()->rejected()->for($agent)->create();
    }

    $this->actingAs($agent)->patchJson('/api/v1/profile', ['last_name' => 'Mbargá'])->assertOk();

    expect($agent->fresh()->last_name)->toBe('Mbargá');
})->with(['documents rejected' => true, 'no documents sent' => false]);

it('lets a verified renter correct their name', function () {
    $renter = namedUser();
    IdentityVerification::factory()->approved()->for($renter)->create();

    $this->actingAs($renter)->patchJson('/api/v1/profile', ['last_name' => 'Mbargá'])->assertOk();

    expect($renter->fresh()->last_name)->toBe('Mbargá');
});

it('asks for the phone to be verified again when the number changes', function (array $payload) {
    $user = namedUser();
    expect($user->phone_verified_at)->not->toBeNull();

    $this->actingAs($user)->patchJson('/api/v1/profile', $payload)->assertOk();

    expect($user->fresh()->phone_verified_at)->toBeNull();
})->with([
    'another number' => [['phone' => '699000002']],
    'another country code' => [['phone_code' => '+235']],
    'no number' => [['phone' => null]],
]);

it('keeps the phone verified when the number stays the same', function (array $payload) {
    $user = namedUser();

    $this->actingAs($user)->patchJson('/api/v1/profile', $payload)->assertOk();

    expect($user->fresh()->phone_verified_at)->not->toBeNull();
})->with([
    'same number sent again' => [['phone' => '677000001', 'phone_code' => '+237']],
    'only the name' => [['first_name' => 'Aminata']],
]);

it('never lets the request mark a phone as verified or change the sign-in address', function () {
    $user = User::factory()->create(['phone' => '677000001', 'phone_verified_at' => null]);

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['phone' => '699000002', 'phone_verified_at' => now()->toISOString(), 'email' => 'autre@example.test'])
        ->assertOk();

    expect($user->fresh())
        ->phone->toBe('699000002')
        ->phone_verified_at->toBeNull()
        ->email->toBe($user->email);
});

it('saves only the names and the phone on the account, whatever it is given', function () {
    $user = namedUser();
    $email = $user->email;

    app(ProfileService::class)->update($user, ['first_name' => 'Aminata', 'email' => 'autre@example.test', 'password' => 'autre-secret']);

    expect($user->fresh())
        ->first_name->toBe('Aminata')
        ->email->toBe($email)
        ->and(Hash::check('autre-secret', $user->fresh()->password))->toBeFalse();
});

it('applies the sign-up rules', function (array $payload, string $field) {
    $this->actingAs(namedUser())
        ->patchJson('/api/v1/profile', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field);
})->with([
    'empty first name' => [['first_name' => ''], 'first_name'],
    'empty last name' => [['last_name' => null], 'last_name'],
    'long first name' => [['first_name' => str_repeat('a', 256)], 'first_name'],
    'long last name' => [['last_name' => str_repeat('a', 256)], 'last_name'],
    'list as a name' => [['first_name' => ['Aïcha']], 'first_name'],
    'long phone' => [['phone' => str_repeat('6', 21)], 'phone'],
    'long country code' => [['phone_code' => str_repeat('2', 11)], 'phone_code'],
]);
