<?php

declare(strict_types=1);

namespace App\Services\Profile;

use App\Events\Grants\ProfileCompleted;
use App\Models\Profile;
use App\Models\User;

class ProfileService
{
    /**
     * Apply a partial update to the user's profile and, the first time the
     * profile crosses the completion threshold, stamp profile_completed_at and
     * dispatch ProfileCompleted (which the grant + notification listeners
     * observe). Only mass-assignable fields are written; status, country, and
     * referral_code are intentionally excluded from the Fillable set.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): Profile
    {
        $profile = $user->profile;

        $profile->fill($data);

        $profile->save();

        $this->markCompletionIfReached($user, $profile);

        return $profile;
    }

    /**
     * Stamp profile_completed_at and fire ProfileCompleted the first time a
     * profile crosses the threshold.
     *
     * Public because the avatar is uploaded on its own endpoint since #135: if
     * completion were only ever judged on PATCH /profile, an agent who writes
     * their bio first and uploads their photo last would never cross it, and
     * the grant that completion earns would never be issued.
     *
     * One-way on purpose. Removing the avatar afterwards does not un-complete
     * the profile, because the grant it earned is not clawed back either.
     */
    public function markCompletionIfReached(User $user, ?Profile $profile = null): void
    {
        $profile ??= $user->profile;

        if ($profile->profile_completed_at !== null || ! $this->isComplete($profile)) {
            return;
        }

        $profile->forceFill(['profile_completed_at' => now()])->save();

        ProfileCompleted::dispatch($user);
    }

    /**
     * The completion threshold mirrors the ProfileCompleted contract: a bio, an
     * avatar, and a reachable business phone together signal a profile that is
     * useful to other users on the platform.
     */
    private function isComplete(Profile $profile): bool
    {
        return filled($profile->bio)
            && $profile->avatar_media_id !== null
            && filled($profile->business_phone);
    }
}
