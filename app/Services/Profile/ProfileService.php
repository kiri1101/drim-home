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

        $justCompleted = $profile->profile_completed_at === null && $this->isComplete($profile);

        if ($justCompleted) {
            $profile->profile_completed_at = now();
        }

        $profile->save();

        if ($justCompleted) {
            ProfileCompleted::dispatch($user);
        }

        return $profile;
    }

    /**
     * The completion threshold mirrors the ProfileCompleted contract: a bio, an
     * avatar, and a reachable business phone together signal a profile that is
     * useful to other users on the platform.
     */
    private function isComplete(Profile $profile): bool
    {
        return filled($profile->bio)
            && filled($profile->avatar_url)
            && filled($profile->business_phone);
    }
}
