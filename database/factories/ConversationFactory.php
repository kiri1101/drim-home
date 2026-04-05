<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visit_id' => null,
            'market_activity_id' => null,
        ];
    }

    public function withVisit(?Visit $visit = null): static
    {
        return $this->state(fn () => [
            'visit_id' => $visit?->id ?? Visit::factory(),
        ]);
    }

    public function withListing(?MarketActivity $listing = null): static
    {
        return $this->state(fn () => [
            'market_activity_id' => $listing?->id ?? MarketActivity::factory(),
        ]);
    }

    /**
     * Create a conversation with two participants.
     */
    public function withParticipants(?User $user1 = null, ?User $user2 = null): static
    {
        return $this->afterCreating(function (Conversation $conversation) use ($user1, $user2) {
            $conversation->participants()->createMany([
                ['user_id' => $user1?->id ?? User::factory()->create()->id],
                ['user_id' => $user2?->id ?? User::factory()->create()->id],
            ]);
        });
    }
}
