<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Exceptions\Auth\EmailAlreadyExistsException;
use App\Models\Country;
use App\Models\User;
use App\Services\Subscription\GrantService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;

/**
 * Handles OAuth social authentication via Google, Facebook, and Apple. The
 * flow is fully stateless and BFF-driven: the Nuxt frontend asks Laravel for
 * a redirect URL, the browser authenticates with the provider, the provider
 * redirects to the Nuxt callback page, and Nuxt POSTs the {code, state} pair
 * back to Laravel for token exchange.
 *
 * State integrity is enforced via the OAuthStateService (HMAC-signed,
 * one-shot, time-bound). PKCE binds the redirect to the callback so a stolen
 * authorization code cannot be exchanged without the original code_verifier.
 */
class SocialAuthService
{
    public function __construct(
        private OAuthStateService $stateService,
        private GrantService $grantService,
    ) {}

    /**
     * Build the provider authorization URL with our signed state and PKCE
     * code_challenge. The code_verifier is embedded inside the state, so the
     * callback can complete the PKCE handshake without server-side session
     * storage.
     *
     * @return array{url: string, state: string}
     */
    public function generateRedirectUrl(SocialProvider $provider): array
    {
        $issued = $this->stateService->issue();

        $url = Socialite::driver($provider->value)
            ->stateless()
            ->with([
                'state' => $issued['state'],
                'code_challenge' => $issued['code_challenge'],
                'code_challenge_method' => 'S256',
            ])
            ->redirect()
            ->getTargetUrl();

        return ['url' => $url, 'state' => $issued['state']];
    }

    /**
     * Validate the signed state, exchange the code (with the embedded PKCE
     * verifier) for the provider's access token, then resolve the local user.
     *
     * @return array{user: User, token: string, is_new: bool}
     *
     * @throws EmailAlreadyExistsException
     */
    public function handleProviderCallback(
        SocialProvider $provider,
        string $code,
        string $state,
        ?string $deviceName = null,
        ?string $userAgent = null,
    ): array {
        $codeVerifier = $this->stateService->consume($state);

        $socialUser = Socialite::driver($provider->value)
            ->stateless()
            ->with(['code_verifier' => $codeVerifier])
            ->user();

        return DB::transaction(function () use ($provider, $socialUser, $deviceName, $userAgent): array {
            [$user, $isNew] = $this->resolveUser($provider, $socialUser);

            $token = $this->issueToken($user, $deviceName, $userAgent);

            return [
                'user' => $user->load(['roles', 'profile.country']),
                'token' => $token,
                'is_new' => $isNew,
            ];
        });
    }

    /**
     * Match the provider account to a local user, applying Policy B: an email
     * collision with an existing local-only account is rejected (the user must
     * sign in with a password and link the provider explicitly).
     *
     * @return array{0: User, 1: bool}
     *
     * @throws EmailAlreadyExistsException
     */
    private function resolveUser(SocialProvider $provider, SocialiteUser $socialUser): array
    {
        $user = $this->findExisting($provider, $socialUser);

        if ($user !== null) {
            return [$user, false];
        }

        try {
            // A savepoint: on PostgreSQL a failed insert would otherwise abort
            // the callback's whole transaction, and the second lookup with it.
            return [DB::transaction(fn (): User => $this->createUserFromSocial($provider, $socialUser)), true];
        } catch (UniqueConstraintViolationException $violation) {
            /*
             * Another callback for this provider account created it after the
             * lookup above (#237): a double tap that started two OAuth flows.
             * Looking again signs that account in, and still refuses an email
             * that belongs to a different account. Once only: a violation the
             * lookup can't explain is a bug, not a race.
             */
            return [$this->findExisting($provider, $socialUser) ?? throw $violation, false];
        }
    }

    /**
     * The local account this provider account signs in to, or null for a new one.
     *
     * @throws EmailAlreadyExistsException
     */
    private function findExisting(SocialProvider $provider, SocialiteUser $socialUser): ?User
    {
        $user = User::where('social_provider', $provider)
            ->where('social_provider_id', $socialUser->getId())
            ->first();

        if ($user) {
            return $user;
        }

        $email = $socialUser->getEmail();

        if ($email !== null) {
            $existing = User::where('email', $email)->first();

            if ($existing) {
                if ($existing->social_provider === $provider
                    && $existing->social_provider_id === $socialUser->getId()
                ) {
                    return $existing;
                }

                throw new EmailAlreadyExistsException($email, $provider->value);
            }
        }

        return null;
    }

    private function createUserFromSocial(SocialProvider $provider, SocialiteUser $socialUser): User
    {
        $nameParts = $this->parseFullName($socialUser->getName() ?? '');
        $country = $this->defaultCountry();

        $user = User::create([
            'first_name' => $nameParts['first_name'],
            'last_name' => $nameParts['last_name'],
            'email' => $socialUser->getEmail(),
            'email_verified_at' => now(),
            'social_provider' => $provider,
            'social_provider_id' => $socialUser->getId(),
        ]);

        $user->assignRole(UserRole::Renter->value);

        // forceCreate: country_id and status are not mass-assignable (SEC-11).
        // Every value here is server-derived, never request-shaped.
        $user->profile()->forceCreate([
            'country_id' => $country->id,
            'active_name' => ProfileActiveName::PERSONAL,
            'status' => ProfileStatus::ACTIVE,
            'tz' => 'Africa/Douala',
        ]);

        $this->grantService->applySignupGrants($user);

        return $user;
    }

    /**
     * Social signup currently has no country signal — default to CM until
     * Phase 5.5 Commit C wires phone/IP-based inference into this flow.
     */
    private function defaultCountry(): Country
    {
        $country = Country::where('iso_code', 'CM')->where('is_active', true)->first();

        if (! $country) {
            throw new RuntimeException('Default registration country (CM) is not available — reference data must be seeded.');
        }

        return $country;
    }

    private function issueToken(User $user, ?string $deviceName, ?string $userAgent): string
    {
        $name = trim((string) ($deviceName ?? ''));

        if ($name === '') {
            $name = trim((string) ($userAgent ?? ''));
        }

        if ($name === '') {
            $name = 'unknown-device';
        }

        $name = mb_substr($name, 0, 255);

        $user->tokens()->where('name', $name)->delete();

        // Same deliberate first-party wildcard as AuthService::issueToken,
        // where the reasoning is written out in full (audit SEC-14).
        return $user->createToken($name, ['*'])->plainTextToken;
    }

    /**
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
