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
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function __construct(private AuditService $audit) {}

    #[Endpoint(title: 'Request a password reset link')]
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => __('passwords.sent'),
        ]);
    }

    #[Endpoint(title: 'Reset a password with the emailed token')]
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
            throw new BusinessRuleException(
                'That reset link is no longer valid. Request a new one.',
                'INVALID_RESET_TOKEN',
            );
        }

        return response()->json(['message' => 'Password updated. Sign in with your new password.']);
    }

    #[Endpoint(title: 'Set a first password on a social sign-in account')]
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

    private function endAllSessions(User $user): void
    {
        $user->tokens()->delete();

        $user->notify(new PasswordChangedNotification);
    }
}
