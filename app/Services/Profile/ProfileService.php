<?php

declare(strict_types=1);

namespace App\Services\Profile;

use App\Events\Grants\ProfileCompleted;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    private const ACCOUNT_FIELDS = ['first_name', 'last_name', 'phone', 'phone_code'];

    public function update(User $user, array $data): Profile
    {
        $profile = $user->profile;

        DB::transaction(function () use ($user, $profile, $data): void {
            $this->updateAccount($user, Arr::only($data, self::ACCOUNT_FIELDS));

            $profile->fill(Arr::except($data, self::ACCOUNT_FIELDS))->save();
        });

        $this->markCompletionIfReached($user, $profile);

        return $profile;
    }

    private function updateAccount(User $user, array $data): void
    {
        $user->fill($data);

        if ($user->isDirty(['phone', 'phone_code'])) {
            $user->phone_verified_at = null;
        }

        $user->save();
    }

    public function markCompletionIfReached(User $user, ?Profile $profile = null): void
    {
        $profile ??= $user->profile;

        if ($profile->profile_completed_at !== null || ! $this->isComplete($profile)) {
            return;
        }

        $profile->forceFill(['profile_completed_at' => now()])->save();

        ProfileCompleted::dispatch($user);
    }

    private function isComplete(Profile $profile): bool
    {
        return filled($profile->bio)
            && $profile->avatar_media_id !== null
            && filled($profile->business_phone);
    }
}
