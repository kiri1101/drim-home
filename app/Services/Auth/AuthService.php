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
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Handles user registration, login, and logout logic.
 */
class AuthService
{
    /**
     * A valid bcrypt digest of a random string nobody holds, used as the
     * comparison target when no real password is available (unknown email, or a
     * social-only account). It exists purely so the compare costs the same as a
     * real one — see the constant-work note in login() (audit SEC-9).
     *
     * The work factor is baked into the digest, so password_verify() ignores
     * config and always spends cost-12 effort here. Regenerate this if
     * BCRYPT_ROUNDS moves away from 12, or the two paths diverge in cost again.
     */
    private const UNUSABLE_PASSWORD_HASH = '$2y$12$tFPZHk1LXcledUWCuqDYrOxN1S//vKWDMoAzJudLm4mjlKoUsFtj6';

    /**
     * Per-account failed-login budget (audit SEC-12). Keyed on the email alone,
     * so it still bites when an attacker spreads attempts across many IPs — the
     * case the per-IP limiter cannot see. Only failures count and a success
     * clears the counter, so a legitimate user never spends their own budget.
     *
     * The tradeoff is deliberate: an attacker can slow a targeted account for up
     * to the decay window. It is a backoff, not a lockout, and the threshold is
     * set well above realistic human error.
     */
    private const MAX_FAILED_LOGINS = 10;

    private const FAILED_LOGIN_DECAY_SECONDS = 900;

    public function __construct(
        private CountryInferenceService $countryInference,
        private GrantService $grantService,
    ) {}

    /**
     * Rate-limiter key for an account's failed logins. Lower-cased so casing
     * variants of the same address share one budget.
     */
    private static function failedLoginKey(string $email): string
    {
        return 'login-failures:'.Str::lower($email);
    }

    /**
     * Register a new user with role and profile.
     *
     * `requires_country_confirmation` is true only when the country was
     * resolved from the request IP (the lowest-confidence signal). Explicit
     * and phone-derived answers don't trigger the confirmation UX.
     *
     * The role is a typed parameter supplied by the controller, never read from
     * `$data`. Audit #25 [SEC-13] existed precisely because it *was* request-shaped:
     * a public endpoint let any caller self-declare `"role": "agent"`. Keeping it
     * out of the payload means the route decides, and a route cannot be forged.
     *
     * @param  array{first_name: string, last_name: string, email: string, password: string, phone?: string|null, phone_code?: string|null, country_iso_code?: string|null, device_name?: string|null, referral_code?: string|null}  $data
     * @param  array<string, mixed>  $profileAttributes  extra profile columns for role-specific signup (e.g. an agent's agency)
     * @return array{user: User, token: string, requires_country_confirmation: bool}
     */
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
            // Two sign-ups for one address at the same moment both pass
            // `unique:users,email`, and the one that inserts second lands here.
            // Only that rule means "already used": any other violation is a bug
            // and stays the error it is.
            if (! str_contains($violation->getMessage(), 'users_email_unique')) {
                throw $violation;
            }

            throw ValidationException::withMessages([
                'email' => [__('validation.custom.email.unique')],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $profileAttributes
     * @return array{user: User, token: string, requires_country_confirmation: bool}
     */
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

            // forceCreate: country_id and status are not mass-assignable (SEC-11).
            // Every value here is server-derived, never request-shaped.
            //
            // publishing_enabled_at is intentionally absent, so it starts null: a
            // new agent can build inventory but reach no renter until an admin
            // approves their identity.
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

            // Safe to queue inside the transaction: the `database` queue connection
            // sets after_commit, so no worker can pick this up before the user row
            // it describes is committed.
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
        $failureKey = self::failedLoginKey($email);

        /*
         * The attempt is counted before the password is checked, and the count
         * it returns is the check (#233). Checking first and counting only after
         * a failed bcrypt verify let every request of a parallel burst through
         * before any was counted. On Redis the increment is atomic, so each
         * concurrent request gets its own number: the docs' pattern for an
         * endpoint that may receive many simultaneous requests. A success
         * clears the count below.
         */
        if (RateLimiter::increment($failureKey, self::FAILED_LOGIN_DECAY_SECONDS) > self::MAX_FAILED_LOGINS) {
            throw ValidationException::withMessages([
                'email' => [__('auth.throttle', ['seconds' => RateLimiter::availableIn($failureKey)])],
            ])->status(429);
        }

        $user = User::where('email', $email)->first();

        // Constant-work compare (audit SEC-9). Reading `$user->password ?? ...`
        // into a variable BEFORE the boolean test is load-bearing: `! $user || !
        // Hash::check(...)` short-circuits, so an unknown email skipped bcrypt
        // entirely and answered measurably faster than a real one. The fallback
        // covers social-only accounts too — their password is null, and
        // password_verify() rejects an empty hash without doing any work.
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
     *
     * When $detectNewDevice is set (login only — never registration, where every
     * device is trivially new), a {@see LoginFromNewDevice} event fires if the
     * account has no live token under the resolved device name. Detection rides
     * on active tokens rather than a persistent device registry, so a full
     * logout then re-login on the same device re-notifies — an accepted launch
     * trade-off that errs toward more security signals. A durable device history
     * can land in Phase 12 if the noise warrants it.
     */
    private function issueToken(User $user, ?string $deviceName, ?string $userAgent, bool $detectNewDevice = false): string
    {
        $name = $this->resolveDeviceName($deviceName, $userAgent);

        $isNewDevice = $detectNewDevice && ! $user->tokens()->where('name', $name)->exists();

        $user->tokens()->where('name', $name)->delete();

        /*
         * Abilities are explicit rather than left to Sanctum's default (audit
         * SEC-14). These are first-party SPA tokens: the client legitimately
         * needs the account's whole capability set, and authorization is
         * enforced by policies and middleware, not by abilities. Narrow this
         * list the day a restricted or integration token exists, and gate the
         * affected routes with Sanctum's `abilities:` middleware — a scoped
         * ability with nothing checking it buys nothing.
         *
         * Tokens also carry the `sanctum.token_prefix` so a leaked one is
         * recognisable to secret scanners.
         */
        $token = $user->createToken($name, ['*'])->plainTextToken;

        if ($isNewDevice) {
            LoginFromNewDevice::dispatch($user, $name);
        }

        return $token;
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
