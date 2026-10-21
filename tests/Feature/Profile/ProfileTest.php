<?php

declare(strict_types=1);

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Events\Grants\ProfileCompleted;
use App\Models\Location;
use App\Models\Media;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/**
 * Give the profile an uploaded avatar. Since #135 completion needs media, not
 * a URL; uploading one is covered in AvatarUploadTest, so this attaches the row
 * these tests need without going through the endpoint.
 */
function giveProfileAnAvatar(Profile $profile): void
{
    $media = Media::factory()->create([
        'mediable_type' => Profile::class,
        'mediable_id' => $profile->id,
    ]);

    $profile->forceFill(['avatar_media_id' => $media->id])->save();
}

it('requires authentication to view the profile', function () {
    $this->getJson('/api/v1/profile')->assertUnauthorized();
});

it('returns the authenticated user\'s own profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.id', $user->profile->uuid)
        ->assertJsonPath('data.is_complete', false)
        ->assertJsonPath('data.referral_code', $user->profile->referral_code)
        ->assertJsonStructure(['data' => ['username', 'tz', 'country', 'profile_completed_at']]);
});

it('updates editable profile fields', function () {
    $user = User::factory()->create();
    $this->seed(LocationSeeder::class);
    $bonapriso = Location::query()->where('name', 'Bonapriso')->valueOrFail('uuid');
    $akwa = Location::query()->where('name', 'Akwa')->valueOrFail('uuid');

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', [
            'bio' => 'Seasoned agent covering Douala.',
            'agency_name' => 'Littoral Homes',
            'zone_coverage' => [$bonapriso, $akwa],
            'years_experience' => 7,
            'active_name' => ProfileActiveName::BUSINESS->value,
        ])
        ->assertOk()
        ->assertJsonPath('data.agency_name', 'Littoral Homes')
        ->assertJsonPath('data.years_experience', 7);

    expect($user->profile->fresh())
        ->bio->toBe('Seasoned agent covering Douala.')
        ->zone_coverage->toBe([$bonapriso, $akwa])
        ->active_name->toBe(ProfileActiveName::BUSINESS);
});

it('rejects invalid profile input', function (array $payload, string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field);
})->with([
    'bad timezone' => [['tz' => 'Mars/Phobos'], 'tz'],
    'non-integer experience' => [['years_experience' => 'lots'], 'years_experience'],
    'short username' => [['username' => 'ab'], 'username'],
    'illegal username chars' => [['username' => 'no spaces!'], 'username'],
    'unknown active_name' => [['active_name' => 'nickname'], 'active_name'],
]);

it('cannot change moderation status through the profile endpoint', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', [
            'status' => ProfileStatus::SUSPENDED->value,
            'bio' => 'hello',
        ])
        ->assertOk();

    expect($user->profile->fresh()->status)->toBe(ProfileStatus::ACTIVE);
});

it('dispatches ProfileCompleted once when the profile first becomes complete', function () {
    Event::fake([ProfileCompleted::class]);
    $user = User::factory()->create();
    giveProfileAnAvatar($user->profile);

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', [
            'bio' => 'Complete bio.',
            'business_phone' => '690000000',
        ])
        ->assertOk()
        ->assertJsonPath('data.is_complete', true);

    expect($user->profile->fresh()->profile_completed_at)->not->toBeNull();
    Event::assertDispatched(ProfileCompleted::class, 1);
});

it('does not re-dispatch ProfileCompleted on a profile that is already complete', function () {
    $user = User::factory()->create();
    $profile = $user->profile;
    // profile_completed_at is intentionally not mass-assignable, so set it directly.
    giveProfileAnAvatar($profile);
    $profile->bio = 'Already complete.';
    $profile->business_phone = '690000000';
    $profile->profile_completed_at = now();
    $profile->save();

    Event::fake([ProfileCompleted::class]);

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', ['bio' => 'Edited again.'])
        ->assertOk();

    Event::assertNotDispatched(ProfileCompleted::class);
});

it('notifies the user when their profile is completed', function () {
    $user = User::factory()->create();
    giveProfileAnAvatar($user->profile);

    expect($user->notifications()->count())->toBe(0);

    $this->actingAs($user)
        ->patchJson('/api/v1/profile', [
            'bio' => 'Complete bio.',
            'business_phone' => '690000000',
        ])
        ->assertOk();

    expect($user->notifications()->count())->toBe(1);
});
