<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Enums\MarketActivityStatus;
use App\Models\Property;
use Illuminate\Auth\Access\Response;

/**
 * The rule behind #102: **live content is read-only.**
 *
 * To change a published listing an agent unpublishes it, edits, and publishes
 * again. The lock itself is not the point — routing every content change back
 * through `publish` is, because that path already re-checks publishing clearance
 * (#80) and the listing quota (#101). A content change becomes a
 * re-authorisation instead of a silent write.
 *
 * It matters more here than on most marketplaces: under Pure SaaS the visit fee
 * is cash, agent to renter, with no escrow to reverse. The bait-and-switch —
 * publish something attractive, collect bookings, swap in the bait — is an
 * ordinary attack, and a renter's only protection is that what they booked is
 * what they turn up to.
 */
trait FreezesPublishedContent
{
    /**
     * Whether anything renters can currently see depends on this property.
     *
     * Media hangs off the **property**, and the renter-facing payload embeds the
     * whole property — title, rooms, location, amenities, photos. Freezing only
     * the listing would leave an agent free to swap every photo and rewrite the
     * title through `PATCH /properties/{property}`, so the bait-and-switch would
     * walk straight through the property while the listing sat "locked".
     *
     * `exists()` rather than a count: the question is binary, and a property with
     * one live listing among ten is exactly as frozen as one with ten.
     */
    protected function propertyIsLive(?Property $property): bool
    {
        return $property !== null
            && $property->marketActivities()
                ->where('status', MarketActivityStatus::ACTIVE->value)
                ->exists();
    }

    /**
     * A refusal the client can act on.
     *
     * Carries a code rather than relying on the message, because the useful
     * response to this is a specific prompt — "unpublish to edit" — and a client
     * cannot distinguish that from "this is not yours" if both arrive as a bare
     * 403.
     */
    protected function deniedBecausePublished(string $what): Response
    {
        return Response::deny(
            "This {$what} is live and cannot be changed. Unpublish the listing first, make your changes, then publish it again.",
            'CONTENT_IS_PUBLISHED',
        );
    }
}
