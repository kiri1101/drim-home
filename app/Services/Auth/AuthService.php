<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Events\Auth\LoginFromNewDevice;
use App\Models\Profile;
use App\Models\User;
use App\Services\Country\CountryInferenceResult;
use App\Services\Country\CountryInferenceService;
use App\Services\Subscription\GrantService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const UNUSABLE_PASSWORD_HASH = '$2y$12$tFPZHk1LXcledUWCuqDYrOxN1S//vKWDMoAzJudLm4mjlKoUsFtj6';

    private const MAX_FAILED_LOGINS = 10;

    private const FAILED_LOGIN_DECAY_SECONDS = 900;

    public function __construct(
        private CountryInferenceService $countryInference,
        private GrantService $grantService,
    ) {}

    private static function failedLoginKey(string $email): string
    {
        return 'login-failures:'.Str::lower($email);
    }

    public function register(
        array $data,
        ?string $userAgent = null,
        ?string $ip = null,
        UserRole $role = UserRole::Renter,
        array $profileAttributes = [],
    ): array {
        $inference = $this->countryInference->infer(
            $data['country_iso_code'] ?? null,
            $data['phone'] ?? null,
            $data['phone_code'] ?? null,
            $ip,
        );

        try {
            return $this->createAccount($data, $userAgent, $inference, $role, $profileAttributes);
        } catch (UniqueConstraintViolationException $violation) {
            if (! str_contains($violation->getMessage(), 'users_email_unique')) {
                throw $violation;
            }

            throw ValidationException::withMessages([
                'email' => [__('validation.custom.email.unique')],
            ]);
        }
    }

    private function createAccount(array $data, ?string $userAgent, CountryInferenceResult $inference, UserRole $role, array $profileAttributes): array
    {
        return DB::transaction(function () use ($data, $userAgent, $inference, $role, $profileAttributes): array {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'phone_code' => $data['phone_code'] ?? null,
            ]);

            $user->assignRole($role->value);

            $user->profile()->forceCreate([
                ...$profileAttributes,
                'country_id' => $inference->country->id,
                'active_name' => ProfileActiveName::PERSONAL,
                'status' => ProfileStatus::ACTIVE,
                'tz' => 'Africa/Douala',
            ]);

            $this->grantService->applySignupGrants($user);

            if (! empty($data['referral_code'])) {
                $inviterProfile = Profile::query()->where('referral_code', $data['referral_code'])->first();

                if ($inviterProfile !== null && $inviterProfile->user_id !== $user->id) {
                    $this->grantService->issueReferralPair($inviterProfile->user, $user);
                }
            }

            $user->sendEmailVerificationNotification();

            $user->load(['roles', 'profile.country']);
            $token = $this->issueToken($user, $data['device_name'] ?? null, $userAgent);

            return [
                'user' => $user,
                'token' => $token,
                'requires_country_confirmation' => $inference->requiresConfirmation(),
            ];
        });
    }

    public function login(string $email, string $password, ?string $deviceName = null, ?string $userAgent = null): array
    {
        $failureKey = self::failedLoginKey($email);

        if (RateLimiter::increment($failureKey, self::FAILED_LOGIN_DECAY_SECONDS) > self::MAX_FAILED_LOGINS) {
            throw ValidationException::withMessages([
                'email' => [__('auth.throttle', ['seconds' => RateLimiter::availableIn($failureKey)])],
            ])->status(429);
        }

        $user = User::where('email', $email)->first();

        $hash = $user?->password ?? self::UNUSABLE_PASSWORD_HASH;
        $passwordMatches = Hash::check($password, $hash);

        if (! $user || ! $passwordMatches) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        RateLimiter::clear($failureKey);

        $token = $this->issueToken($user, $deviceName, $userAgent, detectNewDevice: true);

        return [
            'user' => $user->load(['roles', 'profile.country']),
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        $token?->delete();
    }

    private function issueToken(User $user, ?string $deviceName, ?string $userAgent, bool $detectNewDevice = false): string
    {
        $name = $this->resolveDeviceName($deviceName, $userAgent);

        $isNewDevice = $detectNewDevice && ! $user->tokens()->where('name', $name)->exists();

        $user->tokens()->where('name', $name)->delete();

        $token = $user->createToken($name, ['*'])->plainTextToken;

        if ($isNewDevice) {
            LoginFromNewDevice::dispatch($user, $name);
        }

        return $token;
    }

    private function resolveDeviceName(?string $deviceName, ?string $userAgent): string
    {
        $candidate = $deviceName !== null ? trim($deviceName) : '';

        if ($candidate === '') {
            $candidate = $userAgent !== null ? trim($userAgent) : '';
        }

        if ($candidate === '') {
            $candidate = 'unknown-device';
        }

        return mb_substr($candidate, 0, 255);
    }
}
