<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * Build the link the notification would send, without going through mail.
 */
function verificationUrlFor(User $user, ?string $hash = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute(
        'api.v1.auth.email.verify',
        now()->addMinutes($minutes),
        ['id' => $user->getKey(), 'hash' => $hash ?? sha1($user->email)],
    );
}

// --- Sending ---

it('sends a verification link when an account is registered', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    Notification::assertSentTo(
        User::where('email', 'ada@example.com')->firstOrFail(),
        VerifyEmailNotification::class,
    );
});

it('does not ask social accounts to confirm an address the provider already proved', function () {
    $user = User::factory()->social()->create();

    expect($user->hasVerifiedEmail())->toBeTrue();
});

// --- The gate ---

it('blocks the platform until the address is confirmed', function () {
    $user = User::factory()->emailUnverified()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/profile')
        ->assertForbidden()
        ->assertJsonPath('code', 'EMAIL_VERIFICATION_REQUIRED');
});

it('still lets an unverified account identify itself and resend the link', function () {
    Notification::fake();
    $user = User::factory()->emailUnverified()->create();

    $this->actingAs($user)->getJson('/api/v1/auth/me')->assertOk();
    $this->actingAs($user)->postJson('/api/v1/auth/email/resend')->assertStatus(202);

    Notification::assertSentTo($user, VerifyEmailNotification::class);
});

it('still lets an unverified account log out', function () {
    // A real token rather than actingAs(): logout revokes the current access
    // token, and actingAs() supplies a TransientToken with nothing to delete.
    $user = User::factory()->emailUnverified()->create();
    $token = $user->createToken('Test Device')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();
});

it('lets a confirmed account through the gate', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/profile')
        ->assertOk();
});

// --- Confirming ---

it('confirms the address from a valid signed link', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->emailUnverified()->create();

    $this->get(verificationUrlFor($user))
        ->assertRedirectContains('/email-confirme?status=success');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});

it('rejects a tampered signature', function () {
    $user = User::factory()->emailUnverified()->create();

    $this->get(verificationUrlFor($user).'x')
        ->assertRedirectContains('/email-confirme?status=invalid');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects an expired link', function () {
    $user = User::factory()->emailUnverified()->create();
    $url = verificationUrlFor($user);

    $this->travel(61)->minutes();

    $this->get($url)->assertRedirectContains('/email-confirme?status=invalid');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects a link issued for a different address', function () {
    // The hash binds the link to the address it was sent to, so a link generated
    // before an address change cannot confirm the new one.
    $user = User::factory()->emailUnverified()->create();

    $this->get(verificationUrlFor($user, hash: sha1('someone-else@example.com')))
        ->assertRedirectContains('/email-confirme?status=invalid');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('is idempotent when the address is already confirmed', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->create();

    $this->get(verificationUrlFor($user))
        ->assertRedirectContains('/email-confirme?status=already-verified');

    Event::assertNotDispatched(Verified::class);
});

it('does not resend to an already confirmed address', function () {
    Notification::fake();

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/auth/email/resend')
        ->assertOk();

    Notification::assertNothingSent();
});
