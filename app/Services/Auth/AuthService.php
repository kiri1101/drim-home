<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Handles user registration, login, and logout logic.
 */
class AuthService
{
    /**
     * Register a new user with role, wallet, and profile.
     *
     * @param  array{first_name: string, last_name: string, email: string, password: string, phone?: string|null, phone_code?: string|null, role?: string|null, device_name?: string|null}  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data, ?string $userAgent = null): array
    {
        return DB::transaction(function () use ($data, $userAgent): array {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'phone_code' => $data['phone_code'] ?? null,
            ]);

            $roleName = $data['role'] ?? UserRole::Renter->value;
            $user->assignRole($roleName);

            $user->wallet()->create([
                'balance' => 0,
                'currency' => 'XAF',
            ]);

            $user->profile()->create([
                'active_name' => ProfileActiveName::PERSONAL,
                'status' => ProfileStatus::ACTIVE,
                'tz' => 'Africa/Douala',
            ]);

            $user->load(['roles', 'wallet', 'profile']);
            $token = $this->issueToken($user, $data['device_name'] ?? null, $userAgent);

            return ['user' => $user, 'token' => $token];
        });
    }

    /**
     * Authenticate a user by email and password.
     *
     * Multi-session: existing tokens are NOT revoked on login. Each login issues
     * a new per-device token. If the same device_name reconnects, the prior
     * token for that device is revoked first to keep the sessions list tidy.
     *
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password, ?string $deviceName = null, ?string $userAgent = null): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password ?? '')) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $token = $this->issueToken($user, $deviceName, $userAgent);

        return [
            'user' => $user->load(['roles', 'wallet', 'profile']),
            'token' => $token,
        ];
    }

    /**
     * Revoke the current access token for the given user.
     */
    public function logout(User $user): void
    {
        /** @var PersonalAccessToken|null $token */
        $token = $user->currentAccessToken();

        $token?->delete();
    }

    /**
     * Issue a Sanctum token for $user, replacing any previous token with the
     * same device_name so the sessions list does not accumulate stale entries
     * for the same physical device.
     */
    private function issueToken(User $user, ?string $deviceName, ?string $userAgent): string
    {
        $name = $this->resolveDeviceName($deviceName, $userAgent);

        $user->tokens()->where('name', $name)->delete();

        return $user->createToken($name)->plainTextToken;
    }

    /**
     * Prefer the explicit device_name from the client; otherwise derive a
     * label from the User-Agent. Falls back to a generic placeholder when
     * neither is available.
     */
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
