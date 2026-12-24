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

class UserFactory extends Factory
{
    protected static ?string $password;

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

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if (! $user->profile()->exists()) {
                Profile::factory()->state(['user_id' => $user->id])->create();
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function phoneVerified(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_verified_at' => now(),
        ]);
    }

    public function social(SocialProvider|string $provider = SocialProvider::Google): static
    {
        $provider = $provider instanceof SocialProvider ? $provider : SocialProvider::from($provider);

        return $this->state(fn (array $attributes) => [
            'password' => null,
            'social_provider' => $provider,
            'social_provider_id' => fake()->unique()->numerify('##########'),
        ]);
    }

    public function withRole(string $roleName): static
    {
        return $this->afterCreating(function (User $user) use ($roleName) {
            $user->assignRole($roleName);
        });
    }

    public function publishingEnabled(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->profile->forceFill(['publishing_enabled_at' => now()])->save();
        });
    }

    public function emailUnverified(): static
    {
        return $this->state(fn (): array => ['email_verified_at' => null]);
    }

    public function identityVerified(): static
    {
        return $this->afterCreating(function (User $user): void {
            IdentityVerification::factory()->approved()->create([
                'user_id' => $user->id,
            ]);
        });
    }

    public function inCountry(Country $country): static
    {
        return $this->afterCreating(function (User $user) use ($country): void {
            $user->profile()->update(['country_id' => $country->id]);
        });
    }
}
