<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\User;

/**
 * Listing (market activity) management is owner-only. Public browsing and
 * single-listing views are deliberately not gated here — they run on public
 * routes with their own active-status checks in the controller.
 */
class MarketActivityPolicy
{
    /**
     * Owners may edit their listings — except a **live** one while their publishing
     * rights are withdrawn.
     *
     * Without this, an agent under investigation could rewrite the price, contact
     * details or photos of a listing renters can still see, after a reviewer had
     * already looked at it. "Leave the listings up while we review" only means
     * something if what renters see stays the thing that was reviewed. Drafts stay
     * editable, so the agent can still work on and respond about their inventory.
     */
    public function update(User $user, MarketActivity $listing): bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return $listing->status !== MarketActivityStatus::ACTIVE
            || $user->profile?->publishing_enabled_at !== null;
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
