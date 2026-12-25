<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\AuditAction;
use App\Exceptions\BusinessRuleException;
use App\Models\TwoFactorCredential;
use App\Models\User;
use App\Notifications\AdminTwoFactorNotification;
use App\Services\Audit\AuditService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

class TwoFactorService
{
    private const STEP_SECONDS = 30;

    private const STEPS_OF_DRIFT = 1;

    private const RECOVERY_CODES = 8;

    private const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const QR_SIZE = 180;

    public function __construct(
        private Google2FA $totp,
        private AuditService $audit,
    ) {}

    public function isOn(User $user): bool
    {
        return $user->twoFactorCredential()->whereNotNull('confirmed_at')->exists();
    }

    public function begin(User $user): array
    {
        $secret = $this->totp->generateSecretKey();

        $this->whileLocked($user, function (?TwoFactorCredential $credential) use ($user, $secret): void {
            $this->assertNotOn($credential);

            $credential?->delete();
            TwoFactorCredential::create(['user_id' => $user->id, 'secret' => $secret]);
        });

        return [
            'secret' => $secret,
            'qr_code' => $this->qrCode($this->totp->getQRCodeUrl(config('auth.two_factor.issuer'), $user->email, $secret)),
        ];
    }

    public function confirm(User $user, PersonalAccessToken $token, #[SensitiveParameter] string $code): array
    {
        $recoveryCodes = $this->newRecoveryCodes();

        $this->whileLocked($user, function (?TwoFactorCredential $credential) use ($user, $token, $code, $recoveryCodes): void {
            $this->assertStarted($credential);
            $this->assertNotOn($credential);

            $credential->update([
                'last_used_step' => $this->acceptedStep($credential, $code),
                'recovery_code_hashes' => array_map($this->hashRecoveryCode(...), $recoveryCodes),
                'confirmed_at' => now(),
            ]);
            $this->markConfirmed($token);
            $this->audit->record($user, AuditAction::TwoFactorEnabled->value, $user);
        });

        rescue(fn () => $user->notify(new AdminTwoFactorNotification(AuditAction::TwoFactorEnabled)));

        return $recoveryCodes;
    }

    public function challenge(User $user, PersonalAccessToken $token, #[SensitiveParameter] string $code): void
    {
        $this->whileLocked($user, function (?TwoFactorCredential $credential) use ($token, $code): void {
            $this->assertOn($credential);

            $credential->update(['last_used_step' => $this->acceptedStep($credential, $code)]);
            $this->markConfirmed($token);
        });
    }

    public function challengeWithRecoveryCode(User $user, PersonalAccessToken $token, #[SensitiveParameter] string $recoveryCode): void
    {
        $this->whileLocked($user, function (?TwoFactorCredential $credential) use ($user, $token, $recoveryCode): void {
            $this->assertOn($credential);

            $given = array_map(
                fn (string $key): string => $this->hashRecoveryCode($recoveryCode, $key),
                [config('app.key'), ...config('app.previous_keys', [])],
            );
            $unused = array_values(array_filter(
                $credential->recovery_code_hashes ?? [],
                fn (string $hash): bool => ! in_array($hash, $given, true),
            ));

            if (count($unused) === count($credential->recovery_code_hashes ?? [])) {
                throw ValidationException::withMessages(['recovery_code' => [__('auth.two_factor.recovery_code')]]);
            }

            $credential->update(['recovery_code_hashes' => $unused]);
            $this->markConfirmed($token);
            $this->audit->record($user, AuditAction::TwoFactorRecoveryUsed->value, $user, ['codes_left' => count($unused)]);
        });

        rescue(fn () => $user->notify(new AdminTwoFactorNotification(AuditAction::TwoFactorRecoveryUsed)));
    }

    public function reset(User $target, ?User $actor): void
    {
        $this->whileLocked($target, function (?TwoFactorCredential $credential) use ($target, $actor): void {
            $credential?->delete();
            $target->tokens()->delete();
            $this->audit->record($actor, AuditAction::TwoFactorReset->value, $target);
        });

        rescue(fn () => $target->notify(new AdminTwoFactorNotification(AuditAction::TwoFactorReset)));
    }

    private function whileLocked(User $user, Closure $work): void
    {
        DB::transaction(function () use ($user, $work): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $work($user->twoFactorCredential()->first());
        });
    }

    private function acceptedStep(TwoFactorCredential $credential, #[SensitiveParameter] string $code): int
    {
        try {
            $secret = $credential->secret;
        } catch (DecryptException) {
            throw new BusinessRuleException('This protection can no longer be read. It must be reset.', 'TWO_FACTOR_RESET_NEEDED');
        }

        $step = $this->totp->verifyKeyNewer(
            $secret,
            $code,
            $credential->last_used_step,
            self::STEPS_OF_DRIFT,
            intdiv(now()->timestamp, self::STEP_SECONDS),
        );

        if (! is_int($step)) {
            throw ValidationException::withMessages(['code' => [__('auth.two_factor.code')]]);
        }

        return $step;
    }

    private function markConfirmed(PersonalAccessToken $token): void
    {
        $token->forceFill(['two_factor_confirmed_at' => now()])->save();
    }

    private function newRecoveryCodes(): array
    {
        $part = fn (): string => implode('', array_map(
            fn (): string => self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)],
            range(1, 4),
        ));

        return array_map(fn (): string => $part().'-'.$part(), range(1, self::RECOVERY_CODES));
    }

    private function hashRecoveryCode(#[SensitiveParameter] string $code, #[SensitiveParameter] ?string $key = null): string
    {
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', Str::lower($code)), $key ?? config('app.key'));
    }

    private function qrCode(string $url): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(self::QR_SIZE), new SvgImageBackEnd)))->writeString($url);
    }

    private function assertStarted(?TwoFactorCredential $credential): void
    {
        if ($credential === null) {
            throw new BusinessRuleException('Turn on the second sign-in step first.', 'TWO_FACTOR_SETUP_REQUIRED');
        }
    }

    private function assertOn(?TwoFactorCredential $credential): void
    {
        $this->assertStarted($credential?->confirmed_at === null ? null : $credential);
    }

    private function assertNotOn(?TwoFactorCredential $credential): void
    {
        if ($credential?->confirmed_at !== null) {
            throw new BusinessRuleException('The second sign-in step is already on.', 'TWO_FACTOR_ALREADY_ON');
        }
    }
}
