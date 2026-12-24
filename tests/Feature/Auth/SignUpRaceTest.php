<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function raceTheNextSignUp(Closure $collide): void
{
    $raced = false;

    User::creating(function (User $user) use (&$raced, $collide): void {
        if ($raced) {
            return;
        }

        $raced = true;
        DB::table('users')->insert(['uuid' => (string) Str::uuid(), 'first_name' => 'Rival', 'last_name' => 'Request',
            'email' => $user->email, 'created_at' => now(), 'updated_at' => now(), ...$collide($user)]);
    });
}

it('answers the losing side of a simultaneous sign-up with "address already used", not a server error', function (string $path, array $extra): void {
    raceTheNextSignUp(fn (User $user): array => []);

    $this->postJson("/api/v1/auth/{$path}", [...registrationFor('aicha@mail.com'), ...$extra])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Cette adresse e-mail est déjà utilisée.');
})->with([
    'renter' => ['register', []],
    'agent' => ['register/agent', ['agency_name' => 'Élégance Immobilier', 'zone_proposals' => ['Akwa']]],
]);

it('still reports any other unique violation as the error it is', function (): void {
    raceTheNextSignUp(function (User $user): array {
        $user->uuid = (string) Str::uuid();

        return ['uuid' => $user->uuid, 'email' => 'someone.else@mail.com'];
    });

    $response = $this->postJson('/api/v1/auth/register', registrationFor('aicha@mail.com'));

    expect($response->exception)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($response->exception->getMessage())->toContain('users_uuid_unique');
    $response->assertServerError();
});
