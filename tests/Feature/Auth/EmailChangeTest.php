<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangeRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function changeLink(string $route, User $user, ?string $hash = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute(
        $route,
        now()->addMinutes($minutes),
        ['id' => $user->getKey(), 'hash' => $hash ?? sha1((string) $user->pending_email)],
    );
}

function requestChange(User $user, string $newEmail = 'new@example.test'): void
{
    test()->actingAs($user)
        ->postJson('/api/v1/auth/email/change', [
            'email' => $newEmail,
            'password' => 'password',
        ])
        ->assertStatus(202);
}

// --- Requesting ---

it('stages the new address without moving the login identity', function () {
    Notification::fake();
    $user = User::factory()->create();

    requestChange($user);

    $user->refresh();
    expect($user->pending_email)->toBe('new@example.test')
        ->and($user->email)->not->toBe('new@example.test');
});

it('sends the confirmation to the new address and a warning to the old one', function () {
    Notification::fake();
    $user = User::factory()->create();

    requestChange($user);

    Notification::assertSentOnDemand(ConfirmEmailChangeNotification::class);
    Notification::assertSentTo($user, EmailChangeRequestedNotification::class);
});

it('requires the current password', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/change', ['email' => 'new@example.test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($user->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

it('rejects a wrong password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/change', [
            'email' => 'new@example.test',
            'password' => 'not-the-password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

it('rejects an address another account already uses', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/auth/email/change', [
            'email' => 'taken@example.test',
            'password' => 'password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('refuses social-only accounts, which have no password to re-authenticate with', function () {
    $user = User::factory()->social()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/change', ['email' => 'new@example.test'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'EMAIL_CHANGE_REQUIRES_PASSWORD');
});

it('lets an unverified account correct a mistyped address', function () {
    // Otherwise a typo at registration is unrecoverable: they can never confirm
    // the address they cannot read, and every other route is gated.
    Notification::fake();
    $user = User::factory()->emailUnverified()->create();

    requestChange($user);

    expect($user->fresh()->pending_email)->toBe('new@example.test');
});

// --- Confirming ---

it('moves the address once the new mailbox proves itself', function () {
    Notification::fake();
    $user = User::factory()->emailUnverified()->create();
    requestChange($user);
    $user->refresh();

    $this->get(changeLink('api.v1.auth.email.change.confirm', $user))
        ->assertRedirectContains('/email-modifie?status=success');

    $user->refresh();
    expect($user->email)->toBe('new@example.test')
        ->and($user->pending_email)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue();
});

it('rejects a tampered or expired confirmation link', function () {
    Notification::fake();
    $user = User::factory()->create();
    requestChange($user);
    $user->refresh();

    $this->get(changeLink('api.v1.auth.email.change.confirm', $user).'x')
        ->assertRedirectContains('/email-modifie?status=invalid');

    $url = changeLink('api.v1.auth.email.change.confirm', $user);
    $this->travel(61)->minutes();
    $this->get($url)->assertRedirectContains('/email-modifie?status=invalid');

    expect($user->fresh()->pending_email)->toBe('new@example.test');
});

it('reports the address as unavailable if someone else claimed it first', function () {
    Notification::fake();
    $user = User::factory()->create();
    requestChange($user);
    $user->refresh();

    $link = changeLink('api.v1.auth.email.change.confirm', $user);
    User::factory()->create(['email' => 'new@example.test']);

    $this->get($link)->assertRedirectContains('/email-modifie?status=unavailable');

    expect($user->fresh()->email)->not->toBe('new@example.test');
});

// --- Cancelling ---

it('lets the current address cancel the change', function () {
    Notification::fake();
    $user = User::factory()->create();
    $originalEmail = $user->email;
    requestChange($user);
    $user->refresh();

    $this->get(changeLink('api.v1.auth.email.change.cancel', $user))
        ->assertRedirectContains('/email-modifie?status=cancelled');

    $user->refresh();
    expect($user->pending_email)->toBeNull()
        ->and($user->email)->toBe($originalEmail);
});

it('kills the confirmation link once the change is cancelled', function () {
    // The hash covers the pending address, so cancelling invalidates any link
    // already in flight — no revocation list to maintain.
    Notification::fake();
    $user = User::factory()->create();
    requestChange($user);
    $user->refresh();

    $confirmLink = changeLink('api.v1.auth.email.change.confirm', $user);
    $this->get(changeLink('api.v1.auth.email.change.cancel', $user))->assertRedirectContains('/email-modifie?status=cancelled');

    $this->get($confirmLink)->assertRedirectContains('/email-modifie?status=invalid');

    expect($user->fresh()->email)->not->toBe('new@example.test');
});
