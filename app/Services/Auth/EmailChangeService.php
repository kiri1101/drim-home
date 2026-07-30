<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\AuditAction;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangeRequestedNotification;
use App\Services\Audit\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Email-address changes, staged through `users.pending_email`.
 *
 * The account's login identity never moves on request alone. A change is a
 * request until the new address proves itself, and the current address is told
 * about it while the account still belongs to its owner.
 */
class EmailChangeService
{
    public function __construct(private AuditService $audit) {}

    /**
     * Stage a change and send both halves: the confirmation to the new address,
     * the warning (with a cancel link) to the current one.
     */
    public function request(User $user, string $newEmail): void
    {
        /*
         * Still refused for accounts with no password — the guard is not obsolete
         * now that #95 exists, it is what makes that flow necessary. Without a
         * password there is nothing to re-authenticate against, and an email change
         * with no re-authentication is the account takeover this whole staged flow
         * exists to prevent. The difference is that there is now a way forward.
         */
        if ($user->password === null) {
            throw new BusinessRuleException(
                'Set a password first (POST /auth/password/set), then you can change your email address.',
                'EMAIL_CHANGE_REQUIRES_PASSWORD',
            );
        }

        if (strcasecmp($newEmail, $user->email) === 0) {
            throw new BusinessRuleException(
                'That is already your email address.',
                'EMAIL_UNCHANGED',
            );
        }

        // forceFill: pending_email is not mass-assignable — it feeds a change of
        // login identity, so it follows the same rule as profiles.status (SEC-11).
        $user->forceFill(['pending_email' => $newEmail])->save();

        Notification::route('mail', $newEmail)
            ->notify(new ConfirmEmailChangeNotification($user));

        $user->notify(new EmailChangeRequestedNotification($newEmail));

        // Recorded in full here, unlike the masked value in the warning email:
        // this row is forensic evidence read only by the owner, not a message
        // shown to whoever may have requested the change.
        $this->audit->record($user, AuditAction::EmailChangeRequested->value, $user, [
            'from' => $user->email,
            'to' => $newEmail,
        ]);
    }

    /**
     * Complete a staged change. Returns the status the redirect reports.
     *
     * The hash is matched against the *pending* address, so a link is dead as soon
     * as the pending change is cancelled or replaced by another request.
     */
    public function confirm(User $user, string $hash): string
    {
        if ($user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
            return 'invalid';
        }

        // Re-check at the authoritative moment: the address may have been
        // registered by somebody else since the request was made. The unique
        // constraint is the real arbiter, so the catch below is the race backstop
        // for two confirmations landing together.
        if (User::query()->where('email', $user->pending_email)->whereKeyNot($user->getKey())->exists()) {
            return 'unavailable';
        }

        $previousEmail = $user->email;

        try {
            $user->forceFill([
                'email' => $user->pending_email,
                'pending_email' => null,
                // Confirming this link *is* proof of control, so the new address
                // starts verified. Identity verification (KYC) is untouched — an
                // agent does not lose their livelihood over a mailbox change.
                'email_verified_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return 'unavailable';
        }

        // The row an account-takeover investigation reaches for first.
        $this->audit->record($user, AuditAction::EmailChanged->value, $user, [
            'from' => $previousEmail,
            'to' => $user->email,
        ]);

        return 'success';
    }

    /**
     * Abandon a staged change, from the cancel link in the warning email.
     */
    public function cancel(User $user, string $hash): string
    {
        if ($user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
            return 'invalid';
        }

        $user->forceFill(['pending_email' => null])->save();

        return 'cancelled';
    }
}
