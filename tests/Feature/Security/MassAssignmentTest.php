<?php

declare(strict_types=1);

use App\Enums\ProfileStatus;
use App\Models\Country;
use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\UserModerationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('ignores a status key passed to fill', function () {
    $user = User::factory()->create();
    $profile = $user->profile;
    $profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $profile->fill(['status' => ProfileStatus::ACTIVE->value, 'bio' => 'still suspended']);
    $profile->save();

    expect($profile->fresh()->status)->toBe(ProfileStatus::SUSPENDED)
        ->and($profile->fresh()->bio)->toBe('still suspended');
});

it('ignores a country_id key passed to fill', function () {
    $user = User::factory()->create();
    $profile = $user->profile;
    $original = $profile->country_id;
    $other = Country::firstWhere('iso_code', 'TD');

    $profile->fill(['country_id' => $other->id, 'bio' => 'unchanged country']);
    $profile->save();

    expect($profile->fresh()->country_id)->toBe($original);
});

it('does not mass-assign status or country_id on create', function () {
    $country = Country::firstWhere('iso_code', 'TD');

    $profile = new Profile;
    $profile->fill([
        'status' => ProfileStatus::SUSPENDED->value,
        'country_id' => $country->id,
        'active_name' => 'personal',
        'tz' => 'Africa/Douala',
    ]);

    expect($profile->status)->toBeNull()
        ->and($profile->country_id)->toBeNull()
        ->and($profile->tz)->toBe('Africa/Douala');
});

it('does not let a suspended user self-reactivate through the profile endpoint', function () {
    $user = User::factory()->create();
    $user->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $this->actingAs($user)->patchJson('/api/v1/profile', [
        'status' => ProfileStatus::ACTIVE->value,
    ]);

    expect($user->profile->fresh()->status)->toBe(ProfileStatus::SUSPENDED);
});

it('still suspends and reactivates through the moderation service', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $target = User::factory()->create();

    $service = app(UserModerationService::class);

    $service->suspend($target, $admin, 'spam');
    expect($target->profile->fresh()->status)->toBe(ProfileStatus::SUSPENDED);

    $service->reactivate($target, $admin);
    expect($target->profile->fresh()->status)->toBe(ProfileStatus::ACTIVE);
});

it('still sets country and active status when registering', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    $response->assertCreated();

    $profile = User::where('email', 'ada@example.com')->firstOrFail()->profile;

    expect($profile->status)->toBe(ProfileStatus::ACTIVE)
        ->and($profile->country_id)->not->toBeNull();
});
