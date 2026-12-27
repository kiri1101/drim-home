# Notes: app/http

## `app/Http/Controllers/HomeController.php`

The home page of the API. `resources/home/README.md` covers its figure.

**`$mayReadDocs = Route::has('scramble.docs.ui') && Gate::allows('viewApiDocs');`**

Both checks are needed. The route is missing in production, where `route()`
would throw. On a test server the route exists but only an admin may open it,
so other visitors would follow the link to an error.

**`trans('home.rooms', [], 'fr')`**

The page is in French whatever `APP_LOCALE` says, as the rest of the page is.

**`'scriptVersion' => filemtime(...)`**

Changes the script's address after each build, so browsers don't keep an old one.

## `app/Http/Controllers/Api/V1/Admin/AdminAgentPublishingController.php`

**`revoke()`**

Withdraw an agent's publishing rights.

The response carries the agent's upcoming visits, because an admin acting on
a fraud report should not have to go looking to discover that renters are
due to meet this agent in the next few days. They are reported, never
cancelled — see the service for why.

**`restore()`**

Give publishing rights back. Does not republish anything that was pulled.

## `app/Http/Controllers/Api/V1/Admin/AdminCampaignController.php`

**`index()`**

List every automatic offer (active and inactive) with grant counts. Promotions have their
own routes, in `AdminPromotionController`.

**`update()`**

Edit-only update: activation, scheduling window, config merge-patch.

## `app/Http/Controllers/Api/V1/Admin/AdminGrantController.php`

**`store()`**

Manually issue a free plan grant to a user (support/comp upgrades). The
reason is mandatory so the audit trail explains the freebie.

**`forUser()`**

List a user's grants, newest first.

## `app/Http/Controllers/Api/V1/Admin/AdminMetricsController.php`

**`overview()`**

Admin dashboard overview: a single aggregate snapshot of users, moderation
queues, subscriptions, grants, and revenue.

## `app/Http/Controllers/Api/V1/Admin/AdminNotificationTypeController.php`

**`index()`**

List every notification type (active and disabled).

**`update()`**

Edit a type's copy, category, or global on/off state. Disabling a type
suppresses it for every user (the delivery gate checks is_active).

**`$this->registry->forget();`**

The registry memoizes per request; drop it so anything sending a
notification later in this same request sees the new channels.

## `app/Http/Controllers/Api/V1/Admin/AdminPlanController.php`

**`AdminPlanController`**

Read and edit what each plan entitles its subscribers to.

Plan feature values were seed-only until now: changing an allowance meant a
deploy or a tinker session. That was tolerable while nothing enforced them,
and stopped being tolerable once {@see ListingQuotaService}
turned `max_active_listings` into a rule agents actually hit.

**`index()`**

Every plan with its currency and its feature values.

**`updateFeature()`**

Set one feature's value on one plan, creating the pivot row when the plan
did not previously carry the feature (which is how a feature is granted to
a tier that never had it).

The gate is flushed because it memoizes `{plan}:{feature}` for the life of
the request; a caller later in this same request would otherwise read the
pre-write value.

**`'from' => $previous === null ? null : json_decode($previous, true, flags: JSON_THROW_ON_E…`**

Decoded rather than raw JSON text: the trail is read by humans
during an incident, and `"true"` vs `true` is exactly the kind
of ambiguity that wastes their time.

## `app/Http/Controllers/Api/V1/Admin/AdminPlatformSettingController.php`

**`index()`**

List every tunable setting with its effective value and override state.

**`update()`**

Set or clear a setting's override. A null `value` reverts to the config
default. Busts the read cache and audits the before/after.

## `app/Http/Controllers/Api/V1/Admin/AdminUserController.php`

**`index()`**

Paginated user directory with search (name/email/phone) and filters by
role, profile status, and identity-verification state.

**`->with(['roles', 'profile', 'trustScore', 'subscriptions.plan', 'grants.plan'])`**

subscriptions.plan and grants.plan are loaded because
AdminUserResource resolves each agent's listing allowance, which
walks the effective-plan chain. withCount saves a second query per
row on top of that (#102).

**`->when($request->validated('search'), fn ($query, $search) => $query->search($search))`**

One concatenated ILIKE rather than four OR'd ones, so the
`users_search_trgm_index` GIN index can serve it (#34). Four
separate leading-wildcard ILIKEs could not use any index and
sequentially scanned the largest table on every keystroke.

**`show()`**

Full detail for one user, including trust breakdown and subscriptions.

## `app/Http/Controllers/Api/V1/Admin/AuditLogController.php`

**`index()`**

Admin: the mutating-action audit trail, newest first. Optional filters by
action slug and by the acting admin's uuid.

## `app/Http/Controllers/Api/V1/Agent/PublicAgentController.php`

**`PublicAgentController`**

The agent profile a renter reaches from a listing (#134).

Public, and therefore built on PublicUserResource: contact is exchanged in
chat and never surfaced cross-user.

**`show()`**

An agent's public profile: who they are, their trust score, and how many
listings they have live.

**`listings()`**

That agent's live listings, geo-fenced exactly like browsing.

**`assertPubliclyVisible()`**

404 for anyone without a public profile — someone who is not an agent, or
an agent not cleared to publish (awaiting identity approval, or revoked).

A 404 rather than a 403: a distinguishable refusal would turn this route
into a way to ask whether an account exists. It also keeps the profile in
step with the listings, which are already gone in both cases.

## `app/Http/Controllers/Api/V1/Auth/AuthController.php`

**`AuthController`**

Handles standard email/password authentication endpoints.

**`register()`**

Register a new user account.

**`registerAgent()`**

Register an agent account.

Its own route rather than a flag on `register`, so the two funnels can
diverge as agent-specific requirements land, and so the role is decided by
the endpoint rather than by the payload (audit #25 [SEC-13]).

The account is created with the agent role immediately — the agent gets a
dashboard and can prepare listings straight away — but with
`publishing_enabled_at` null, so nothing reaches a renter until an admin
approves their identity.

**`login()`**

Authenticate an existing user.

**`logout()`**

Revoke the current authentication token.

**`me()`**

Return the currently authenticated user.

## `app/Http/Controllers/Api/V1/Auth/EmailChangeController.php`

**`EmailChangeController`**

Changing the address an account signs in with.

The confirm and cancel endpoints are public for the same reason as email
verification: they are opened from an inbox, and the temporary signature is the
credential. Both redirect to the SPA rather than returning JSON.

**`request()`**

Stage a change. Deliberately reachable without a confirmed address, so a
user who mistyped their email at registration can correct it — gating this
behind `verified.email` would strand them permanently.

**`backToFrontend()`**

The client's French page for the change's outcome (#223).

## `app/Http/Controllers/Api/V1/Auth/EmailVerificationController.php`

**`EmailVerificationController`**

Email-address confirmation. The verify endpoint is public because it is reached
by clicking a link in an inbox, where no bearer token is available — possession
of the signed link is itself the proof, since it was delivered to the address
being confirmed.

**`verify()`**

Confirm an address from the emailed link, then hand the user back to the SPA.

Every failure path redirects with a status rather than returning JSON: this
URL is opened by a mail client, so a raw 403 body would be shown to a human.
The signature is validated here rather than by the `signed` middleware for
the same reason — the middleware aborts, and we want to redirect.

**`if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {`**

hash_equals: the comparison is against a value taken from the URL, so
it is attacker-influenced even though a valid signature is required first.

**`resend()`**

Re-send the link. Reachable without a verified address (that is the point),
so it sits outside the verified-email route group and carries the tighter
`throttle:sensitive` limit instead.

**`backToFrontend()`**

The redirect target is built entirely from config — no request input reaches
it, so there is no open-redirect surface here.

## `app/Http/Controllers/Api/V1/Auth/PasswordController.php`

**`PasswordController`**

Password recovery, and setting a first password on an account that has none.

Built on Laravel's password broker rather than the signed-link pattern used for
email verification and email change. Those links are idempotent — confirming an
address twice is harmless — so a replayable signed URL is acceptable. A reset
link grants control of the account, and a signed URL stays valid until it
expires for anyone who obtains it (a forwarded mail, a shared inbox, browser
history). The broker stores a hashed token and consumes it on use.

**`forgot()`**

Request a reset link.

Always answers the same way, whatever the outcome. Reporting "no account
with that address" would make this a free account-existence oracle for
anyone with a list of emails — the same class of leak the login timing fix
closed in audit SEC-9.

**`reset()`**

Complete a reset using the emailed token.

**`throw new BusinessRuleException(`**

One message for an expired, already-used, or forged token. Telling
them which would confirm whether the address has an account.

**`set()`**

Set a first password on an account that signs in through a social provider.

Restricted to accounts with no password. Allowing it to overwrite an
existing one would be a password change with no re-authentication — anyone
holding a stolen session could lock the owner out. Those accounts use the
reset flow, which proves control of the mailbox.

**`endAllSessions()`**

Revoke every access token and tell the owner.

A reset is the one moment the platform knows an account may have been
compromised, so it is also the moment to evict anyone already inside. The
notice goes to the verified address, which reaches the real owner even when
the person who just reset the password is not them.

## `app/Http/Controllers/Api/V1/Auth/SessionController.php`

**`SessionController`**

Manages active Sanctum sessions (personal_access_tokens) for the authenticated user.

**`index()`**

List the user's active sessions.

**`destroy()`**

Revoke a specific session by its token id. Revoking the current token is
permitted — it is equivalent to logging out from this device.

**`logoutEverywhere()`**

Revoke every session for the authenticated user, including the current one.

## `app/Http/Controllers/Api/V1/Auth/SocialAuthController.php`

**`SocialAuthController`**

Handles OAuth social authentication (Google, Facebook, Apple).

Flow:
  1. Nuxt → GET  /api/v1/auth/social/{provider}/redirect → JSON {url, state}
  2. Browser navigates to {url}, user authenticates with provider
  3. Provider redirects browser back to Nuxt callback page with {code, state}
  4. Nuxt → POST /api/v1/auth/social/{provider}/callback {code, state, device_name?}
  5. Laravel validates state, completes PKCE token exchange, returns Sanctum token

**`redirect()`**

Issue a signed redirect URL the SPA can navigate to.

**`callback()`**

Exchange the authorization code for a local Sanctum token.

## `app/Http/Controllers/Api/V1/Chat/ConversationController.php`

**`index()`**

List conversations for the authenticated user.

**`show()`**

Show a single conversation with participants.

**`markRead()`**

Mark a conversation as read for the authenticated user.

## `app/Http/Controllers/Api/V1/Chat/MessageController.php`

**`index()`**

List messages in a conversation (cursor-paginated).

**`store()`**

Send a message in a conversation.

**`destroy()`**

Delete a message (soft-delete, retained for disputes).

**`download()`**

Download a file attached to a message.

**`$user = request()->user();`**

Verify the requester is a participant

## `app/Http/Controllers/Api/V1/Listing/AmenityController.php`

**`index()`**

List amenity categories with their amenities.

## `app/Http/Controllers/Api/V1/Listing/ListingController.php`

**`myListings()`, `myListing()`**

The agent's own view. `show()` answers 404 for anything not live, so a draft
needs its own route. Photos belong to the property, so `property.media` is
loaded. `photos` says what the listing still needs before it can be published,
`meta.counts` fills the tabs, and `meta.active_limit` is null when the plan
has no limit.

**`map()`**

Lightweight pin data for map rendering (public).

Cached per filter set and fenced country. The JSON round trip turns the
pins, which carry a resolved MediaResource, into plain arrays: the only
values the cache may hold.

**`index()`**

Browse active listings (public).

The first `catalogue.cache.max_page` pages are cached per filter set,
page and fenced country. Deeper pages are rare and stay uncached, which
bounds how many entries one search can create. The page is resolved the
way the paginator resolves it, so `?page=abc` and `?page=1` share an entry.

**`show()`**

Show a single listing (public, must be active).

Cached per listing. The route binding still loads the row on every
request, so a listing that leaves ACTIVE answers 404 at once, even while
its payload is cached.

Every collection here is ordered explicitly, because without an ORDER BY
PostgreSQL returns rows in whatever order the plan produces — which can
change with table size, so a gallery or amenity list captured at 50 rows
could reorder at 5,000. Galleries lead with the agent's chosen cover
(`is_primary`), then follow their display position, with `id` as the final
tiebreaker; concealed rows never ship (#113): they are hidden photos, or photos
still on their way after a publication (#306).

The ordering lives in these load closures rather than on
`Property::media()`: an ordered relation breaks a plain `->count()` on it
under PostgreSQL ("must appear in the GROUP BY clause").

The agent's profile is loaded so the agent card can show the agency and
avatar; without it PublicUserResource omits `profile` entirely.

**`myListings()`**

List the authenticated agent's listings.

**`store()`**

Create a new listing (draft).

**`conclude()`**

Mark a live listing rented or sold (#53). Which one follows from the
listing's type, so a rental cannot be marked sold.

**`'meta' => $this->republishWarning($listing),`**

⚠️ The warning that stops the ratchet being a trapdoor (#102).

Changing the free allowance left existing agents above the new limit.
They are grandfathered — nothing sweeps them — but because a live
listing can only be edited by unpublishing it, republishing runs the
quota check and an over-limit agent loses that slot for good.

That convergence is deliberate and gentle: driven by their own
choices, at their own pace. It stops being either if they find out
afterwards, at which point they experience it as the platform
confiscating a listing.

**`republishWarning()`**

Whether this agent will be refused if they try to publish again, and why.

Asked *after* the archive, so the count already reflects the slot just
freed: if they are still at or above the limit, that slot cannot come back.

## `app/Http/Controllers/Api/V1/Listing/LocationController.php`

**`index()`**

List locations, optionally filtered by type or parent.

**`show()`**

Show a single location with its children.

**`tree()`**

Full location hierarchy with active listing counts per node (public).
Cached with the listings, because every listing that goes on or off the
market moves a count.

**`buildTree()`**

Recursively build tree with listing counts bubbled up from leaves.

## `app/Http/Controllers/Api/V1/Listing/MediaController.php`

**`index()`, `preview()`**

For the owner only. `preview()` streams the file, because the photos of a
listing that isn't live are not on the public disk. The answer may be cached
by the browser only (`private`).

**`store()`**

Upload media files for a property.

**`setPrimary()`**

Set a media item as primary.

## `app/Http/Controllers/Api/V1/Listing/PropertyController.php`

**`index()`**

List the authenticated agent's properties.

## `app/Http/Controllers/Api/V1/Listing/PropertyTypeController.php`

**`index()`**

List all property types.

## `app/Http/Controllers/Api/V1/Listing/SavedListingController.php`

**`index()`**

List the authenticated user's saved listings.

## `app/Http/Controllers/Api/V1/Notification/NotificationController.php`

**`index()`**

List the authenticated user's notifications, newest first, with an
optional unread-only filter. The unread count rides along so the client
can render a badge without a second request.

**`read()`**

Mark a single notification read. Scoped through the user's own relation,
so another user's notification id resolves to a 404 rather than leaking
its existence.

**`readAll()`**

Mark every unread notification read in one shot.

## `app/Http/Controllers/Api/V1/Notification/NotificationPreferenceController.php`

**`index()`**

The user's notification preferences: every active type with the user's
current mute state and whether it may be muted at all.

**`update()`**

Mute or unmute a notification type for the caller. Critical (security)
types cannot be muted.

## `app/Http/Controllers/Api/V1/Notification/PushSubscriptionController.php`

**`PushSubscriptionController`**

Where a browser registers and withdraws its push endpoint (#115).

**`store()`**

Register this browser, or move an existing endpoint to this user.

Keyed on the endpoint rather than the user, for two reasons that both bite
in practice: a browser re-subscribes on every service worker update, and
inserting each time would give a daily user a duplicate notification per
update; and on a shared device the endpoint must follow whoever signed in
last, or it keeps delivering the previous user's notifications.

**`destroy()`**

Withdraw this browser.

Scoped to the caller's own subscriptions and returns 204 either way. A 404
for someone else's endpoint would confirm that endpoint exists — telling a
caller something true about another user's device.

## `app/Http/Controllers/Api/V1/Onboarding/RenterSituationController.php`

**`show()`**

Get the authenticated user's renter situation.

**`store()`**

Create or update the authenticated user's renter situation.

**`update()`**

Update the authenticated user's renter situation.

**`complete()`**

Mark the renter situation as completed.

## `app/Http/Controllers/Api/V1/Onboarding/SearchPreferenceController.php`

**`index()`**

List the authenticated user's search preferences.

**`store()`**

Create a new search preference.

**`show()`**

Show a specific search preference.

## `app/Http/Controllers/Api/V1/Payment/PaymentWebhookController.php`

**`handle()`**

Handle a CinetPay payment notification. Signature is verified against
the shared secret before the payload is touched; an invalid signature
is silently rejected (no detail leaked to potential attackers).

## `app/Http/Controllers/Api/V1/Profile/ProfileController.php`

**`show()`**

Show the authenticated user's own profile.

**`update()`**

Update the authenticated user's own profile (partial). Completing the
profile for the first time dispatches ProfileCompleted via the service.

**`storeAvatar()`**

Upload (or replace) the avatar (#135). An uploaded image rather than a
URL: an externally hosted avatar is fetched by every profile viewer's
browser, which makes it a tracking pixel and lets the image change after
it was moderated.

**`$this->profileService->markCompletionIfReached($user, $user->profile->refresh());`**

Completion is judged here too: the avatar is often the last piece.

**`destroyAvatar()`**

Remove the avatar. Does not un-complete the profile: the grant completion
earned is not clawed back either.

## `app/Http/Controllers/Api/V1/Report/ReportController.php`

**`store()`**

Submit a report. Idempotent on (reporter, target) — second submission
returns the existing row rather than creating a duplicate, so the
frontend can safely retry without dedupe logic.

**`index()`**

Admin: list reports filtered by status (default: pending).

**`review()`**

Admin: resolve a pending report. Upheld → reports_against++ on the
target user (or listing owner) + recompute. Dismissed → audit row
stamped, no reputation effect.

## `app/Http/Controllers/Api/V1/Review/ReviewController.php`

**`store()`**

Submit a review for a completed visit.

**`agentReviews()`**

List visible reviews for an agent (public).

**`adminIndex()`**

List all reviews (admin).

**`toggleVisibility()`**

Toggle review visibility (admin).

## `app/Http/Controllers/Api/V1/Review/TrustScoreController.php`

**`show()`**

Get the trust score for a user (public).

## `app/Http/Controllers/Api/V1/Subscription/PlanController.php`

**`index()`**

Plans on sale, for the public pricing page (#132). Public because the
page is visible to guests; the returned `id` is what
`POST /subscriptions/{plan}/subscribe` takes.

Only active plans (#130 takes plans with no enforced entitlement off
sale), grouped by audience in tier order.

## `app/Http/Controllers/Api/V1/Subscription/SubscriptionController.php`

**`current()`**

Return the authenticated user's effective subscription state for the
requested audience — covers the soft paywall by surfacing
`is_in_grace_period` + `grace_until` alongside the active plan.

**`subscribe()`**

Start a CinetPay subscription charge for the given plan. Returns the
gateway redirect URL the frontend should open in-window; on success the
webhook will activate `user_subscriptions` idempotently.

Plans that are inactive or priced at zero are rejected: free plans
exist as the resolver's null-state baseline, not as something a user
can deliberately pay for.

## `app/Http/Controllers/Api/V1/Verification/VerificationController.php`

**`submit()`**

Submit identity verification documents.

**`status()`**

Get the current user's latest verification status.

**`pending()`**

List pending verifications (admin).

**`show()`**

One verification, whatever its status, so a review page can be opened from a
link and can say when a colleague has already decided (#291).

**`review()`**

Approve or reject a verification (admin).

**`downloadDocument()`**

Download verification document (admin).

**`downloadDocumentBack()`**

Download the reverse of the document (admin).

404 rather than an error when absent: a passport has no reverse, so the
image legitimately does not exist for some verifications.

**`downloadSelfie()`**

Download verification selfie (admin).

**`sendFile()`**

The only way an identity file leaves the platform. The view is written to
`verification_audit_logs` before the first byte is sent, so a file that can't be
logged is not sent (#294). A path with no file behind it is a 404 with no line:
nobody saw anything.

## `app/Http/Controllers/Api/V1/Visit/VisitController.php`

**`index()`**

List visits for the authenticated user.

**`store()`**

Book a new visit on a listing. Pure scheduling — no payment flow.

**`accept()`**

Agent accepts a visit request. Scheduling only: attendance is recorded
separately through confirm(), once the visit time has passed.

**`confirm()`**

Confirm attendance at a visit.

**`resolveDispute()`**

Admin: resolve a disputed visit. Symmetric reputation outcomes —
upheld penalises the agent, dismissed penalises the renter.

## `app/Http/Controllers/Concerns/ResolvesGeoFence.php`

**`ResolvesGeoFence`**

Which country a public listing query is scoped to.

Shared by every endpoint that returns a *list* of listings, so the rule is
written once: browsing (`GET /listings`, the map) and an agent's public
listings (#134) must scope identically, or the agent profile becomes a way
around the fence.

Single-listing reads deliberately skip it, so a share link works across
countries; cross-country booking is refused at the service layer instead.

**`resolveGeoFenceCountryId()`**

Tier 1 — admin: null (no fence, every country).
Tier 2 — authenticated non-admin: their profile's country.
Tier 3 — guest: inferred from the request IP, or null when the IP can't
         be resolved (no .mmdb, private IP, unknown range).

**`$user = Auth::guard('sanctum')->user();`**

Routes are public, so $request->user() is null even when a valid
bearer token is sent. Resolve the sanctum guard explicitly so
authenticated browsers still get the auth-tier geo-fence applied.

## `app/Http/Middleware/EnsureActiveAccount.php`

**`EnsureActiveAccount`**

Locks suspended accounts out of every authenticated route. Sits after
`auth:sanctum`: even if a suspended user re-authenticates and mints a fresh
token (the login endpoint is public), this gate rejects every request they
make, so suspension is enforced regardless of token state.

## `app/Http/Middleware/EnsureAgentApproved.php`

**`EnsureAgentApproved`**

Gates the capability that reaches renters: putting a listing in front of them.

The `agent` role is a UX label granted at signup, so it does **not** imply the
account was ever vetted. That is the invariant to hold on to: any future agent
capability that touches renters must check this, not just `role:agent`. Audit
#25 [SEC-13] happened because a route group looked sufficient and was not — so
this gate is applied at the route table, where it is visible, as well as in
{@see MarketActivityPolicy::publish()}.

## `app/Http/Middleware/EnsureEmailVerified.php`

**`EnsureEmailVerified`**

Blocks the platform until the account's email address is confirmed.

Deliberately not Laravel's own `verified` middleware: that one redirects to a
named `verification.notice` route this API does not have, and its JSON branch
returns a bare message. This mirrors {@see EnsureIdVerified} instead, so the
client gets the same shape for both gates and can branch on a stable code.

## `app/Http/Middleware/EnsureRole.php`

**`EnsureRole`**

Middleware that ensures the authenticated user has at least one of the specified roles.

Usage in routes: ->middleware('role:agent') or ->middleware('role:agent,admin')

**`handle()`**

Handle an incoming request.

## `app/Http/Requests/Admin/RevokePublishingRequest.php`

**`'reason' => ['required', 'string', 'min:10', 'max:1000'],`**

Required: this reason is what the agent is told and what the audit
record carries. A revocation nobody can explain later is worse than
no revocation.

**`'take_down_listings' => ['sometimes', 'boolean'],`**

Opt-in, default false. Leaving live listings up protects an agent who
turns out to be innocent; taking them down protects renters when the
listings themselves are what is suspected. Only the admin looking at
the case knows which risk is the live one, so it is their call per
action rather than a fixed policy.

## `app/Http/Requests/Admin/UpdateCampaignRequest.php`

**`rules()`**

The config keys are a closed list: a duration of 0 days or an unknown key is refused.

Edit-only: activation, scheduling window, and a config merge-patch. Type,
plan, and slug are intentionally not editable.

## `app/Http/Requests/Admin/UpdateNotificationTypeRequest.php`

**`'default_channels' => ['sometimes', 'array'],`**

The column existed since Phase 12.5 and nothing could write it.
Now that `via()` reads it, editing this is how push or email gets
enabled on a type — a config change rather than a deploy.

Closed vocabulary: an unrecognised channel would be accepted,
stored, then silently dropped at delivery, producing a type that
looks configured and sends nothing.

An empty array is allowed. Switching every channel off is a real
decision, and distinct from muting the type entirely.

## `app/Http/Requests/Admin/UpdatePlanFeatureRequest.php`

**`rules()`**

`value` is required — unlike a platform setting, there is no "clear the
override" state here. Detaching a feature from a plan is a different
operation from setting its value, and nothing needs it yet.

The rule itself comes from the feature's declared `value_type`, so a BOOL
feature cannot be handed a string and `max_active_listings` cannot be
handed anything but a whole number.

## `app/Http/Requests/Admin/UpdatePlatformSettingRequest.php`

**`rules()`**

`value` must be present (so the intent is explicit) but may be null to
clear the override and revert to the config default. When non-null it is
validated against the setting's declared value_type.

## `app/Http/Requests/Auth/ChangeEmailRequest.php`

**`'password' => [`**

Re-authentication. Required only when the account has a password —
social-only accounts have none (see the SEC-9 constant-hash fix), and
`current_password` would reject them with a confusing message. The
service rejects those with EMAIL_CHANGE_REQUIRES_PASSWORD instead, so
the reason reaches the client intact.

## `app/Http/Requests/Auth/ForgotPasswordRequest.php`

**`rules()`**

Note there is deliberately no `exists:users,email` rule. It would turn this
public endpoint into an account-existence oracle — anyone could enumerate
which addresses hold accounts by reading the validation response. The
controller answers identically either way.

## `app/Http/Requests/Auth/LoginRequest.php`

**`LoginRequest`**

Validates user login data.

**`authorize()`**

Determine if the user is authorized to make this request.

**`rules()`**

Get the validation rules that apply to the request.

## `app/Http/Requests/Auth/RegisterAgentRequest.php`

**`RegisterAgentRequest`**

Agent signup. Separate from {@see RegisterRequest} so the two funnels can
diverge — agents already carry business fields renters do not, and role-specific
requirements can land here without widening the renter payload.

Note there is no `role` field. The route decides the role; see audit #25.

**`'agency_name' => ['required', 'string', 'max:255'],`**

Business identity, required at signup: an agent with no agency name
and no declared coverage is not reviewable, and slice 4's admin
approval screen reads exactly these alongside the ID images.

**`'zone_coverage' => ['sometimes', 'array'],`**

Picked from the reviewed list (#167); a place it lacks goes in the
proposals, and between the two at least one area is required.

**`after()`**

An agent with no area at all isn't reviewable: at least one picked
neighbourhood or one proposal. Reported on `zone_coverage`, the field the
agent fills first.

## `app/Http/Requests/Auth/RegisterRequest.php`

**`RegisterRequest`**

Validates user registration data.

**`authorize()`**

Determine if the user is authorized to make this request.

**`rules()`**

Get the validation rules that apply to the request.

**`'country_iso_code' => [`**

`role` is gone (audit #25 [SEC-13]). It used to accept Renter or
Agent on this public endpoint, so anyone could self-declare as an
agent and publish listings to renters. The role is now decided by
which route was called, and agents sign up at /auth/register/agent.
A `role` key sent here is simply ignored — it never reaches the
service, which takes the role as a typed parameter.
Optional override. When omitted, CountryInferenceService picks a
country from phone → IP → CM (default), and the response carries
requires_country_confirmation=true if the IP fallback fired.

**`'referral_code' => ['nullable', 'string', 'size:8', 'exists:profiles,referral_code'],`**

Optional referral code from a friend. When valid and present, both
the inviter and the new user receive a referral grant.

## `app/Http/Requests/Auth/SetPasswordRequest.php`

**`rules()`**

No `current_password` rule, because this endpoint only serves accounts that
have none. The controller enforces that — without it this would be a
password *change* with no re-authentication, which is a takeover primitive
for anyone holding a session.

## `app/Http/Requests/Auth/SocialCallbackRequest.php`

**`SocialCallbackRequest`**

Payload posted by the Nuxt callback page after the OAuth provider redirects
back. The `user` array carries Apple's form_post fields (Apple omits them
from subsequent token-exchange calls), other providers may send it empty.

## `app/Http/Requests/Concerns/NormalizesEmail.php`

**`NormalizesEmail`**

Trims and lowercases the request's `email` before validation (#225).

PostgreSQL compares text case-sensitively and phone keyboards capitalise the
first letter of a field, so an address must be compared in one form only:
the one `User` stores. Normalising here, before the rules run, means
`unique:users,email` and every lookup that follows see that stored form, so
"Aicha@Mail.com" signs in to, resets and collides with "aicha@mail.com".

## `app/Http/Requests/Listing/MapListingRequest.php`

**`'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('min_price'), ['…`**

`gte:<field>` fails when <field> is absent, so a bare upper
bound — "under 100 000 FCFA" — was rejected (#185). Compare only
when the lower bound is present.

## `app/Http/Requests/Listing/SearchListingRequest.php`

**`'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('min_price'), ['…`**

`gte:<field>` fails when <field> is absent, so a bare upper
bound — "under 100 000 FCFA" — was rejected (#185). Compare only
when the lower bound is present.

**`'max_bedrooms' => ['nullable', 'integer', 'min:0', Rule::when($this->filled('min_bedrooms…`**

`gte:<field>` fails when <field> is absent, so a bare upper
bound — "under 100 000 FCFA" — was rejected (#185). Compare only
when the lower bound is present.

## `app/Http/Requests/Listing/StoreMarketActivityRequest.php`

**`prepareForValidation()`**

Pre-fill country/currency defaults from the authenticated agent's profile
when the client didn't supply them. This keeps the API ergonomic in the
single-currency CEMAC launch while still validating overrides.

**`resolved()`**

Resolve ISO codes to internal IDs. Called by the controller/service
after validation passes, so domain code never sees raw ISO codes.

## `app/Http/Requests/Listing/UpdateMarketActivityRequest.php`

**`resolved()`**

Resolve ISO codes to internal IDs. Called by the controller after
validation passes.

## `app/Http/Requests/Notification/StorePushSubscriptionRequest.php`

**`rules()`**

The three values a browser's PushSubscription hands over.

`endpoint` is unbounded by the spec and issued by the push service, so it
is validated as a URL rather than length-capped — a cap would reject a
legitimate device the day a service lengthened its format.

## `app/Http/Requests/Profile/StoreAvatarRequest.php`

**`rules()`**

Images only, and smaller than a listing photo: an avatar is rendered at a
few hundred pixels, so a 50MB allowance would only ever be storage spent
on something nobody sees. `mimes` and `mimetypes` together, as the upload
rules elsewhere do — the extension and the sniffed type must agree.

## `app/Http/Requests/Profile/UpdateProfileRequest.php`

**`rules()`**

Partial-update semantics: every field is `sometimes`, so a client may
PATCH any subset. status, country_id and referral_code are deliberately
absent — status is admin-only (moderation), country drives the listing
geo-fence, and the referral code is immutable. The email is absent too: it
changes only through EmailChangeController, which proves the new address.

The names and the phone live on `users` (#275) and follow the sign-up rules.
A name can be left out but not emptied.

**`after()`**

A verified agent can't change their name (owner's decision, 2026-12-25, #275):
the identity check was about that name. The request is refused rather than the
field ignored, so a page never shows "saved" when nothing changed. Sending the
same name again is accepted, because a form may send every field.

The same lock holds while documents are under review (owner's decision,
2026-12-25, #279). Otherwise an agent could rename themselves between the
admin's check and the approval, and a name nobody checked would be approved.

Renters, and agents with nothing pending or approved, may still correct it.

## `app/Http/Requests/Report/ReviewReportRequest.php`

**`freezeIsApplicable()`**

A freeze only means something on an upheld report against an agent.

Both mismatches are rejected rather than ignored. An admin who ticks
"freeze publishing" and gets no freeze has been told the opposite of what
happened — and unlike most validation failures, the damage is invisible:
they close the screen believing someone has been stopped from trading.

Rejecting also keeps the review atomic. Nothing is written, so the admin
can correct the request and resubmit against a report that is still
pending, rather than discovering the outcome is already recorded.

**`if (! app(ReportService::class)->targetUser($report)->hasRole(UserRole::Agent->value)) {`**

Same predicate AgentPublishingService::assertIsAgent uses. If these
ever diverge, the guard passes and the service throws — a 500 on a
request the API said was valid.

## `app/Http/Requests/Report/SubmitReportRequest.php`

**`resolveTarget()`**

Resolve the target model from `target_type` + `target_id` (UUID).
Returns null if not found; controller maps null to a 404.

## `app/Http/Requests/Verification/SubmitVerificationRequest.php`

`identity_agreement` carries the version of the identity text the person accepted. It is asked for at every submission, because identity documents need their own express agreement.

**`'document_back_file' => [`**

Required for a CNI, which carries different information on each
face, and rejected for a passport, which has no reverse. Tying the
rule to the document type keeps the reviewer's set complete without
asking passport holders for an image that does not exist.

**`'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120',`**

`nullable` so the file rules below are skipped when the field is
legitimately absent; `required_if` still fires for a CNI.

## `app/Http/Resources/V1/AdminUserResource.php`

**`AdminUserResource`**

Admin-facing view of a user — richer than UserResource: surfaces moderation
state (status, suspended flag), roles, identity verification, the full trust
breakdown, and active subscriptions when loaded.

**`listingAllowance()`**

How the agent stands against their listing quota — **derived on read, never
stored**.

A flag column would be a cached copy of a computed fact and would drift the
moment a quota changed or a subscription lapsed, with nothing to recompute
it. That is the same reasoning that rejected an `isVerified` boolean in #80:
a badge that can be wrong is worse than no badge, because it is trusted.

`over_limit` is how an admin spots a grandfathered agent — above the
allowance, untouched by any sweep, and converging only as they choose to
unpublish something (#102).

Null for non-agents, who have no allowance to be over.

**`$active = $this->active_listings_count ?? $quota->activeListingCount($this->resource);`**

Prefer the eager-loaded count when the caller supplied one. The admin
index withCounts it precisely so this does not become an N+1 — one
quota resolution per row is already unavoidable, one extra COUNT per row
is not.

## `app/Http/Resources/V1/AuditLogResource.php`

**`'action' => $this->action,`**

Stable slug (e.g. user.suspended); the frontend maps copy.

**`serializeTarget()`**

Surface the target as a {type, id} pair. Type is the short morph alias
the model stores; id is the target's uuid when the relation is loaded
and exposes one, else the raw key.

## `app/Http/Resources/V1/IdentityVerificationResource.php`

**`'agent_details' => $this->when(`**

Business details for the reviewer, admin-only. An agent's approval is
a judgement about a business, not just a face against a document, so
the reviewer needs what the agent declared at signup in the same view
as the ID images. Absent for renters, who declare none of it.

## `app/Http/Resources/V1/MarketActivityResource.php`

**`toArray()`**

`currency` and `country` are guaranteed fields, not optional embeds:
`market_activities.currency_id` and `.country_id` are both NOT NULL, so
every listing has both. They stay unconditional here rather than moving
behind `whenLoaded()` — gating a guaranteed field on eager-loading
discipline would turn any forgotten `with()` into a silently truncated
response, trading a performance bug for a contract bug.

The `loadMissing` below is therefore a safety net, not the loading
strategy. Audit HIGH-1 (#29) added `currency`/`country` to all five list
queries plus `show()`, so it is a no-op on every collection path. What
remains are the single-model mutation responses, where it costs two
queries for one row instead of two per row.

## `app/Http/Resources/V1/MediaResource.php`

**`'url' => $this->isProcessed() ? null : $this->url,`**

For a processed image `url` is the original upload, which the
pipeline deletes once the derivatives exist — it points at nothing,
and only `variants` are servable. It stays a key (null, not
omitted) so a typed client sees `string | null` either way. A
video, or an image still waiting for the queue, keeps its real,
servable file.

**`'variants' => $this->variantUrls(),`**

Derivatives, keyed "{width}.{format}" — the client builds a srcset
from these rather than being handed one, because the right widths
depend on where the image is rendered and only the client knows
that. An unprocessed row returns an empty map, which is the honest
answer while the queue catches up.

**`'width' => $this->width,`**

Intrinsic dimensions, so the feed can reserve the right space
before the image loads. Without them a masonry layout reflows as
every tile arrives, which is the single worst thing a photo feed
can do on a slow connection.

**`];`**

The position in a photo is not here and not stored either (#322).

## `app/Http/Resources/V1/NotificationResource.php`

**`'type' => $this->type,`**

Stable slug set by each notification's databaseType(), not the
PHP class name — the frontend keys its copy off this.

## `app/Http/Resources/V1/NotificationTypeResource.php`

**`NotificationTypeResource`**

Admin view of a notification type.

## `app/Http/Resources/V1/PlatformSettingResource.php`

**`PlatformSettingResource`**

Admin view of a tunable platform setting. Exposes both the raw override
(`value`, null when unset) and the `effective_value` that the app actually
reads (override when set, config default otherwise) so the UI can show what
is in force and whether it differs from the shipped default.

## `app/Http/Resources/V1/ProfileResource.php`

**`ProfileResource`**

Self-management view of the authenticated user's own profile. Surfaces every
editable field plus the user's own referral code and completion state — this
is intentionally NOT used cross-user (see UserResource for the embedded shape).

**`'zone_coverage' => $this->zoneNames(),`**

Names for display; `zones` carries the references the picker needs (#167).

**`'avatar' => $this->avatarMedia === null ? null : new MediaResource($this->avatarMedia),`**

The uploaded avatar as media (#135), with its derivative urls,
exactly like a listing photo. It replaced an avatar_url column
that accepted any URL, which every viewer's browser then fetched.

## `app/Http/Resources/V1/PublicAgentResource.php`

**`PublicAgentResource`**

An agent as a renter sees them on their public profile (#134).

The public user shape — which already carries agency name, zones, years of
experience, bio and avatar, and no contact PII — plus the two things a renter
weighs an agent by: their trust score and how many homes they have live.

`trust` is null when the agent has no trust_scores row yet, rather than a
base score invented on the way out: reading a public profile must not write a
row, and "no score yet" is a different thing to say than "50".

## `app/Http/Resources/V1/PublicPlanResource.php`

**`PublicPlanResource`**

A plan as the pricing page sees it (#132).

Differs from PlanResource, which is the admin's and the subscriber's view, in
what it leaves out:

- **Only enforced entitlements** (EnforcedFeature). PlanResource returns every
  seeded feature, most of which gate nothing, and pricing must not sell those
  (#130).
- **No description.** It is English-only, seeder-owned sales copy. The client
  renders its own, translated, from the entitlements.

`entitlements` is always a JSON object, `{}` when empty, so a client reads
`entitlements.max_active_listings` without special-casing a list.

## `app/Http/Resources/V1/PublicUserResource.php`

**`PublicUserResource`**

Cross-user / public view of a User. This is the shape embedded everywhere one
user is shown to another — listings, agent reviews, trust scores, visits,
chat. It deliberately omits all contact PII (email, phone, verification
timestamps, social provider): on this platform contact is exchanged in-app
via chat and is NEVER surfaced cross-user. Contact details live only on the
self endpoints (`/auth/me`, `/user` via UserResource) and the admin detail
view (AdminUserResource).

`trust` is present only when the caller eager-loads `trustScore`, and is null
for a user who has no score yet. Loaded by the listing tiles (feed and agent
profile, via ListingService), the listing detail, and the visit endpoints —
including a renter viewing their own visit, which is deliberate: the score is
already public through GET /trust-scores/{user}. Anything else embedding a
user without that relation simply omits the key.

**`'zone_coverage' => $this->profile->zoneNames(),`**

Names, as before #167 stored references: the public shape is unchanged.

## `app/Http/Resources/V1/ReportResource.php`

**`'reviewer' => $this->when($isAdmin, fn () => new PublicUserResource($this->whenLoaded('re…`**

Resolution metadata is admin-only — exposing reviewer identity
to the reporter would invite retaliation against moderators.

**`$reportable = $this->whenLoaded('reportable');`**

Surface the target's uuid when the relation has been eager-loaded,
falling back to the raw id to keep the contract stable.

## `app/Http/Resources/V1/RoleResource.php`

**`RoleResource`**

API resource for Role model.

**`toArray()`**

Transform the resource into an array.

## `app/Http/Resources/V1/SubscriptionResource.php`

**`SubscriptionResource`**

Soft-paywall view of a user's subscription state for a single audience.

`effective_plan` is the plan that currently grants access — either through an
active subscription/grant or through the grace window after expiry.
`is_in_grace_period` disambiguates the two. `paid_plan` exposes the active
paid subscription separately so the UI can distinguish "Premium because they
paid" from "Premium because of a launch grant".

Both plans use PublicPlanResource, not the admin-shaped PlanResource (#141):
My plan must list only entitlements the code enforces, exactly as pricing
does since #130. The admin view keeps every seeded feature, because that is
what an admin configures.

## `app/Http/Resources/V1/UserResource.php`

**`UserResource`**

Full self view of a User — the slim public shape plus contact PII (email,
phone, verification timestamps, social provider). Only used on the self
endpoints (`/auth/me`, `/auth/login`, `/auth/register`, social callback,
`/user`). For any cross-user or public embed use PublicUserResource; for the
admin detail view use AdminUserResource.

**`toArray()`**

Transform the resource into an array.

**`'has_password' => $this->password !== null,`**

#133: facts only the owner may see. A pending address becomes the
login identity, and whether a password exists says how an account
can be attacked, so none of this belongs in PublicUserResource.

**`'zones' => $this->isAgent() ? ($this->profile?->zones() ?? []) : null,`**

An agent's areas as references plus proposals (#167): the account
screens fill the neighbourhood picker back in from these. Here,
on auth/me, because it's the one account endpoint an agent who
hasn't confirmed their email can reach. Null for anyone else.

**`publishing()`**

Null for anyone without the agent role.

## `app/Http/Resources/V1/VisitResource.php`

**`renterWithTrustSignals()`**

Agent-facing renter payload — adds trust signals on top of the base
PublicUserResource shape so agents can evaluate incoming visit requests now
that escrow no longer pre-screens.

A renter viewing their own visit gets the base shape, which still carries
`trust` (their own score) because the visit endpoints eager-load
`trustScore`. That is deliberate: the score is already public through
GET /trust-scores/{user}. The agent-only additions are
`completed_visits_count`, `no_show_count`, `identity_verified` and the flat
`trust_score`.

Counts assume the controller eager-loaded via
VisitService::renterWithTrustSignalsEagerLoader(). The fallback queries
keep tests/ad-hoc serializations working at the cost of an extra round
trip; production paths should always be pre-loaded.

## `app/Http/Traits/UtcDateFormatter.php`

**`formatToUtc()`**

Format a date to UTC timezone.

**`formatFromUtc()`**

Format a date from UTC to user's timezone.

## `app/Http/Middleware/EnsureTwoFactorConfirmed.php`

On every `/admin` route, after the role check. `AdminTwoFactorTest` reads the route list and fails if a new admin route forgets it. The two codes tell the admin app which screen to show: `TWO_FACTOR_SETUP_REQUIRED` or `TWO_FACTOR_REQUIRED`.

## `app/Http/Controllers/Api/V1/Admin/AdminTwoFactorController.php`

The superadmin can't reset their own account here: a stolen session could then remove the protection. They use `php artisan two-factor:reset` on the server.

## `app/Http/Middleware/EnsureAgreements.php`

On every signed-in route, broadcasting included, except a short list named in `AgreementsTest`, which fails when a new route forgets the rule.

The open routes are there to read the texts, agree, confirm the address, sign out, and close sessions. Someone who refuses new terms can still lock a thief out: closing sessions and "forgot password" need no agreement.

`agreements:once-verified` on `/auth/email/change` lets an unconfirmed account correct a mistyped address, because it can do nothing else until the address is confirmed.

While `AGREEMENTS_REQUIRED` is off, it reads nothing from the database.

## `app/Http/Requests/Concerns/ValidatesAgreements.php`

The client sends the version it displayed, not only "yes". If the text changed while the page was open, the request is refused and the person reads the new text.

## `app/Http/Controllers/Api/V1/Agreement/AgreementController.php`

`identity` can't be given here: it is asked for with the documents themselves, in the same request. `adult` can't be withdrawn: it is a statement, not a consent.

## `IdentityVerificationResource`: `documents_erased`

Tells the admin app that the photos are gone on purpose, so that it can say so instead of
showing a broken image.
