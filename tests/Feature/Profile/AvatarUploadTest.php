<?php

declare(strict_types=1);

use App\Events\Grants\ProfileCompleted;
use App\Jobs\ProcessMediaUpload;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    Queue::fake([ProcessMediaUpload::class]);
});

function avatarFile(string $name = 'me.jpg', int $kilobytes = 200): UploadedFile
{
    return UploadedFile::fake()->image($name, 600, 600)->size($kilobytes);
}

it('uploads an avatar through the media pipeline', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])
        ->assertOk();

    $media = Media::query()->firstOrFail();
    expect($response->json('data.avatar.id'))->toBe($media->uuid)
        ->and($user->profile->refresh()->avatar_media_id)->toBe($media->id);

    Storage::disk('local')->assertExists($media->url);
    expect(Storage::disk('public')->allFiles())->toBe([]);
    Queue::assertPushed(ProcessMediaUpload::class);
});

it('replaces the previous avatar rather than collecting them', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile('first.jpg')])->assertOk();
    $first = Media::query()->firstOrFail();

    $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile('second.jpg')])->assertOk();

    expect(Media::query()->count())->toBe(1);
    expect(Media::query()->whereKey($first->id)->exists())->toBeFalse();
    Storage::disk('local')->assertMissing($first->url);
});

it('removes the avatar on request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])->assertOk();
    $media = Media::query()->firstOrFail();

    $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertOk();

    expect($user->profile->refresh()->avatar_media_id)->toBeNull()
        ->and(Media::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($media->url);
});

it('refuses a file that is not an image', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('avatar');

    expect(Media::query()->count())->toBe(0);
});

it('refuses an oversized image', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile('huge.jpg', 6000)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('avatar');
});

it('requires authentication', function () {
    $this->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])->assertUnauthorized();
});

it('ignores an avatar URL sent to the profile endpoint', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['avatar_url' => 'https://tracker.example/pixel.png', 'bio' => 'Around Douala.'])
        ->assertOk();

    expect($response->json('data.avatar'))->toBeNull()
        ->and($response->json('data'))->not->toHaveKey('avatar_url')
        ->and($response->getContent())->not->toContain('tracker.example');
});

it('shows the avatar on the public agent profile', function () {
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    $this->actingAs($agent)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])->assertOk();

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.profile.avatar.id', Media::query()->value('uuid'));
});

it('completes a profile when the avatar is the last piece', function () {
    Event::fake([ProfileCompleted::class]);

    $user = User::factory()->create();
    $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['bio' => 'Ten years around Douala.', 'business_phone' => '600000000'])
        ->assertOk();
    expect($user->profile->refresh()->profile_completed_at)->toBeNull();

    $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])->assertOk();

    expect($user->profile->refresh()->profile_completed_at)->not->toBeNull();
    Event::assertDispatched(ProfileCompleted::class);
});

it('does not un-complete a profile when the avatar is removed', function () {
    $user = User::factory()->create();
    $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['bio' => 'Ten years around Douala.', 'business_phone' => '600000000'])
        ->assertOk();
    $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => avatarFile()])->assertOk();

    $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertOk();

    expect($user->profile->refresh()->profile_completed_at)->not->toBeNull();
});
