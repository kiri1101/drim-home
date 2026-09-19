<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

/**
 * Listing (market activity) management is owner-only. Public browsing and
 * single-listing views are deliberately not gated here — they run on public
 * routes with their own active-status checks in the controller.
 */
class MarketActivityPolicy
{
    use FreezesPublishedContent;

    /**
     * Owners may edit their own listings — but **not while they are live**.
     *
     * This replaces the narrower rule from #80, which denied edits to an ACTIVE
     * listing only while the agent's publishing rights were withdrawn. That is now
     * a special case of the general one, so the clause is gone rather than
     * duplicated.
     */
    public function update(User $user, MarketActivity $listing): Response|bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return $listing->status === MarketActivityStatus::ACTIVE
            ? $this->deniedBecausePublished('listing')
            : true;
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

    /**
     * Marking a home rented or sold is bookkeeping about the agent's own
     * listing, so it needs ownership and nothing else (#53). Deliberately not
     * gated on publishing rights: an agent whose publishing was revoked must
     * still be able to say a home is taken.
     */
    public function conclude(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    /**
     * Deleting a live listing is the same problem as editing one, in its most
     * complete form: a renter holding a booking would find the thing they booked
     * simply gone. Unpublish first.
     */
    public function delete(User $user, MarketActivity $listing): Response|bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return $listing->status === MarketActivityStatus::ACTIVE
            ? $this->deniedBecausePublished('listing')
            : true;
    }
}
