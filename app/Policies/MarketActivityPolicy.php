<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MarketActivity;
use App\Models\User;

/**
 * Listing (market activity) management is owner-only. Public browsing and
 * single-listing views are deliberately not gated here — they run on public
 * routes with their own active-status checks in the controller.
 */
class MarketActivityPolicy
{
    public function update(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    /**
     * Ownership *and* clearance to publish. The `agent.approved` middleware on the
     * route gives the caller a specific error code; this is the backstop, so any
     * future call site reaching `authorize('publish', …)` inherits the rule even
     * if someone forgets the middleware — the failure mode that produced #25.
     */
    public function publish(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id
            && $user->profile?->publishing_enabled_at !== null;
    }

    public function archive(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    public function delete(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }
}
