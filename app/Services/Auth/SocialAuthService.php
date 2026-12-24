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

class SocialAuthService
{
    public function __construct(
        private OAuthStateService $stateService,
        private GrantService $grantService,
    ) {}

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

    private function resolveUser(SocialProvider $provider, SocialiteUser $socialUser): array
    {
        $user = $this->findExisting($provider, $socialUser);

        if ($user !== null) {
            return [$user, false];
        }

        try {
            return [DB::transaction(fn (): User => $this->createUserFromSocial($provider, $socialUser)), true];
        } catch (UniqueConstraintViolationException $violation) {
            return [$this->findExisting($provider, $socialUser) ?? throw $violation, false];
        }
    }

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

        $user->profile()->forceCreate([
            'country_id' => $country->id,
            'active_name' => ProfileActiveName::PERSONAL,
            'status' => ProfileStatus::ACTIVE,
            'tz' => 'Africa/Douala',
        ]);

        $this->grantService->applySignupGrants($user);

        return $user;
    }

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

        return $user->createToken($name, ['*'])->plainTextToken;
    }

    private function parseFullName(string $fullName): array
    {
        $parts = explode(' ', trim($fullName), 2);

        return [
            'first_name' => $parts[0] ?: 'User',
            'last_name' => $parts[1] ?? '',
        ];
    }
}
