<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SocialProvider;
use App\Models\Country;
use App\Models\IdentityVerification;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->phoneNumber(),
            'phone_code' => fake()->countryCode(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Every user gets a Profile attached automatically — Phase 5.5 wired the
     * profile.country_id NOT NULL FK, and most domain code reads through the
     * profile chain. Auto-creating it keeps every existing test green without
     * a per-test `Profile::factory()` call.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if (! $user->profile()->exists()) {
                Profile::factory()->state(['user_id' => $user->id])->create();
            }
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Create a user with phone verified.
     */
    public function phoneVerified(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_verified_at' => now(),
        ]);
    }

    /**
     * Create a social login user (no password).
     */
    public function social(SocialProvider|string $provider = SocialProvider::Google): static
    {
        $provider = $provider instanceof SocialProvider ? $provider : SocialProvider::from($provider);

        return $this->state(fn (array $attributes) => [
            'password' => null,
            'social_provider' => $provider,
            'social_provider_id' => fake()->unique()->numerify('##########'),
        ]);
    }

    /**
     * Assign a role to the user after creation.
     */
    public function withRole(string $roleName): static
    {
        return $this->afterCreating(function (User $user) use ($roleName) {
            $user->assignRole($roleName);
        });
    }

    /**
     * Clear this agent to publish, as an admin approval would.
     *
     * Agent accounts start with `publishing_enabled_at` null (audit #25), so any
     * test that publishes through the API needs this. Written with forceFill
     * because the column is not mass-assignable.
     */
    public function publishingEnabled(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->profile->forceFill(['publishing_enabled_at' => now()])->save();
        });
    }

    /**
     * Leave the email address unconfirmed.
     *
     * The default state verifies it, so the whole existing suite keeps working
     * unchanged now that `verified.email` gates the authenticated routes. Named
     * for the email specifically to stay unambiguous next to
     * {@see self::identityVerified()}, which is the unrelated KYC gate.
     */
    public function emailUnverified(): static
    {
        return $this->state(fn (): array => ['email_verified_at' => null]);
    }

    /**
     * Mark the user as identity-verified by attaching an APPROVED
     * IdentityVerification record. Required for booking visits after
     * Phase 14's KYC gate landed on POST /api/v1/visits.
     */
    public function identityVerified(): static
    {
        return $this->afterCreating(function (User $user): void {
            IdentityVerification::factory()->approved()->create([
                'user_id' => $user->id,
            ]);
        });
    }

    /**
     * Place this user's profile in a specific country (overrides the CM default).
     */
    public function inCountry(Country $country): static
    {
        return $this->afterCreating(function (User $user) use ($country): void {
            $user->profile()->update(['country_id' => $country->id]);
        });
    }
}
