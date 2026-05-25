<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Rate limiting (audit S3). Counters reset between tests because the global
 * beforeEach in Pest.php flushes the array cache the limiter writes to.
 */

it('throttles sensitive report submissions after 5 per minute', function () {
    $reporter = User::factory()->create();
    $targets = User::factory()->count(6)->create();

    foreach ($targets as $index => $target) {
        $response = $this->actingAs($reporter)->postJson('/api/v1/reports', [
            'target_type' => 'user',
            'target_id' => $target->uuid,
            'reason' => 'scam',
        ]);

        if ($index < 5) {
            $response->assertCreated();
        } else {
            $response->assertStatus(429);
        }
    }
});

it('applies the 60/min baseline limiter to authenticated requests', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/visits')
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', '60');
});

it('applies the 60/min per-IP limiter to the public webhook', function () {
    // Signature verification fails closed (403) on an empty payload, but the
    // throttle middleware still stamps its headers on the way out.
    $this->postJson('/api/v1/payments/webhook', [])
        ->assertHeader('X-RateLimit-Limit', '60');
});
