<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SearchPreference;
use App\Models\User;

/**
 * Search preferences are private to the user who created them.
 */
class SearchPreferencePolicy
{
    public function view(User $user, SearchPreference $searchPreference): bool
    {
        return $user->id === $searchPreference->user_id;
    }

    public function update(User $user, SearchPreference $searchPreference): bool
    {
        return $user->id === $searchPreference->user_id;
    }

    public function delete(User $user, SearchPreference $searchPreference): bool
    {
        return $user->id === $searchPreference->user_id;
    }
}
