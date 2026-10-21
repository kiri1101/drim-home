<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/*
 * Two sign-ups for one address at the same moment (a double click, a retry,
 * two tabs) both pass `unique:users,email`; then one inserts first, and the
 * other hits users_email_unique. That second one must read as "address
 * already used" (422), not a server error (500).
 *
 * The race is recreated deterministically: just before a request's own
 * insert, a competing row lands, as a simultaneous request's would.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/** Lands a competing user just before the next User insert, with whatever $collide decides. */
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
    // Same uuid, different address: a real bug, never "address already used".
    // The uuid is chosen here and given to both rows, because this listener runs
    // before HasUuid fills one (HasUuid keeps a uuid that is already set).
    raceTheNextSignUp(function (User $user): array {
        $user->uuid = (string) Str::uuid();

        return ['uuid' => $user->uuid, 'email' => 'someone.else@mail.com'];
    });

    $response = $this->postJson('/api/v1/auth/register', registrationFor('aicha@mail.com'));

    expect($response->exception)->toBeInstanceOf(UniqueConstraintViolationException::class)
        ->and($response->exception->getMessage())->toContain('users_uuid_unique');
    $response->assertServerError();
});
