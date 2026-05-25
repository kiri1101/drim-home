<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\MarketActivity;
use App\Models\Message;
use App\Models\Review;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/*
 * Contact PII (email, phone, verification timestamps, social provider) must
 * never appear in a payload one user receives about another, nor on any public
 * route. On this platform contact is exchanged in-app via chat. PII lives only
 * on the self endpoints (UserResource) and the admin detail view
 * (AdminUserResource). These tests pin that contract.
 */

it('does not expose the agent contact on a public listing', function () {
    $agent = User::factory()->create(['email' => 'agent@example.com', 'phone' => '699000111']);
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.user.id', $agent->uuid)
        ->assertJsonMissingPath('data.user.email')
        ->assertJsonMissingPath('data.user.phone')
        ->assertJsonMissingPath('data.user.phone_code')
        ->assertJsonMissingPath('data.user.email_verified_at')
        ->assertJsonMissingPath('data.user.social_provider');
});

it('does not expose either party contact on a visit', function () {
    $renter = User::factory()->create(['email' => 'renter@example.com', 'phone' => '699111222']);
    $agent = User::factory()->create(['email' => 'agent@example.com', 'phone' => '699333444']);
    $visit = Visit::factory()->pending()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);

    // Renter views the agent.
    $this->actingAs($renter)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk()
        ->assertJsonPath('data.agent.id', $agent->uuid)
        ->assertJsonMissingPath('data.agent.email')
        ->assertJsonMissingPath('data.agent.phone');

    // Agent views the renter — the trust-signal-enriched shape still omits contact.
    $this->actingAs($agent)->getJson("/api/v1/visits/{$visit->uuid}")
        ->assertOk()
        ->assertJsonPath('data.renter.id', $renter->uuid)
        ->assertJsonPath('data.renter.identity_verified', false)
        ->assertJsonMissingPath('data.renter.email')
        ->assertJsonMissingPath('data.renter.phone');
});

it('does not expose the reviewer contact on public agent reviews', function () {
    $renter = User::factory()->create(['email' => 'reviewer@example.com']);
    $agent = User::factory()->create();
    $visit = Visit::factory()->bothConfirmed()->create(['renter_id' => $renter->id, 'agent_id' => $agent->id]);
    Review::factory()->create([
        'visit_id' => $visit->id,
        'reviewer_id' => $renter->id,
        'agent_id' => $agent->id,
        'is_visible' => true,
    ]);

    $this->getJson("/api/v1/agents/{$agent->uuid}/reviews")
        ->assertOk()
        ->assertJsonMissingPath('data.0.reviewer.email')
        ->assertJsonMissingPath('data.0.reviewer.phone');
});

it('does not expose the sender contact in chat messages', function () {
    $sender = User::factory()->create(['email' => 'sender@example.com', 'phone' => '699555666']);
    $receiver = User::factory()->create();
    $conversation = Conversation::factory()->create();
    $conversation->participants()->createMany([
        ['user_id' => $sender->id],
        ['user_id' => $receiver->id],
    ]);
    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'sender_id' => $sender->id,
    ]);

    $this->actingAs($receiver)->getJson("/api/v1/conversations/{$conversation->uuid}/messages")
        ->assertOk()
        ->assertJsonMissingPath('data.0.sender.email')
        ->assertJsonMissingPath('data.0.sender.phone');
});

it('still exposes the user own contact on the self endpoint', function () {
    $user = User::factory()->create(['email' => 'self@example.com', 'phone' => '699777888']);

    $this->actingAs($user)->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.email', 'self@example.com')
        ->assertJsonPath('data.phone', '699777888');
});
