<?php

declare(strict_types=1);

namespace App\Services\Profile;

use App\Events\Grants\ProfileCompleted;
use App\Models\Profile;
use App\Models\User;

class ProfileService
{
    public function update(User $user, array $data): Profile
    {
        $profile = $user->profile;

        $profile->fill($data);

        $profile->save();

        $this->markCompletionIfReached($user, $profile);

        return $profile;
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
