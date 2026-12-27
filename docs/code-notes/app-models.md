# Notes: app/models

## `app/Models/Amenity.php`

**`catalogueCacheFamilies()`**

Reference data, whose name also appears inside every listing payload.

## `app/Models/AmenityCategory.php`

**`catalogueCacheFamilies()`**

Categories appear only in the amenity list.

## `app/Models/AuditLog.php`

**`#[Fillable([`**

Append-only record of a security- or money-relevant action. There is no edit
or delete flow — each row is a permanent fact about who did what, to whom, and
why.

`actor_id` is nullable: some recorded events have no human behind them (a
scheduled sweep, a rate-limiter trip). It was `admin_id` until the trail was
generalised beyond admin actions — the questions asked during an incident are
mostly about accounts, not administrators.

## `app/Models/Concerns/BumpsCatalogueCache.php`

**`BumpsCatalogueCache`**

Empties the public catalogue cache whenever the model is written (Phase C1).

`saved` covers creates, updates, `forceFill()->save()`, a soft-delete
`restore()`, and even a `save()` with nothing dirty: Eloquent fires `saved`
for a clean model too. That is why PropertyService's amenity `sync()` needs
no bump of its own. `deleted` covers deletes, soft or not.

Bulk query-builder statements fire no events, which is why the two bulk
paths, the suspension archive and the take-down to draft, bump explicitly.

**`catalogueCacheFamilies()`**

The cache families this model's rows appear in.

## `app/Models/Concerns/HasUuid.php`

**`HasUuid`**

Auto-generates a UUID on model creation and uses it for route model binding.

Keeps integer `id` as internal PK for joins/FKs — only `uuid` is exposed externally.

**`getRouteKeyName()`**

Use uuid for route model binding instead of id.

## `app/Models/Conversation.php`

**`latestMessage()`**

Latest message for conversation list previews.

## `app/Models/IdentityVerification.php`

**`#[Fillable([`**

- `$document_back_path`: null for a passport, which has no reverse

## `app/Models/Location.php`

**`#[Fillable(['parent_id', 'type', 'name', 'aliases', 'lat', 'long'])]`**

- `$aliases`: Other names it goes by; null until set (#167).

## `app/Models/Media.php`

**`#[`**

- `$perceptual_hash`: 64-bit dHash, hex; compared by Hamming distance, never equality
- `$sharpness`: variance of the Laplacian; unitless, content-dependent
- `$concealed_at`: since when the photo is hidden: from its upload (#306), or from the moment its listing came down (#113). Empty while it may be public
- `$original_path`: where the metadata-free archival copy lives on the private disk
- `$exif_lat`: GPS lifted out of EXIF before it was stripped (#114); never a public signal

**`isProcessed()`**

Whether this row has been through {@see MediaPipeline}.
Video is never processed, so it is never "processed" either.

**`isPooled()`**

Whether this row shares the demo photo pool's files instead of owning
its own derivatives (Phase C1). Shared files must never be moved or
deleted through one row.

**`availableWidths()`**

Ladder rungs that actually exist for this image.

Derived rather than stored: the pipeline skips any rung wider than the
source, so "which files exist" is a function of the source width and the
configured ladder. Storing it would be a second source of truth to keep in
step every time the ladder changes.

**`if (! $this->isProcessed() || $this->width === null || $this->concealed_at !== null) {`**

A concealed row must advertise nothing: returning URLs that 404 is
worse than returning none (#113).

**`return $fitting !== [] ? $fitting : [min($ladder)];`**

A source narrower than every rung still gets the smallest one, written
at its own size, so it has something to serve.

**`variantUrls()`**

Public URLs for every variant, keyed "{width}.{format}".

## `app/Models/NotificationType.php`

**`#[Fillable([`**

Registry row for one emittable notification type. `key` mirrors the
Notification's databaseType() slug.

## `app/Models/PaymentTransaction.php`

**`#[Fillable([`**

Append-only payment-gateway transaction log. Phase 11.5 rebuild —
subscription-shaped, so `plan_id` (nullable) replaces the historical
`wallet_id` / `visit_id`. Future non-subscription purposes can leave
`plan_id` null and key off `purpose` instead.

## `app/Models/PlatformSetting.php`

**`#[Fillable([`**

A single admin-tunable platform value. `key` mirrors a config dot-path; a null
`value` means no override is set and {@see platform_setting()} falls back to
config. The public identifier is `key` (stable + human-readable), so the model
binds by `key` rather than an opaque id/uuid.

**`castValue()`**

The override cast to its native type, or null when no override is set.

## `app/Models/Profile.php`

**`#[`**

- `$zone_coverage`: uuids of the neighbourhoods the agent works in (#167)
- `$zone_proposals`: areas the agent named that the list lacks, for an admin to add
- `$publishing_enabled_at`: when this agent was cleared to publish; null means they cannot. Never mass-assignable (SEC-11)
- `$avatar_media_id`: the uploaded avatar; never mass-assignable, it is set by the upload endpoint (#135)

**`#[`**

`status`, `country_id` and `referral_code` are deliberately absent from the
mass-assignable set (audit SEC-11). `status` drives suspension via
EnsureActiveAccount / User::isSuspended and `country_id` drives the listing
geo-fence, so neither may be reachable from request-shaped input — relying on
a form request to omit them leaves no guard for any future path that fills a
Profile with less-filtered data. Both are written server-side only:
UserModerationService (suspend/reactivate) and the two registration flows,
each via an explicit force-write.

**`generateReferralCode()`**

Generate a unique 8-character upper-case referral code. The 36^8 keyspace
(~2.8 trillion) makes collisions vanishingly rare; the database-side
unique index turns any clash into a retry.

**`casts()`**

Get the attributes that should be cast.

**`zones()`**

The neighbourhoods in `zone_coverage`, as `{id, name}`, in the order the
agent picked them, in one query. One an admin has since removed is left
out rather than shown under a name that no longer exists.

**`zoneNames()`**

The names of the agent's neighbourhoods: what the public sees.

**`avatarMedia()`**

The uploaded avatar (#135). A belongsTo rather than "the profile's one
media row", so replacing it is a single write and the old row can go.

**`media()`**

Media attached to this profile. Today that is only the avatar; the
relation exists so uploads use the same morph as every other upload.

## `app/Models/PromotionalCampaign.php`

**`isLive()`**

Within its calendar window and flagged active.

## `app/Models/Property.php`

**`isLive()`**

Whether renters can see anything that depends on this property: the #102
freeze. `exists()` rather than a count, because the question is binary.
One live listing among ten freezes it exactly as much as ten do.

**`photosOnTheirWay()`**

Photos of a live listing whose files are still moving to the public disk (#306).
The API gives their number as `media_pending_count`, so a client can say that
photos are coming. If storage keeps failing, the number stays above zero until
`media:settle-files` succeeds.

## `app/Models/PropertyType.php`

**`catalogueCacheFamilies()`**

Reference data, whose name also appears inside every listing payload.

## `app/Models/PushSubscription.php`

**`#[Fillable([`**

One browser's push endpoint, on one device (#115).

- `$endpoint`: the push service URL the browser issued
- `$public_key`: browser ECDH public key (p256dh)
- `$auth_token`: browser auth secret
- `$user_agent`: so a user can tell their devices apart

## `app/Models/Report.php`

**`#[Fillable([`**

Polymorphic user-submitted report. Targets a User (scam agent, abusive
renter) or a MarketActivity (fake / duplicate / misleading listing).

## `app/Models/Review.php`

**`scopeVisible()`**

Scope to only visible reviews.

## `app/Models/Role.php`

**`users()`**

Get the users that belong to this role.

## `app/Models/TrustScore.php`

**`isTrusted()`**

Check if the user has achieved "Trusted" badge status.

**`hasRankPenalty()`**

Check if listings should rank lower due to low trust.

## `app/Models/User.php`

**`#[`**

- `$pending_email`: an address awaiting confirmation; never mass-assignable, since it becomes the login identity

**`public const SEARCH_EXPRESSION = "(first_name || ' ' || last_name || ' ' || email || ' ' …`**

The exact SQL expression `users_search_trgm_index` is built on.

⚠️ Changing this string without shipping a matching index migration
silently returns the admin search to a sequential scan of `users`.

`coalesce` is required because `phone` is nullable and `NULL || 'x'` is
`NULL`, which would drop every phoneless user out of every search.
`concat_ws` cannot be used: it is STABLE, and PostgreSQL only indexes
IMMUTABLE expressions.

**`sendEmailVerificationNotification()`**

Send the verification link.

Overridden so the mail goes through our own queued notification rather than
the framework's, which builds a link to a `verification.verify` web route
this API does not have. See {@see VerifyEmailNotification} for why the link
targets the API directly instead of the SPA.

**`sendPasswordResetNotification()`**

Send the password-reset link.

Overridden so it goes through our own queued, SPA-targeted notification
rather than the framework's, which builds a link to a `password.reset` web
route this API does not have.

**`casts()`**

Get the attributes that should be cast.

**`email()`**

The address is stored trimmed and lowercased, whoever writes it (#225):
sign-up, social sign-in, a confirmed email change, an admin edit.
PostgreSQL compares text case-sensitively, so a second spelling of one
inbox would otherwise be a second account. Lookups normalise their input
the same way ({@see NormalizesEmail}).

**`pendingEmail()`**

The same form as {@see email()}, because a confirmed change copies it there.

**`profile()`**

Get the user's profile.

**`roles()`**

Get the roles assigned to this user.

**`renterSituation()`**

Get the user's renter situation.

**`notificationPreferences()`**

Get the user's notification preferences (per-type mute overrides).

**`searchPreferences()`**

Get the user's search preferences.

**`properties()`**

Get the properties owned by this user.

**`pushSubscriptions()`**

Get the market activities (listings) created by this user.

**`pushSubscriptions()`**

Browsers this user has enabled notifications on (#115).

**`savedListings()`**

Get the user's saved listings.

**`visitsAsRenter()`**

Get visits where this user is the renter.

**`visitsAsAgent()`**

Get visits where this user is the agent.

**`conversationParticipants()`**

Get conversations the user participates in.

**`messages()`**

Get messages sent by this user.

**`reviewsGiven()`**

Get reviews written by this user (as renter).

**`reviewsReceived()`**

Get reviews received by this user (as agent).

**`trustScore()`**

Get the user's trust score.

**`identityVerifications()`**

Get the user's identity verifications.

**`subscriptions()`**

Get the user's subscription history (paid plans only).

**`grants()`**

Get all promotional grants issued to this user (any source).

**`scopeSearch()`**

Free-text match across the identifying columns, for the admin directory.

Matches one concatenated string rather than four separate `ILIKE`s so the
`users_search_trgm_index` GIN index can serve it — an expression index is
only consulted when the query is written against that same expression, so
{@see self::SEARCH_EXPRESSION} and the migration that created the index
have to stay identical. `AdminUserSearchIndexTest` fails if they drift.

The concatenation also makes `"jane doe"` match a row storing the two
names in separate columns; the `' '` separators keep a term from matching
across a field boundary.

**`$escaped = addcslashes($term, '%_\\');`**

`%` and `_` are LIKE wildcards: an admin searching a literal "50%"
would otherwise get an unbounded match rather than the row they meant.

**`activePlan()`**

Highest-tier plan currently granting access in the given audience.
Includes the soft-paywall grace window after a subscription or grant
expires; the caller distinguishes grace via FeatureGateService
::isInGracePeriod(). Returns null only when the user has never had a
plan in this audience (or every prior record has aged out of grace).
Resolution lives in FeatureGateService so per-request caching applies.

**`latestVerification()`**

Get the user's latest identity verification.

**`isIdentityVerified()`**

Check if the user has an approved identity verification.

**`hasIdentityUnderReview()`**

Whether documents are waiting for an admin. Used to lock an agent's name (#279).

**`publishingStatus()`**

Whether this agent's listings can reach renters, and why not (#133).
Null for anyone without the agent role: publishing is not theirs to have.

**`isSuspended()`**

Whether the account has been administratively suspended. Drives the
EnsureActiveAccount gate — a suspended user is locked out of every
authenticated route regardless of token state.

**`hasRole()`**

Check if the user has the given role.

**`hasRole()`**

Whether the user holds this role, **or a role that subsumes it**.

SuperAdmin satisfies Admin. Implemented here rather than by granting the
account both roles, because `EnsureRole` delegates to this method and every
policy calls it — so one change covers all 11 admin route groups and every
gate, with no route edits. Holding both roles would also be fragile: strip
the admin role from the owner's account and their access to the admin API
silently disappears.

Use {@see self::hasExactRole()} where the distinction matters — notably the
last-administrator guard, which must count real admins and not the owner.

**`hasExactRole()`**

Whether the user literally holds this role, ignoring the hierarchy.

**`assignRole()`**

Assign a role to the user by name.

## `app/Models/UserNotificationPreference.php`

**`#[Fillable([`**

A user's override for one notification type. Absence of a row means defaults.

## `app/Models/UserSubscription.php`

**`isActive()`**

Active = status active AND ends_at in the future.

## `app/Models/Visit.php`

**`review()`**

Get the review for this visit.

## `app/Models/VisitDisputeResolution.php`

**`#[Fillable([`**

Append-only audit row for a single admin dispute resolution. Unique on
`visit_id` (one resolution per visit, ever) — there's no edit flow.

## `app/Models/TwoFactorCredential.php`

A table of its own, so that no query on `users` ever loads the key.

## `app/Models/User.php`: admin rights and the second step

`hasRole('admin')` says what an account may become. `actsAsAdmin()` says what this session may do: it also needs a recent code on the token in use. Code that shows or allows more to an admin must call `actsAsAdmin()`. Without a real token the answer is no.

## `app/Models/PromotionalCampaign.php`: promotions

`type = promotion` is a promotion an admin created. Every other type is an automatic offer.
`config` holds the group: `neighbourhoods` (ids), `registered_from`, `registered_until`.

## `app/Models/Agreement.php`

Lines are added, never changed: they are the proof of what a person accepted and when. No IP address or device is stored, because the proof doesn't need them. Deleting the account deletes its lines, in the database itself. The model refuses to change or delete a line; a query written directly against the table is not stopped, so don't write one.
