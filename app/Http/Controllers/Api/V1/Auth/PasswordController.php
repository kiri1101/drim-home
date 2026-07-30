<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\AuditAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Services\Audit\AuditService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Password recovery, and setting a first password on an account that has none.
 *
 * Built on Laravel's password broker rather than the signed-link pattern used for
 * email verification and email change. Those links are idempotent — confirming an
 * address twice is harmless — so a replayable signed URL is acceptable. A reset
 * link grants control of the account, and a signed URL stays valid until it
 * expires for anyone who obtains it (a forwarded mail, a shared inbox, browser
 * history). The broker stores a hashed token and consumes it on use.
 */
class PasswordController extends Controller
{
    public function __construct(private AuditService $audit) {}

    /**
     * Request a reset link.
     *
     * Always answers the same way, whatever the outcome. Reporting "no account
     * with that address" would make this a free account-existence oracle for
     * anyone with a list of emails — the same class of leak the login timing fix
     * closed in audit SEC-9.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'If that address has an account, a reset link is on its way.',
        ]);
    }

    /**
     * Complete a reset using the emailed token.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->endAllSessions($user);

                $this->audit->record($user, AuditAction::PasswordReset->value, $user);

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for an expired, already-used, or forged token. Telling
            // them which would confirm whether the address has an account.
            throw new BusinessRuleException(
                'That reset link is no longer valid. Request a new one.',
                'INVALID_RESET_TOKEN',
            );
        }

        return response()->json(['message' => 'Password updated. Sign in with your new password.']);
    }

    /**
     * Set a first password on an account that signs in through a social provider.
     *
     * Restricted to accounts with no password. Allowing it to overwrite an
     * existing one would be a password change with no re-authentication — anyone
     * holding a stolen session could lock the owner out. Those accounts use the
     * reset flow, which proves control of the mailbox.
     */
    public function set(SetPasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->password !== null) {
            throw new BusinessRuleException(
                'This account already has a password. Use the password reset flow to change it.',
                'PASSWORD_ALREADY_SET',
            );
        }

        $user->forceFill(['password' => $request->validated('password')])->save();

        $user->notify(new PasswordChangedNotification);

        $this->audit->record($user, AuditAction::PasswordSet->value, $user);

        return response()->json([
            'message' => 'Password set. You can now sign in with your email address as well as your social account.',
        ]);
    }

    /**
     * Revoke every access token and tell the owner.
     *
     * A reset is the one moment the platform knows an account may have been
     * compromised, so it is also the moment to evict anyone already inside. The
     * notice goes to the verified address, which reaches the real owner even when
     * the person who just reset the password is not them.
     */
    private function endAllSessions(User $user): void
    {
        $user->tokens()->delete();

        $user->notify(new PasswordChangedNotification);
    }
}
