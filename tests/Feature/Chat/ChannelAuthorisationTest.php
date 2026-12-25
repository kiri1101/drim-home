<?php

declare(strict_types=1);

use App\Enums\ProfileStatus;
use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const SOCKET_ID = '1234.5678';

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'channel-key',
        'broadcasting.connections.reverb.secret' => 'channel-secret',
        'broadcasting.connections.reverb.app_id' => 'channel-app',
    ]);
    require base_path('routes/channels.php');

    $this->participant = User::factory()->create();
    $this->conversation = Conversation::factory()->create();
    $this->conversation->participants()->create(['user_id' => $this->participant->id]);
    $this->channel = 'private-conversation.'.$this->conversation->uuid;

    $this->join = fn (?User $user, ?string $channel = null): TestResponse => $this
        ->withHeaders($user ? ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken] : [])
        ->postJson('/api/v1/broadcasting/auth', ['socket_id' => SOCKET_ID, 'channel_name' => $channel ?? $this->channel]);
});

it('signs the channel for a participant who sends an API token', function () {
    $signature = hash_hmac('sha256', SOCKET_ID.':'.$this->channel, 'channel-secret');

    ($this->join)($this->participant)
        ->assertSuccessful()
        ->assertExactJson(['auth' => 'channel-key:'.$signature]);
});

it('refuses a stranger to the conversation', function () {
    ($this->join)(User::factory()->create())->assertForbidden();
});

it('refuses a participant who left the conversation', function () {
    $this->conversation->participants()->where('user_id', $this->participant->id)->delete();

    ($this->join)($this->participant)->assertForbidden();
});

it('refuses a suspended participant', function () {
    $this->participant->profile()->firstOrCreate()->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    ($this->join)($this->participant)
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
});

it('refuses a request without a token', function () {
    ($this->join)(null)->assertUnauthorized();
});

it('signs the personal channel for its owner only', function (bool $own, int $status) {
    $owner = $own ? $this->participant : User::factory()->create();

    ($this->join)($this->participant, 'private-App.Models.User.'.$owner->id)->assertStatus($status);
})->with([
    'own channel' => [true, 200],
    'channel of someone else' => [false, 403],
]);
