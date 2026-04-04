<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Models\Wallet;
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
     * Create a wallet for the user after creation.
     */
    public function withWallet(float $balance = 0): static
    {
        return $this->afterCreating(function (User $user) use ($balance) {
            Wallet::factory()->state(['user_id' => $user->id, 'balance' => $balance])->create();
        });
    }
}
