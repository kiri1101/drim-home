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
     * @param  array{first_name: string, last_name: string, email: string, password: string, phone?: string|null, phone_code?: string|null, role?: string|null}  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data): array {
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
            $token = $user->createToken('auth-token')->plainTextToken;

            return ['user' => $user, 'token' => $token];
        });
    }

    /**
     * Authenticate a user by email and password.
     *
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password ?? '')) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Revoke all existing tokens for this user on login
        $user->tokens()->delete();

        $token = $user->createToken('auth-token')->plainTextToken;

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
}
