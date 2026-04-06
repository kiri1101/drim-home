<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Enums\VerificationStatus;
use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdentityVerification>
 */
class IdentityVerificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'document_type' => fake()->randomElement(DocumentType::cases()),
            'document_number_hash' => hash('sha256', fake()->unique()->numerify('##########')),
            'document_path' => 'verifications/1/doc_'.fake()->uuid().'.jpg',
            'selfie_path' => 'verifications/1/selfie_'.fake()->uuid().'.jpg',
            'status' => VerificationStatus::PENDING,
            'attempt_number' => 1,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::PENDING,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::APPROVED,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::REJECTED,
            'rejection_reason' => 'Document is not legible.',
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function cooldown(): static
    {
        return $this->rejected()->state(fn () => [
            'cooldown_until' => now()->addHours(config('verification.cooldown_hours', 24)),
        ]);
    }

    public function maxAttempts(): static
    {
        return $this->rejected()->state(fn () => [
            'attempt_number' => config('verification.max_attempts', 3),
        ]);
    }
}
