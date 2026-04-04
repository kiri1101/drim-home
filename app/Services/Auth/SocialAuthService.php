<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Handles OAuth social authentication via Google, Facebook, and Apple.
 */
class SocialAuthService
{
    /** @var array<int, string> */
    private const array SUPPORTED_PROVIDERS = ['google', 'facebook', 'apple'];

    /**
     * Redirect the user to the OAuth provider's authorization page.
     */
    public function redirectToProvider(string $provider): RedirectResponse
    {
        $this->validateProvider($provider);

        return Socialite::driver($provider)->stateless()->redirect();
    }

    /**
     * Get the redirect URL for the OAuth provider (for SPA flow).
     */
    public function getRedirectUrl(string $provider): string
    {
        $this->validateProvider($provider);

        return Socialite::driver($provider)->stateless()->redirect()->getTargetUrl();
    }

    /**
     * Handle the OAuth callback, creating or linking the user account.
     *
     * @return array{user: User, token: string, is_new: bool}
     */
    public function handleProviderCallback(string $provider): array
    {
        $this->validateProvider($provider);

        $socialUser = Socialite::driver($provider)->stateless()->user();

        return DB::transaction(function () use ($provider, $socialUser): array {
            $isNew = false;

            // Try to find existing user by email
            $user = User::where('email', $socialUser->getEmail())->first();

            if ($user) {
                // Link social account if different provider or missing social data
                if ($user->social_provider !== $provider || $user->social_provider_id !== $socialUser->getId()) {
                    $user->update([
                        'social_provider' => $provider,
                        'social_provider_id' => $socialUser->getId(),
                    ]);
                }
            } else {
                // Create new user from social data
                $isNew = true;

                $nameParts = $this->parseFullName($socialUser->getName() ?? '');

                $user = User::create([
                    'first_name' => $nameParts['first_name'],
                    'last_name' => $nameParts['last_name'],
                    'email' => $socialUser->getEmail(),
                    'email_verified_at' => now(),
                    'social_provider' => $provider,
                    'social_provider_id' => $socialUser->getId(),
                ]);

                $user->assignRole(UserRole::Renter->value);

                $user->wallet()->create([
                    'balance' => 0,
                    'currency' => 'XAF',
                ]);

                $user->profile()->create([
                    'active_name' => ProfileActiveName::PERSONAL,
                    'status' => ProfileStatus::ACTIVE,
                    'tz' => 'Africa/Douala',
                ]);
            }

            $token = $user->createToken('auth-token')->plainTextToken;

            return [
                'user' => $user->load(['roles', 'wallet', 'profile']),
                'token' => $token,
                'is_new' => $isNew,
            ];
        });
    }

    /**
     * Validate that the given provider is supported.
     *
     * @throws \InvalidArgumentException
     */
    private function validateProvider(string $provider): void
    {
        if (! in_array($provider, self::SUPPORTED_PROVIDERS, true)) {
            throw new \InvalidArgumentException("Unsupported social provider: {$provider}");
        }
    }

    /**
     * Parse a full name string into first and last name parts.
     *
     * @return array{first_name: string, last_name: string}
     */
    private function parseFullName(string $fullName): array
    {
        $parts = explode(' ', trim($fullName), 2);

        return [
            'first_name' => $parts[0] ?: 'User',
            'last_name' => $parts[1] ?? '',
        ];
    }
}
