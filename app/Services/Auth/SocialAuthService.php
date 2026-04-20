<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Handles OAuth social authentication via Google, Facebook, and Apple.
 */
class SocialAuthService
{
    /**
     * Redirect the user to the OAuth provider's authorization page.
     */
    public function redirectToProvider(SocialProvider $provider): RedirectResponse
    {
        return Socialite::driver($provider->value)->stateless()->redirect();
    }

    /**
     * Get the redirect URL for the OAuth provider (for SPA flow).
     */
    public function getRedirectUrl(SocialProvider $provider): string
    {
        return Socialite::driver($provider->value)->stateless()->redirect()->getTargetUrl();
    }

    /**
     * Handle the OAuth callback, creating or linking the user account.
     *
     * @return array{user: User, token: string, is_new: bool}
     */
    public function handleProviderCallback(SocialProvider $provider): array
    {
        $socialUser = Socialite::driver($provider->value)->stateless()->user();

        return DB::transaction(function () use ($provider, $socialUser): array {
            $isNew = false;

            // Try to find existing user by (provider, provider_id) first, then by email
            $user = User::where('social_provider', $provider)
                ->where('social_provider_id', $socialUser->getId())
                ->first();

            if (! $user) {
                $user = User::where('email', $socialUser->getEmail())->first();

                // Only link-by-email when the existing account's email is verified.
                // Otherwise an attacker who controls an OAuth-verified email matching
                // an unverified local account could take it over.
                if ($user && $user->email_verified_at === null && $user->social_provider_id === null) {
                    throw new RuntimeException('An account with this email already exists. Please sign in with your password first to link social login.');
                }
            }

            if ($user) {
                // Link social account if not yet linked to this provider
                if ($user->social_provider !== $provider || $user->social_provider_id !== $socialUser->getId()) {
                    $user->update([
                        'social_provider' => $provider,
                        'social_provider_id' => $socialUser->getId(),
                        'email_verified_at' => $user->email_verified_at ?? now(),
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
