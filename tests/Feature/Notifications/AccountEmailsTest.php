<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangeRequestedNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;

uses(RefreshDatabase::class);

/*
 * The five account emails in French, linking to French client paths (#223).
 * They are the first messages a new renter or agent receives: an English one
 * reads as spam or phishing, and an agent who can't read the reset email is
 * locked out.
 *
 * English is detected by whole words, case-sensitively: "Confirmez" must not
 * count as "Confirm", and the change link's path contains "confirm" in
 * lowercase.
 */

/** The kinds are strings, not closures: Pest calls closures it finds in a dataset. */
function accountEmail(string $kind, User $user): Notification
{
    return match ($kind) {
        'confirmation' => new VerifyEmailNotification,
        'password reset' => new ResetPasswordNotification('a-reset-token'),
        'password changed' => new PasswordChangedNotification,
        'new address to confirm' => new ConfirmEmailChangeNotification($user),
        'change requested' => new EmailChangeRequestedNotification('new.address@mail.com'),
    };
}

dataset('account emails', [
    ['confirmation', 'Confirmez votre adresse e-mail DrymHome', 'Confirmer mon adresse', '/api/v1/auth/email/verify/'],
    ['password reset', 'Réinitialisez votre mot de passe DrymHome', 'Choisir un nouveau mot de passe', '/nouveau-mot-de-passe?token=a-reset-token'],
    ['password changed', 'Votre mot de passe DrymHome a été modifié', null, null],
    ['new address to confirm', 'Confirmez votre nouvelle adresse e-mail DrymHome', 'Confirmer cette adresse', '/api/v1/auth/email/change/confirm/'],
    ['change requested', 'Changement d’adresse demandé sur votre compte DrymHome', 'Ce n’était pas moi : annuler', '/api/v1/auth/email/change/cancel/'],
]);

it('writes the email in French, linking where it should', function (string $kind, string $subject, ?string $action, ?string $link): void {
    $user = User::factory()->create(['first_name' => 'Aïcha', 'pending_email' => 'new.address@mail.com']);

    $mail = accountEmail($kind, $user)->toMail($user);

    expect($mail->subject)->toBe($subject);

    if ($action !== null) {
        expect($mail->actionText)->toBe($action)
            ->and($mail->actionUrl)->toContain($link);
    }

    expect((string) $mail->render())
        ->toContain('Bonjour Aïcha')
        ->toContain('Cordialement')
        ->not->toMatch('/\b(Hello|Regards|If you|Confirm|Reset)\b/');
})->with('account emails');

it('sends the reset link to the French page on the client', function (): void {
    $user = User::factory()->create();

    $mail = (new ResetPasswordNotification('a-reset-token'))->toMail($user);

    expect($mail->actionUrl)->toStartWith(rtrim((string) config('app.frontend_url'), '/').'/nouveau-mot-de-passe?token=a-reset-token');
});
