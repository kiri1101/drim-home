<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

/**
 * Reviews are public once visible. A hidden review (moderated out of the
 * public listing) stays readable to the people directly involved — its author
 * and the reviewed agent — plus admins for moderation.
 */
class ReviewPolicy
{
    public function view(User $user, Review $review): bool
    {
        return $review->is_visible
            || $review->reviewer_id === $user->id
            || $review->agent_id === $user->id
            || $user->hasRole('admin');
    }
}
