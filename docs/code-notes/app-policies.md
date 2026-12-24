# Notes: app/policies

## `app/Policies/Concerns/FreezesPublishedContent.php`

**`FreezesPublishedContent`**

The rule behind #102: **live content is read-only.**

To change a published listing an agent unpublishes it, edits, and publishes
again. The lock itself is not the point — routing every content change back
through `publish` is, because that path already re-checks publishing clearance
(#80) and the listing quota (#101). A content change becomes a
re-authorisation instead of a silent write.

It matters more here than on most marketplaces: under Pure SaaS the visit fee
is cash, agent to renter, with no escrow to reverse. The bait-and-switch —
publish something attractive, collect bookings, swap in the bait — is an
ordinary attack, and a renter's only protection is that what they booked is
what they turn up to.

**`propertyIsLive()`**

Whether anything renters can currently see depends on this property.

Media hangs off the **property**, and the renter-facing payload embeds the
whole property — title, rooms, location, amenities, photos. Freezing only
the listing would leave an agent free to swap every photo and rewrite the
title through `PATCH /properties/{property}`, so the bait-and-switch would
walk straight through the property while the listing sat "locked".

`exists()` rather than a count: the question is binary, and a property with
one live listing among ten is exactly as frozen as one with ten.

**`deniedBecausePublished()`**

A refusal the client can act on.

Carries a code rather than relying on the message, because the useful
response to this is a specific prompt — "unpublish to edit" — and a client
cannot distinguish that from "this is not yours" if both arrive as a bare
403.

Public and static so `MediaService` gives the same refusal when the
freeze is checked again under the property's lock (#243).

## `app/Policies/MarketActivityPolicy.php`

**`MarketActivityPolicy`**

Listing (market activity) management is owner-only. Public browsing and
single-listing views are deliberately not gated here — they run on public
routes with their own active-status checks in the controller.

**`update()`**

Owners may edit their own listings — but **not while they are live**.

This replaces the narrower rule from #80, which denied edits to an ACTIVE
listing only while the agent's publishing rights were withdrawn. That is now
a special case of the general one, so the clause is gone rather than
duplicated.

**`publish()`**

Ownership *and* clearance to publish. The `agent.approved` middleware on the
route gives the caller a specific error code; this is the backstop, so any
future call site reaching `authorize('publish', …)` inherits the rule even
if someone forgets the middleware — the failure mode that produced #25.

**`conclude()`**

Marking a home rented or sold is bookkeeping about the agent's own
listing, so it needs ownership and nothing else (#53). Deliberately not
gated on publishing rights: an agent whose publishing was revoked must
still be able to say a home is taken.

**`delete()`**

Deleting a live listing is the same problem as editing one, in its most
complete form: a renter holding a booking would find the thing they booked
simply gone. Unpublish first.

## `app/Policies/MediaPolicy.php`

**`MediaPolicy`**

Media is polymorphic — attached to either a Property directly or to a
MarketActivity (which belongs to a property). Either way authorization
resolves back to the owning property's agent.

**`update()`**

Setting a new primary photo on a live listing changes the first thing a
renter sees, so it is frozen with everything else (#102).

**`guard()`**

Ownership first, then the freeze — in that order, so someone else's media
returns a bare 403 rather than confirming it exists by explaining that it is
published.

**`resolveOwnerProperty()`**

Resolve the owning Property from a media item, regardless of morph type.

## `app/Policies/MessagePolicy.php`

**`MessagePolicy`**

Messages can only be edited or deleted by their original sender. Whether the
action is then valid (e.g. only text messages are editable) is a business
rule enforced in ChatService, not here.

## `app/Policies/PropertyPolicy.php`

**`PropertyPolicy`**

A property is fully owned by the agent who created it. Viewing, updating,
deleting, and attaching media are all gated on ownership; there is no shared
or delegated access today.

**`update()`**

Frozen while **any** listing on this property is live (#102).

This is also the gate on attaching media — `MediaController::store()`
authorizes `update` against the property — so one rule stops both the title
being rewritten and the photos being swapped underneath a live listing.

## `app/Policies/ReviewPolicy.php`

**`ReviewPolicy`**

Reviews are public once visible. A hidden review (moderated out of the
public listing) stays readable to the people directly involved — its author
and the reviewed agent — plus admins for moderation.

## `app/Policies/SearchPreferencePolicy.php`

**`SearchPreferencePolicy`**

Search preferences are private to the user who created them.

## `app/Policies/VisitPolicy.php`

**`VisitPolicy`**

A visit is a two-party record (renter + agent). Either party may view,
cancel, or confirm attendance; only the agent accepts a request (#129), and
disputes are renter-only, mirroring the off-platform settlement model where
only the paying renter can escalate. Admin dispute resolution is gated by
the `role:admin` middleware, not this policy.
