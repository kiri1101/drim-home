<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/*
 * #225: PostgreSQL compares text case-sensitively and phone keyboards capitalise
 * the first letter of a field. An address must match whatever its case.
 */

function registrationFor(string $email): array
{
    return ['first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'email' => $email,
        'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
}

function insertRawUser(string $email): void
{
    DB::table('users')->insert(['uuid' => (string) Str::uuid(), 'first_name' => 'A', 'last_name' => 'B',
        'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
}

function lowercaseEmailsMigration(): object
{
    return require database_path('migrations/2026_10_20_000001_lowercase_user_emails.php');
}

it('stores the address trimmed and lowercased, and signs in whatever its case', function (): void {
    $this->postJson('/api/v1/auth/register', registrationFor(' Aicha.Mbarga@Mail.com '))->assertCreated();

    expect(User::query()->value('email'))->toBe('aicha.mbarga@mail.com');

    $this->postJson('/api/v1/auth/login', ['email' => 'AICHA.mbarga@MAIL.com', 'password' => 'Password123!'])->assertOk();
});

it('refuses a second account for the same inbox in another case', function (): void {
    $this->postJson('/api/v1/auth/register', registrationFor('aicha@mail.com'))->assertCreated();

    $this->postJson('/api/v1/auth/register', registrationFor('Aicha@Mail.com'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('sends the reset link whatever the case of the address', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email' => 'aicha@mail.com']);

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'Aicha@Mail.com'])->assertOk();

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('lowercases the address an email change asks for', function (): void {
    $user = User::factory()->create(['password' => 'Password123!']);

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/email/change', ['email' => 'New.Address@Mail.com', 'password' => 'Password123!'])
        ->assertSuccessful();

    expect($user->fresh()->pending_email)->toBe('new.address@mail.com');
});

it('lowercases the addresses already stored', function (): void {
    insertRawUser('Upper@Mail.com');

    lowercaseEmailsMigration()->up();

    expect(DB::table('users')->value('email'))->toBe('upper@mail.com');
});

it('changes nothing and says why when two stored addresses differ only by case', function (): void {
    insertRawUser('twin@mail.com');
    insertRawUser('Twin@Mail.com');

    expect(fn () => lowercaseEmailsMigration()->up())->toThrow(RuntimeException::class, 'twin@mail.com');

    expect(DB::table('users')->pluck('email')->sort()->values()->all())->toBe(['Twin@Mail.com', 'twin@mail.com']);
});
