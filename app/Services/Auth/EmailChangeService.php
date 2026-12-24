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

class EmailChangeService
{
    public function __construct(private AuditService $audit) {}

    public function request(User $user, string $newEmail): void
    {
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

        $user->forceFill(['pending_email' => $newEmail])->save();

        Notification::route('mail', $newEmail)
            ->notify(new ConfirmEmailChangeNotification($user));

        $user->notify(new EmailChangeRequestedNotification($newEmail));

        $this->audit->record($user, AuditAction::EmailChangeRequested->value, $user, [
            'from' => $user->email,
            'to' => $newEmail,
        ]);
    }

    public function confirm(User $user, string $hash): string
    {
        if ($user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
            return 'invalid';
        }

        if (User::query()->where('email', $user->pending_email)->whereKeyNot($user->getKey())->exists()) {
            return 'unavailable';
        }

        $previousEmail = $user->email;

        try {
            $user->forceFill([
                'email' => $user->pending_email,
                'pending_email' => null,
                'email_verified_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return 'unavailable';
        }

        $this->audit->record($user, AuditAction::EmailChanged->value, $user, [
            'from' => $previousEmail,
            'to' => $user->email,
        ]);

        return 'success';
    }

    public function cancel(User $user, string $hash): string
    {
        if ($user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
            return 'invalid';
        }

        $user->forceFill(['pending_email' => null])->save();

        return 'cancelled';
    }
}
