# Notes: app/services

## `app/Services/Admin/AdminMetricsService.php`

**`AdminMetricsService`**

Builds the admin dashboard overview snapshot.

A dozen COUNT/aggregate queries across the four fastest-growing tables, so
the whole snapshot is cached for a minute rather than recomputed per hit
(#33). Two of those aggregates also gained indexes in the same change; the
cache keeps the rebuild rare, the indexes keep it cheap when it happens.

**`generated_at` is inside the cached payload on purpose.** It records when
the snapshot was taken, not when it was served, so a dashboard reading it
shows its true age instead of claiming to be live.

**No write-path invalidation, deliberately.** The tempting case is an admin
clearing a moderation queue and seeing the count lag, but every queue has a
live endpoint of its own (`GET /admin/verifications`, `GET /admin/reports`,
the disputes list) and that is where the work is actually done. Scattering
`Cache::forget()` across a dozen unrelated services to keep a landing-page
tile a minute fresher would rot the first time someone adds a thirteenth.
{@see flush()} exists for tests and for an explicit operator bust.

⚠️ **The snapshot must contain only scalars and arrays — no objects.**
`config/cache.php` sets `serializable_classes => false`, so the `database`
store used in production refuses to unserialize any class and hands back
`__PHP_Incomplete_Class`. The test suite runs the `array` store, which does
not serialize at all, so nothing else would catch an object slipping in.
That is why the two grouped counts below end in `->all()`.

**`public const CACHE_TTL_SECONDS = 60;`**

Short enough that the dashboard still feels live, long enough that a
refreshing admin does not re-run the aggregates.

**`flush()`**

Drop the cached snapshot so the next read recomputes.

**`snapshot()`**

The live aggregates, run only on a cache miss.

**`queues()`**

Moderation backlogs that need an admin's attention.

**`$active = UserSubscription::query()`**

Both guards, deliberately (audit #51 / QUAL-9). `subscriptions:expire-lapsed`
keeps `status` honest, but it runs once a day — so between a subscription
lapsing and the next 03:00 sweep, a status-only filter would still count it
as active. The `ends_at` guard makes the number correct at every moment,
independent of whether a scheduled job has run, which is what a metric
someone makes decisions from has to be.

**`'by_audience' => array_merge(`**

Every audience is present with an explicit zero rather than
omitted. Two reasons: the client never has to read an absent key
as a zero, and an empty PHP array JSON-encodes as `[]` where a
populated one encodes as `{}` — so the seeded keys are what stop
the JSON type flipping under the frontend when nobody is
subscribed.

**`revenue()`**

Completed-payment revenue per currency, all-time and last 30 days.

## `app/Services/Admin/AgentPublishingService.php`

**`AgentPublishingService`**

Admin control over an agent's ability to put listings in front of renters.

Separate from identity verification on purpose. Verification is a point-in-time
judgement about who someone is; publishing rights are an ongoing judgement about
whether they should be trading. Conflating them would mean an admin could only
stop a suspected scammer by pretending their ID was invalid, and could not stop
a legitimately verified agent at all.

**`revoke()`**

Withdraw publishing rights.

Live listings are **left visible by default**. Most investigations end in
nothing, and pulling an innocent agent's listings costs them visibility that
cannot be given back — the renters who searched that week are gone. The
take-down is opt-in for the case where leaving them up is what causes harm:
a report alleging the listings themselves are fraudulent.

- `$context`: extra audit metadata identifying what
                                        prompted the revocation — e.g. the uuid of
                                        the upheld report behind it (#96), so the
                                        freeze and its cause are recoverable from
                                        either end of the trail

**`User::query()->whereKey($agent->id)->sharedLock()->first();`**

Users before properties, as in `publish()` (#308). Writing the audit entry makes
PostgreSQL lock the admin's user row. When the admin is also the agent, that
came after the properties, and a publish at the same moment ended in a deadlock.

**`$agent->profile?->forceFill(['publishing_enabled_at' => null])->save();`**

forceFill: publishing_enabled_at gates a capability, so it is not
mass-assignable (SEC-11) and this service is its authorised writer.

**`'listing_uuids' => $uuids,`**

The ids, not just the count: "which listings did we pull" is the
question this record exists to answer months later.

**`if ($takenDown !== []) {`**

Outside the transaction, and only when something actually came down.
Moving files is not transactional, so doing it inside would leave
objects moved with the database rolled back — photos missing from a
listing that is still live, with nothing recording why.

**`restore()`**

Give publishing rights back.

Deliberately does **not** republish anything that was taken down. Pulling
listings is a safety action and happens automatically; putting them back in
front of renters is a decision, and it belongs to the agent — restoring a
wrongly-suspected account should not silently push live a few hundred
listings nobody has re-read.

**`upcomingVisits()`**

Visits this agent still has coming up.

Surfaced rather than cancelled. Cancelling runs through the trust-score
machinery, so a platform-initiated sweep would penalise renters for something
the platform did — firing reputation side effects at innocent parties to
solve an admin problem is worse than the problem. An admin pulling suspected
fraud should still not have to go looking to discover that three renters are
due to meet this agent this week.

## `app/Services/Admin/CampaignService.php`

**`CampaignService`**

Edit-only management of the automatic offers. Type, plan, and
slug are immutable here — those define the campaign's grant contract and are
only introduced via seeders/migrations. Admins flip activation, schedule the
window, and tune the duration config (a merge-patch; GrantService falls back
to sane defaults for any key, so a partial config can never break a campaign).

**`update()`**

- `$attributes`: validated subset of is_active/starts_at/ends_at/config

## `app/Services/Admin/UserModerationService.php`

**`UserModerationService`**

Admin moderation actions on user accounts — suspension and role management.
Every mutation writes an audit row via {@see AuditService}. Safety
guards throw {@see AdminGuardException} (rendered as 422).

**`suspend()`**

Suspend an account: flag the profile, revoke all tokens for immediate
effect, and audit. EnsureActiveAccount blocks any re-login afterwards.

**`$target->profile?->forceFill(['status' => ProfileStatus::SUSPENDED])->save();`**

forceFill: status is not mass-assignable (SEC-11). This service is the
authorized writer, so the privileged write is explicit here.

**`assertNotSuperAdminRole()`**

The superadmin role is not grantable or revocable through the API.

This eliminates the escalation rather than guarding it: an admin cannot
promote themselves or a colleague to owner, whatever they send. The only way
to hold the role is `php artisan superadmin:designate`, which needs shell
access to the server — a different kind of credential entirely.

**`assertNotSuperAdmin()`**

The owner's account is not an administrable target.

Without this, an admin could suspend the one account that oversees them —
which is precisely the account that must stay reachable.

**`archiveListings()`**

Take a suspended agent's live listings off the market.

Suspension is the terminal decision — the account cannot even sign in — so
leaving its listings in front of renters would mean the platform is still
advertising someone it has just banned. ARCHIVED rather than DRAFT for the
same reason: draft says "coming back", and this one is not.

One statement rather than a loop, so an agent with several hundred listings
costs one round trip. Non-agents have none, and the query is a no-op for them.

`reactivate()` deliberately does not reverse this: taking listings down is a
safety action and is automatic; putting them back in front of renters is a
decision, and belongs to the agent once their account works again.

**`if ($archived > 0) {`**

A bulk UPDATE fires no model events, which is why both follow-ups are
explicit calls rather than observers. The photos have to come down
with the listings (#113), or the platform is still serving the images
of an account it has just banned. And the catalogue cache must be
emptied, or the listings stay in search results until it expires
(Phase C1).

**`reactivate()`**

Lift a suspension. Tokens are not restored — the user logs in afresh.

**`assignRole()`**

Grant a role. Idempotent — re-assigning a held role is a no-op.

**`DB::table($target->roles()->getTable())->insertOrIgnore([`**

One statement, ON CONFLICT DO NOTHING (#238). syncWithoutDetaching()
read the user's roles and then inserted the missing one, so a double
click inserted it twice and the second request died on the
(user_id, role_id) index. Held already is held: the re-assign this
method always allowed. stripRole() detaches, so no soft-deleted row
is left behind for this to skip over.

**`stripRole()`**

Strip a role. Guards apply only to the admin role: an admin cannot
demote themselves, and the final administrator cannot be removed.

**`if ($role->name === UserRole::Admin->value && $target->hasExactRole(UserRole::Admin->valu…`**

hasExactRole, not hasRole: the owner satisfies `admin` through the
hierarchy without holding the role, and this branch is about the real
administrator set.

**`$adminCount = User::query()`**

Lock the current admin set for the duration of the transaction so
two admins concurrently stripping the last two administrators can't
both observe count > 1 and zero out every admin. (Postgres forbids
FOR UPDATE with aggregates, so we lock the rows then count them.)
Last-admin check first: a sole admin removing their own admin role
would zero out administrators — that takes precedence over the
self-demotion message, which then only fires when others remain.

## `app/Services/Audit/AuditService.php`

**`AuditService`**

Single entry point for the audit trail.

Built in Phase 12.2 to record what administrators do, and generalised here to
any actor. The forensic questions asked during an incident are mostly about
accounts rather than administrators — "when did this address change, and to
what" is the first thing anyone looks for in a suspected takeover, and nothing
recorded it until now.

**Deliberately not a log of everything.** Recording every action would put a
write on every request, grow without bound, and produce the single most
sensitive table in the system — a complete history of what every user did. The
trail covers a bounded set of security- and money-relevant events, enumerated
in {@see AuditAction}, and adding to it should be a decision rather than a
reflex.

**`record()`**

Append an audit row.

- `$actor`: null for events with no human behind them — a
                           scheduled sweep, a rate-limiter trip
- `$action`: stable slug, e.g. `user.suspended` (frontend maps copy)
- `$target`: the entity the action was performed against
- `$metadata`: reason / before-after / any context

## `app/Services/Auth/AccessTokenIssuer.php`

The only place that issues a sign-in token, for passwords and social sign-in.

**`$sameDevice = $deviceId !== null`**

Which earlier token this sign-in replaces. A device is its `X-Device-Id`,
never its name: "Chrome · Android" describes millions of phones, and matching
on it signed one phone out when another signed in, and hid the new-device
alert from the owner (#272).

Without a device id (a client that doesn't come through our Nuxt server) the
name is all there is, so the old rule stays, but only among tokens that have
no device id either. Such a client can't sign out an identified device.

**`forceFill(['device_id' => $deviceId])`**

Sanctum's token model doesn't accept `device_id` in mass assignment.

**`if ($detectNewDevice && ! $isKnownDevice) {`**

Sign-in only: at registration every device is new. Detection rides on live
tokens, so signing out and in again on one device alerts again: an accepted
launch trade-off that errs toward more security signals. Someone who clears
their cookies gets a new device id, so they are alerted too.

**`$token = $user->createToken($name, ['*']);`**

Abilities are explicit rather than left to Sanctum's default (audit
SEC-14). These are first-party SPA tokens: the client legitimately
needs the account's whole capability set, and authorization is
enforced by policies and middleware, not by abilities. Narrow this
list the day a restricted or integration token exists, and gate the
affected routes with Sanctum's `abilities:` middleware.

Tokens also carry the `sanctum.token_prefix` so a leaked one is
recognisable to secret scanners.

**`resolveDeviceName()`**

Prefer the client's device_name; otherwise the User-Agent, then a placeholder.

## `app/Services/Auth/AuthService.php`

**`AuthService`**

Handles user registration, login, and logout logic.

**`private const UNUSABLE_PASSWORD_HASH = '$2y$12$tFPZHk1LXcledUWCuqDYrOxN1S//vKWDMoAzJudLm4…`**

A valid bcrypt digest of a random string nobody holds, used as the
comparison target when no real password is available (unknown email, or a
social-only account). It exists purely so the compare costs the same as a
real one — see the constant-work note in login() (audit SEC-9).

The work factor is baked into the digest, so password_verify() ignores
config and always spends cost-12 effort here. Regenerate this if
BCRYPT_ROUNDS moves away from 12, or the two paths diverge in cost again.

**`private const MAX_FAILED_LOGINS = 10;`**

Per-account failed-login budget (audit SEC-12). Keyed on the email alone,
so it still bites when an attacker spreads attempts across many IPs — the
case the per-IP limiter cannot see. Only failures count and a success
clears the counter, so a legitimate user never spends their own budget.

The tradeoff is deliberate: an attacker can slow a targeted account for up
to the decay window. It is a backoff, not a lockout, and the threshold is
set well above realistic human error.

**`failedLoginKey()`**

Rate-limiter key for an account's failed logins. Lower-cased so casing
variants of the same address share one budget.

**`register()`**

Register a new user with role and profile.

`requires_country_confirmation` is true only when the country was
resolved from the request IP (the lowest-confidence signal). Explicit
and phone-derived answers don't trigger the confirmation UX.

The role is a typed parameter supplied by the controller, never read from
`$data`. Audit #25 [SEC-13] existed precisely because it *was* request-shaped:
a public endpoint let any caller self-declare `"role": "agent"`. Keeping it
out of the payload means the route decides, and a route cannot be forged.

- `$profileAttributes`: extra profile columns for role-specific signup (e.g. an agent's agency)

**`if (! str_contains($violation->getMessage(), 'users_email_unique')) {`**

Two sign-ups for one address at the same moment both pass
`unique:users,email`, and the one that inserts second lands here.
Only that rule means "already used": any other violation is a bug
and stays the error it is.

**`$user->profile()->forceCreate([`**

forceCreate: country_id and status are not mass-assignable (SEC-11).
Every value here is server-derived, never request-shaped.
publishing_enabled_at is intentionally absent, so it starts null: a
new agent can build inventory but reach no renter until an admin
approves their identity.

**`$user->sendEmailVerificationNotification();`**

Safe to queue inside the transaction: the `database` queue connection
sets after_commit, so no worker can pick this up before the user row
it describes is committed.

**`login()`**

Authenticate a user by email and password.

Multi-session: existing tokens are NOT revoked on login. Each login issues
a new per-device token. If the same device reconnects, its prior token is
revoked first to keep the sessions list tidy (see `AccessTokenIssuer`).

**`if (RateLimiter::increment($failureKey, self::FAILED_LOGIN_DECAY_SECONDS) > self::MAX_FAI…`**

The attempt is counted before the password is checked, and the count
it returns is the check (#233). Checking first and counting only after
a failed bcrypt verify let every request of a parallel burst through
before any was counted. On Redis the increment is atomic, so each
concurrent request gets its own number: the docs' pattern for an
endpoint that may receive many simultaneous requests. A success
clears the count below.

**`$hash = $user?->password ?? self::UNUSABLE_PASSWORD_HASH;`**

Constant-work compare (audit SEC-9). Reading `$user->password ?? ...`
into a variable BEFORE the boolean test is load-bearing: `! $user || !
Hash::check(...)` short-circuits, so an unknown email skipped bcrypt
entirely and answered measurably faster than a real one. The fallback
covers social-only accounts too — their password is null, and
password_verify() rejects an empty hash without doing any work.

**`logout()`**

Revoke the current access token for the given user.

## `app/Services/Auth/EmailChangeService.php`

**`EmailChangeService`**

Email-address changes, staged through `users.pending_email`.

The account's login identity never moves on request alone. A change is a
request until the new address proves itself, and the current address is told
about it while the account still belongs to its owner.

**`request()`**

Stage a change and send both halves: the confirmation to the new address,
the warning (with a cancel link) to the current one.

**`if ($user->password === null) {`**

Still refused for accounts with no password — the guard is not obsolete
now that #95 exists, it is what makes that flow necessary. Without a
password there is nothing to re-authenticate against, and an email change
with no re-authentication is the account takeover this whole staged flow
exists to prevent. The difference is that there is now a way forward.

**`$user->forceFill(['pending_email' => $newEmail])->save();`**

forceFill: pending_email is not mass-assignable — it feeds a change of
login identity, so it follows the same rule as profiles.status (SEC-11).

**`$this->audit->record($user, AuditAction::EmailChangeRequested->value, $user, [`**

Recorded in full here, unlike the masked value in the warning email:
this row is forensic evidence read only by the owner, not a message
shown to whoever may have requested the change.

**`confirm()`**

Complete a staged change. Returns the status the redirect reports.

The hash is matched against the *pending* address, so a link is dead as soon
as the pending change is cancelled or replaced by another request.

**`if (User::query()->where('email', $user->pending_email)->whereKeyNot($user->getKey())->ex…`**

Re-check at the authoritative moment: the address may have been
registered by somebody else since the request was made. The unique
constraint is the real arbiter, so the catch below is the race backstop
for two confirmations landing together.

**`'email_verified_at' => now(),`**

Confirming this link *is* proof of control, so the new address
starts verified. Identity verification (KYC) is untouched — an
agent does not lose their livelihood over a mailbox change.

**`$this->audit->record($user, AuditAction::EmailChanged->value, $user, [`**

The row an account-takeover investigation reaches for first.

**`cancel()`**

Abandon a staged change, from the cancel link in the warning email.

## `app/Services/Auth/OAuthStateService.php`

**`OAuthStateService`**

Issues and validates self-contained, signed OAuth state tokens. The state
carries the PKCE code_verifier and a one-time nonce so the callback can be
verified without any server-side session storage. The signing key is the
application's APP_KEY; replay protection uses the cache to mark consumed
nonces for the lifetime of the state TTL.

**`issue()`**

Issue a signed state and return both the state token and the PKCE
code_verifier (callers may need the verifier when building the redirect).

**`consume()`**

Validate a signed state and return the embedded code_verifier. Marks the
nonce as consumed to prevent replay.

**`$cacheKey = 'oauth.state.consumed.'.$payload['n'];`**

One step, not has() then put() (#237): two concurrent uses of one
state both found it unused before either marked it. add() is atomic.

**`generateCodeVerifier()`**

RFC 7636 §4.1: code_verifier is a high-entropy 43-128 char string from
the unreserved URL alphabet. 64 random bytes → 86 base64url chars.

## `app/Services/Auth/SocialAuthService.php`

**`SocialAuthService`**

Handles OAuth social authentication via Google, Facebook, and Apple. The
flow is fully stateless and BFF-driven: the Nuxt frontend asks Laravel for
a redirect URL, the browser authenticates with the provider, the provider
redirects to the Nuxt callback page, and Nuxt POSTs the {code, state} pair
back to Laravel for token exchange.

State integrity is enforced via the OAuthStateService (HMAC-signed,
one-shot, time-bound). PKCE binds the redirect to the callback so a stolen
authorization code cannot be exchanged without the original code_verifier.

**`generateRedirectUrl()`**

Build the provider authorization URL with our signed state and PKCE
code_challenge. The code_verifier is embedded inside the state, so the
callback can complete the PKCE handshake without server-side session
storage.

**`handleProviderCallback()`**

Validate the signed state, exchange the code (with the embedded PKCE
verifier) for the provider's access token, then resolve the local user.

**`resolveUser()`**

Match the provider account to a local user, applying Policy B: an email
collision with an existing local-only account is rejected (the user must
sign in with a password and link the provider explicitly).

**`return [DB::transaction(fn (): User => $this->createUserFromSocial($provider, $socialUser…`**

A savepoint: on PostgreSQL a failed insert would otherwise abort
the callback's whole transaction, and the second lookup with it.

**`return [$this->findExisting($provider, $socialUser) ?? throw $violation, false];`**

Another callback for this provider account created it after the
lookup above (#237): a double tap that started two OAuth flows.
Looking again signs that account in, and still refuses an email
that belongs to a different account. Once only: a violation the
lookup can't explain is a bug, not a race.

**`findExisting()`**

The local account this provider account signs in to, or null for a new one.

**`$user->profile()->forceCreate([`**

forceCreate: country_id and status are not mass-assignable (SEC-11).
Every value here is server-derived, never request-shaped.

**`defaultCountry()`**

Social signup currently has no country signal — default to CM until
Phase 5.5 Commit C wires phone/IP-based inference into this flow.

**`return $user->createToken($name, ['*'])->plainTextToken;`**

Same deliberate first-party wildcard as AuthService::issueToken,
where the reasoning is written out in full (audit SEC-14).

## `app/Services/Auth/TrustedDevice.php`

The device id the Nuxt server vouches for, or null. It is believed only from
a trusted proxy (TRUSTED_PROXIES) and only as a UUID, in lower case. Rate limits
and sign-in tokens share it, so they always agree on what a device is.

## `app/Services/Chat/ChatService.php`

**`createConversation()`**

Create a conversation linked to a visit or listing.

**`if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) {`**

Authorize before the duplicate short-circuit below. That branch
returns the conversation with participants.user + latestMessage
eager-loaded, so running it first handed the whole envelope to
anyone holding the visit UUID (audit QUAL-1).

**`$existing = Conversation::where('visit_id', $visit->id)->first();`**

Prevent duplicate conversation for same visit

**`$existing = Conversation::where('market_activity_id', $listing->id)`**

Prevent duplicate conversation for same user + listing

**`if (empty($data['visit_id'])) {`**

Lost a race creating the conversation for this visit — the
conversations.visit_id unique index rejected the duplicate, so
return the conversation the winning request created.

**`listConversations()`**

List conversations for a user with latest message and unread count.

**`showConversation()`**

Show a single conversation with participants.

**`markAsRead()`**

Mark a conversation as read for the given user.

**`broadcastTyping()`**

Broadcast a typing indicator to the conversation.

Lives here rather than in the controller so it passes through the same
ensureParticipant() gate as every other conversation action; firing the
events directly let a non-participant spoof a typing indicator at real
participants and confirm a conversation UUID existed (audit SEC-10/QUAL-15).

**`listMessages()`**

List messages in a conversation with cursor pagination.

**`sendMessage()`**

Send a message in a conversation.

**`editMessage()`**

Edit a text message. Sender-only authorization is enforced by
MessagePolicy at the controller boundary.

**`deleteMessage()`**

Soft-delete a message. Sender-only authorization is enforced by
MessagePolicy at the controller boundary. Retained for dispute
investigation.

**`sendSystemMessage()`**

Send a system message (no sender).

**`ensureParticipant()`**

Verify the user is an active participant in the conversation.

**`describeFile()`**

The metadata of a file stored on `chat.disk`. The stored name
is random and its extension comes from the content, never from the sender. The
sender's own file name is kept in the row, for the download.

## `app/Services/Country/CountryInferenceResult.php`

**`CountryInferenceResult`**

Outcome of a country inference attempt.

`source` records which signal produced the answer:
  - 'explicit' — client passed a valid country_iso_code
  - 'phone'    — parsed from phone + phone_code via libphonenumber
  - 'ip'       — resolved from request IP via MaxMind GeoIP2
  - 'default'  — none of the above worked; fell back to the platform default (CM)

Only the 'ip' source warrants a UI confirmation step. Explicit and phone-derived
answers are high-confidence; the 'default' fallback is intentionally silent and
should be invisible to the user (they'll see CM pre-selected and can change it).

## `app/Services/Country/CountryInferenceService.php`

**`CountryInferenceService`**

Resolves a Country from any combination of explicit ISO code, phone number,
and request IP at registration time.

Resolution order (first hit wins):
  1. Explicit `country_iso_code` from the client — trusts the user
  2. Phone + phone_code parsed via libphonenumber — high confidence
  3. Request IP resolved via MaxMind GeoIP2 — country-level, VPN-prone
  4. Platform default (CM) — silent fallback so registration never fails

The Reader is resolved lazily so a missing .mmdb file degrades gracefully
to the next signal instead of throwing — phone-only signups must keep working
even before `php artisan geoip:update` has been run on a fresh deploy.

**`infer()`**

Run the full inference chain and return both the resolved country and
the signal that produced it.

**`inferFromPhone()`**

Parse a phone number using libphonenumber and map its region code to an
active Country row. Returns null when the number is unparseable, invalid,
or maps to a region we don't operate in.

**`inferFromIp()`**

Look up the request IP in the GeoLite2-Country database and map the
returned ISO code to an active Country row.

**`resolveExplicit()`**

Resolve an explicit ISO code from the request to an active Country, or
null if it's empty or doesn't match an active country.

**`normalizePhone()`**

Build a libphonenumber-parseable string from the phone / phone_code pair.

Accepts the four shapes we see from the frontend:
  - phone = '+237699999999', phone_code = null   → '+237699999999'
  - phone = '699999999',     phone_code = '+237' → '+237699999999'
  - phone = '699999999',     phone_code = '237'  → '+237699999999'
  - phone = '699999999',     phone_code = null   → null (can't infer)

**`if (preg_match('/\d/', $phone) !== 1) {`**

Reject phones with no digits at all — libphonenumber will happily
parse "+237not-a-phone" as a bare country code with an empty NSN and
hand back the matching region, which is the wrong answer here.

## `app/Services/Listing/CatalogueCache.php`

**`CatalogueCache`**

The public catalogue's cache (Phase C1, spec §2).

## Version keys, not deletion

Every entry's key carries its family's version. Emptying a family is one
increment: the old entries become unreachable and expire on their own. A
write cannot delete entries one by one, because it cannot know every key it
affects, such as every filter combination a listing appears in.

## Families

- `listings`: the feed, the map, single listings and the location tree, whose
  counts move with every listing. Short-lived (`catalogue.cache.ttl`).
- `reference`: property types and amenities. Long-lived
  (`catalogue.cache.reference_ttl`).

## Invariants

- Values are plain arrays, never models or resources: `serializable_classes`
  is false, so an object would come back as an incomplete class.
- Payloads carry no viewer state, so one entry serves every caller. The
  fenced country is part of the key wherever the payload depends on it.
- A bump waits for the transaction to commit. Otherwise a request arriving in
  between would rebuild the entry from the old rows and keep it for the whole
  lifetime.

**`private ?array $deferred = null;`**

Families whose bumps {@see self::batch()} is holding back, or null outside a batch.

**`remember()`**

The cached payload, or a fresh one, built and kept.

- `$parts`: everything the payload depends on

**`bump()`**

Empty a family once the current transaction commits, or at once outside one.

Fails soft. The cache only exists for speed, and a bump runs in the middle
of writes that must finish: a suspension still has to take the agent's
photos down (#113) and write its audit row, and a later after-commit
callback (a queued job, a notification) must not be dropped. A missed bump
leaves entries stale for at most their lifetime; the error is reported.

**`batch()`**

Run bulk work with one bump per family at the end, not one per row.

The demo seed creates tens of thousands of rows. A bump per row would be
a Redis round trip each, for entries nobody can have cached yet.

**`version()`**

The family's current version.

Seeded from the clock rather than from 0. If Redis ever drops the key
(eviction, a manual delete), counting again from 0 could land on a
version whose entries are still alive.

**`canonical()`**

One request in a single spelling: keys sorted at every level, lists
sorted and de-duplicated. So `?a=1&b=2` and `?b=2&a=1` share an entry,
and so do two orders of the same amenities, which the service resolves
to a set anyway.

## `app/Services/Listing/ListingQuotaService.php`

**`ListingQuotaService`**

How many listings an agent may have live at once.

Phase 11 built the whole entitlement system — `features`, `plan_feature` JSONB
values, tier resolution, grants, grace periods — and then nothing ever called
it. `FeatureGate::can()` and `::limit()` had zero call sites, so every paid tier
enforced exactly nothing and every agent had unlimited listings. This is the
call site.

**`private const UNLIMITED = -1;`**

Sentinel stored in `plan_feature.value` for the paid tiers.

**`private const SWEEP_CHUNK_SIZE = 200;`**

Agents read per sweep iteration. Bounds peak memory on a full-platform pass.

**`assertCanPublish()`**

- Throws: when publishing would exceed the agent's plan

**`limitFor()`**

The agent's live-listing allowance, with the free plan as the floor.

`FeatureGateService::resolve()` returns null once a plan lapses and its grace
window closes, and `limit()` reports 0 for a null plan — so reading it
directly would mean an agent who never pays can publish **nothing**, while
`agent-free` sits in the database advertising five. The free tier is the
floor the paid tiers are measured against; without this it is unreachable
seeded data, which is the same defect this issue exists to fix one level up.

Deliberately local rather than a change to `resolve()`: the Phase 11 soft
paywall contract (active → grace → null) is relied on elsewhere, notably by
`SubscriptionResource` to distinguish "paid" from "granted" from "in grace".
Widening it globally is a separate decision.

Note what falls out of this for free: during grace the agent keeps the lapsed
plan's allowance, and when grace closes they drop to the free allowance —
the nightly check returns the extra listings to draft, and they cannot publish
again until they are back under the limit.

**`freeLimit()`**

The free tier's allowance — what an agent drops to once every paid plan and
its grace window are behind them. Null means unlimited.

**`limitFromPlan()`**

Read `max_active_listings` off a plan's pivot.

Deliberately reads the pivot directly rather than going through
`FeatureGateService::limit()`: that resolves the *user's* effective plan,
whereas both callers here have already decided which plan they mean.

**`sweepOverLimitAgents()`**

Return the extra listings of every over-limit agent to draft, and tell them.

**The condition is "active listings > current limit", not "plan expired".**
The over-limit state has two causes — a lapsed plan, and an admin lowering an
allowance through the plan-features API — and only the general form covers
both. Writing it as an expiry check would silently ignore half the cases.

There is also no event to hang this on: a plan does not expire actively, it
stops being current (audit #51). `subscriptions:check-expiring` fires *before*
expiry as a reminder; nothing fires at expiry or at grace-close. Hence a
scheduled sweep.

Naturally idempotent: after a sweep the agent is exactly at the limit, so the
condition cannot match again until they republish. Proven by test rather than
assumed.

- Returns the number of agents swept

**`User::query()`**

chunkById over agents, not listings — and it is load-bearing here rather
than habit. The filter is "has at least one active listing", and sweeping
an agent removes them from that set, so rows leave the result set as we
work. An offset-paginated `chunk()` would skip agents (the #32 lesson).

**`$this->featureGate->flush();`**

FeatureGateService memoizes plan resolution per user and is a
container singleton, so its cache is unbounded across a sweep of
every agent on the platform. Flushing per chunk keeps peak memory
proportional to the chunk rather than to the agent count.

**`PlanEnd::query()->whereNull('closed_at')`**

An agent who lost nothing gets a closed row too. An open one could be blamed
months later, when an admin lowers the free limit. The row of an agent whose check
failed stays open, so the next night can still name what ended.

**`sweepAgent()`**

- Returns whether this agent was over the limit and swept

Everything is checked again once the agent is locked, with an empty plan cache: an
agent can pay while the check waits. The listings also stay up until the announced day
when the check runs a little late and the plan ends a few seconds after its usual time.

An error on one agent is reported and the others are still checked.

**`endBehind()`**

What to name in the email. The row is created when no reminder prepared it, for example
when an admin moved the end date into the past. A closed row means that end is already
settled, so a limit lowered later is not blamed on it.

**`$this->mediaVisibility->syncForAgent($agent->id);`**

The listings are off the market; the photos have to follow (#113).

**`listingsAtRiskOnLapse()`**

How many listings an agent would lose if their plan lapsed right now.

Feeds the expiry reminder so the warning reaches only agents who would
actually lose something — a blanket warning is noise for the majority, who
are already inside the free allowance and lose nothing.

**`freePlan()`**

Tier 0 of the agent audience. Unique on (audience, tier_rank), so there is
exactly one.

## `app/Services/Listing/ListingService.php`

**`store()`**

Create a new market activity (listing) in draft status.

**`publish()`**

Publish a draft listing (set to active).

The plan's live-listing allowance is checked here rather than in the
controller, so it holds for every route into publishing — the same reasoning
that put the clearance check in the policy as well as the middleware (#25).

Drafting stays unlimited: the quota is on what renters can see, not on what
an agent may prepare.

**`User::query()->whereKey($listing->user_id)->lockForUpdate()->first();`**

One publish per agent at a time (#236). Two drafts published
together would otherwise both pass a quota that only one of them
fits, and the nightly sweep then takes every listing down. With
the agent's row locked, the count and the status change are one
step, and the listing is re-read so a publish that waited sees
the one before it.

**`Property::query()->whereKey($listing->property_id)->lockForUpdate()->first();`**

And the property, which photo changes lock too (#243), so a photo
deleted or swapped mid-publish waits instead of slipping past the
gates below. Users before properties, on every path.

**`reread()` and `assertMayStillPublish()`**

A publish can wait for the locks above. Meanwhile the listing or its property
may be deleted (404), or an admin may suspend the agent or revoke their right to
publish (403). The checks made before the wait no longer count, so they run
again. The codes and messages match the two middlewares.

**`lockUnlessLive()`**

Used by `update()` and `delete()` (#307). The policy refuses changes to live
content, but it looks before the change and without a lock. A publish can finish
in between. So the property is locked, as `publish()` does, and the listing is
read and checked again. `PropertyService` does the same for a property.

**`if ($listing->status === MarketActivityStatus::ACTIVE) {`**

The only refused source is "already live" (#53). Publishing from
ARCHIVED is not a defect to close: unpublish → edit → republish is the
only way to change a live listing (#102), and re-listing a home that
was let or sold is the normal end of the cycle.

**`$this->mediaVisibility->syncForListing($listing->fresh()->load(['media', 'property.media'…`**

Photos come back with the listing (#113).

**`conclude()`**

The home found its taker: a rental becomes RENTED, a sale SOLD (#53).

The outcome is read from the listing's own type rather than asked for, so
a rental cannot be marked "sold". It is not terminal — publish() takes a
concluded listing live again when the home comes back on the market — and
because the quota counts live listings only, concluding one hands the
agent their slot back. That is the incentive that keeps the board honest:
leaving a let home published costs them a slot.

**`$this->mediaVisibility->syncForListing($listing->fresh()->load(['media', 'property.media'…`**

Nothing links to the photos any more, so they come off the public
disk exactly as they would on archive (#113).

**`tileEagerLoads()`**

Eager loads for listing tiles (feed and agent profile): at most three
non-concealed images plus a count, and no amenities, which no tile renders.

The count sits on the property's own eager load because `withCount` on
the market activity would count the wrong relation.

Images only, in both the load and the count. Uploads accept video, and the
first upload becomes the cover whatever its type, so without the filter a
listing whose first upload was a video would lead its tile with a video
that has no variants, and `media_count` — which drives "N photos" and the
tile's shape — would count it as a photo.

**`forAgent()`**

One agent's live listings, for their public profile (#134).

Geo-fenced exactly like browsing: `$countryId` non-null restricts to that
country, null (admin) shows every one. Scoping this loosely would make
the agent profile a way around the fence that `search()` applies.

`id` breaks ties in `created_at` for the reason given on `search()`.

**`search()`**

Search and filter active listings.

`$countryId` is the geo-fence boundary: if non-null, only listings in
that country are returned. Pass null to see every active listing
(admin-only — controllers must enforce that).

**`$propertyFilters = array_filter(`**

One correlated subquery, not six. Each whereHas emits its own
EXISTS (SELECT … FROM properties …); null values (a present but
empty query-string key) are dropped so they never produce an
empty EXISTS. `false` and `0` are real values and survive.

**`$allowedSorts = ['created_at', 'price', 'available_from'];`**

`id` is the tiebreaker, in the same direction as the sort so a
(sort column, id) index serves both. `available_from` is a DATE and
prices repeat, so without it rows that tie have no defined order and
OFFSET pagination can repeat or skip them between pages — a tile seen
twice, or never, in infinite scroll.

**`mapPins()`**

Fetch lightweight pin data for the map viewport.

`$countryId` mirrors the geo-fence behavior of search(): non-null
restricts pins to that country, null (admin) shows everything.

**`$pins = $query`**

Newest first with `id` as the tiebreaker, matching the feed's default
sort. Without it the cap keeps whichever 500 rows the plan happens to
reach first. Page query only: ordering a COUNT is wasted work.

**`$covers = Media::query()`**

One query for every cover, however many pins there are. The cover id
was chosen per row in SQL; the rows themselves are loaded together so
MediaResource can build the variant URLs the feed tiles carry.

**`coverMediaIdSubquery()`**

Correlated subquery yielding the id of a listing's cover image.

Chooses exactly as {@see self::tileEagerLoads()} does — images only, not
concealed, primary first, then `order`, then `id` — so a pin and a tile
never show different photos of the same listing. At most one row per
property, so it cannot multiply pins the way a join would.

**`abbreviatePrice()`**

Abbreviate a price for map pin display (e.g. 75000 → "75K", 1200000 → "1.2M").

**`saveListing()`**

Save a listing for a user.

**`unsaveListing()`**

Unsave a listing for a user.

**`resolveFilterUuids()`**

Resolve UUID-based filter values to internal IDs for database queries.

## `app/Services/Listing/ListingTakedownService.php`

**`ListingTakedownService`**

Pulling an agent's live listings off the market.

Its own class rather than a method on `ListingService` or `ListingQuotaService`
because both of those would create a cycle: `ListingService` already injects
`ListingQuotaService`, and the quota sweep needs the take-down. Two callers with
unrelated motives — an admin revoking publishing rights, and the nightly quota
sweep — share one operation, so it sits beneath both.

**`returnLiveListingsToDraft()`**

Move every live listing back to draft, returning the uuids affected.

One statement with RETURNING rather than SELECT-then-UPDATE: the two-step
version leaves a window in which a listing is published between the read and
the write, and the audit record would then be wrong about what it took down.
It is also a single round trip regardless of how many listings an agent has —
the loop-and-save alternative would be one query per listing.

DRAFT rather than ARCHIVED: draft already means "not visible, still owned,
publishable again", so the reversal needs no new mechanism and ARCHIVED stays
reserved for the terminal ban path.

**`returnExtraListingsToDraft()`**

Keeps the best listings up to the limit (#301, decided 2026-12-26). The caller locks
the agent first, then the properties are locked, in the same order as publishing:
another order could deadlock. The ranking is read after the locks, so a listing published in
between is counted. `returnLiveListingsToDraft()` still takes everything, for a
revoked right to publish.

**`if ($uuids !== []) {`**

A raw UPDATE fires no model events: empty the catalogue cache by hand (Phase C1).

## `app/Services/Listing/MediaService.php`

**`uploadForProperty()`**

Upload files and attach them to a property.

**`$this->lockUnpublishedProperty($property->id, 'property');`**

One upload per property at a time (#237). The count decides the cover
photo and the order: two first uploads in flight together both read
zero and both marked a cover, and the single-primary index turned the
second into a 500 with its file left on the disk. A client uploading
photos as parallel requests hits that on every new property.

**`if ($type === MediaType::IMAGE) {`**

Queued rather than inline: encoding three widths in two formats
takes seconds per photo, and an agent uploading ten at once would
otherwise wait a minute on a spinner. The row exists immediately;
the derivatives arrive behind it.

The raw upload waits on the private `media.disks.uploads` disk, so its GPS
position is never reachable from the web (#178). A video stays there: nothing
removes its metadata yet (#261), and no client shows videos.

**`storeThenRecord()`**

- The files go to the bucket first, before the property is locked. Sending them
  to R2 takes time, and nobody else should wait for it.
- Each path is noted before its save. R2 can keep a file although its answer is
  lost, and that file must be deleted too.
- When something fails, the files are deleted unless the rows are already
  committed. The queue gets its jobs after the commit, so an error there leaves
  rows that still need their files.

**`replaceAvatar()`**

Replace a profile's avatar with an uploaded image (#135).

The same shape as a listing photo — stored, row created, processing
queued — so the avatar gets the same EXIF strip and derivatives. The
previous avatar is deleted rather than kept: a profile has one, and
orphaned files nobody can reach are just storage nobody audits.

**`'is_primary' => false,`**

Not primary. "Primary" picks the cover out of many photos, which a
profile does not have — the avatar is identified by
profiles.avatar_media_id. Marking it primary also collides with the
partial unique index on (mediable_type, mediable_id) WHERE
is_primary while the avatar being replaced is still there.

**`removeAvatar()`**

Remove a profile's avatar, if it has one. The nullOnDelete foreign key
clears the column; the row and its file go.

**`delete()`**

Delete a media file and its storage.

The file goes after the row: a delete refused under the lock must not
leave a photo pointing at a file that is gone.

**`setPrimary()`**

Set a media item as primary for its parent. The clear-then-set is wrapped
in a transaction so concurrent calls can't interleave into two primaries
(or none); the partial unique index on (mediable_type, mediable_id) WHERE
is_primary enforces the one-primary-per-parent invariant at the DB level.

**`lockUnpublishedProperty()`**

Locks the property a photo change touches, then checks the #102 freeze
again under the lock (#243).

The policy checks the freeze before the write. A publish committing in
between used to let the change land on a live listing, past the publish
gates. publish() takes the same lock, so the two take turns: a change that
waited behind a publish finds the listing live, and is refused as the
policy would have refused it. An avatar belongs to no property and takes
no lock.

**`owningPropertyId()`**

The property a photo belongs to: its own, or its listing's. Null for an
avatar.

## `ListingService::store()`: the agent first

Saving a listing makes PostgreSQL lock its property, then its agent, to check the
two references. `publish()` locks them the other way round, so the two could block
each other and one failed with an error. `store()` now locks the agent first.

## `app/Services/Listing/PropertyService.php`

**`delete()`**

The listings that are not live go with the property (#285). Without it they stayed in the
agent's list and could never be published. The photos go at the end of the retention period.

**`store()`**

Create a property and sync amenities.

**`update()`**

Update a property and sync amenities.

**`lockUnlessLive()`**

`update()` and `delete()` lock the property and check again that none of its
listings is live, because one may have been published since the policy looked
(#307).

**`resolveUuids()`**

Resolve UUID references to internal IDs for database storage.

## `app/Services/Media/ExifReader.php`

Reads the date a photo was taken, and nothing else. The position was stored until #322: it
often says where the person lives, and nothing used it.

Everything here fails soft. Most listing photos arrive through WhatsApp, which removes these
details. Warnings are hidden on purpose: `exif_read_data` gives one for any file without them.

The format has no time zone, so the date is read as UTC rather than guessed.

## `app/Services/Media/ImageProcessor.php`

**`ImageProcessor`**

The image engine, behind an interface so it stays a configuration choice.

GD is the default because it is the only engine present in every environment
this code runs in. Imagick and libvips are both faster and better on large
files, and neither is installed locally or in CI — defaulting to one would
mean a pipeline that cannot be tested where it is written.

Keeping the surface this small is what makes swapping engines cheap: three
operations, no engine types leaking through the boundary.

**`dimensions()`**

Source dimensions, read without decoding the image.

Separate from encoding because the pixel-count guard has to run *before*
anything allocates a buffer — checking after decoding defeats the point.

- Throws: when the file is not a decodable image

**`encode()`**

Scale down to at most `$width` and encode, returning the encoded bytes.

Never upscales: a source narrower than `$width` is encoded at its own size
so the caller can decide to skip that rung. Re-encoding also drops all
metadata, which is how EXIF removal happens — it falls out of producing a
derivative at all rather than being a separate step.

**`stripMetadata()`**

Re-encode at full size, stripping metadata, for the archival original.

## `app/Services/Media/ImageSignature.php`

**`ImageSignature`**

Two cheap, deterministic descriptions of an image: what it looks like, and how
sharp it is.

No model, no service, no API key. Both are classical image processing that runs
in milliseconds on a queue worker — which is the whole reason the "do we need
AI for this" question answers itself.

**`private const HASH_W = 9;`**

Hash grid. 9 columns give 8 comparisons per row, so 8 rows = 64 bits.

**`private const SHARPNESS_W = 256;`**

Sharpness is measured on a downscale — absolute size would make the score depend on megapixels.

**`perceptualHash()`**

64-bit difference hash, hex encoded.

dHash rather than a DCT-based pHash: it compares each pixel with its right
neighbour on a 9×8 greyscale thumbnail, so it describes *gradient direction*
rather than absolute values. That makes it naturally immune to the things
that change when a photo is re-uploaded — rescaling, recompression, a
brightness shift — while staying a few dozen lines with no DCT to get wrong.

Similarity is Hamming distance, never equality: two encodings of the same
room differ by a handful of bits, which is exactly the case worth catching.

**`sharpness()`**

Variance of the Laplacian — higher is sharper.

A blurred image has little high-frequency content, so the second derivative
is near zero everywhere and its variance collapses. It is the standard
cheap focus measure and needs no training data.

Computed by hand rather than with `imageconvolution()`, which clamps results
to 0–255 and would discard every negative response — destroying precisely
the signal being measured.

The number is **unitless and content-dependent**: a picture of a blank wall
scores low while being perfectly in focus. Treat it as "clearly unusable vs
plausibly fine", never as a quality ranking.

**`distance()`**

Bits differing between two hashes.

Returns the full width when either side is missing, so an unknown hash can
never be mistaken for a match.

**`for ($bit = 0; $bit < 4; $bit++) {`**

4 bits per hex digit.

**`return imagecolorat($image, $x, $y) & 0xFF;`**

Greyscale already, so any channel carries the value.

## `app/Services/Media/InterventionImageProcessor.php`

**`InterventionImageProcessor`**

Intervention Image v4, driven by `media.driver`.

The driver is resolved once per instance rather than per call: the service is
a singleton, and a queue worker processing a backlog would otherwise rebuild
the manager for every derivative of every image.

**`$size = @getimagesize($path);`**

getimagesize reads the header only — it never allocates a pixel
buffer, which is exactly what makes it safe to call on a file whose
decoded size has not yet been vetted.

**`$image = $this->manager->decodePath($path)->scaleDown(width: $width);`**

scaleDown, not scale: a no-op when the source is already narrower,
so a small original is never blown up into a bigger, worse file.

**`encoderFor()`**

`strip: true` on every encoder, always.

Re-encoding through a pixel buffer already discards metadata as a side
effect, but relying on a side effect for a privacy guarantee is how the
guarantee quietly stops holding — a future driver, or an encoder that
learns to preserve EXIF, would reintroduce #114 with nothing to catch it.
Asking explicitly costs nothing and states the intent.

**`default => new JpegEncoder(quality: $quality, progressive: true, strip: true),`**

Progressive: the image resolves in passes rather than top-to-bottom,
which is the difference between "loading" and "nearly there" on the
slow mobile connections most of this app's users are on.

**`encodeImage()`**

Kept for callers that already hold a decoded image.

## `app/Services/Media/ListingMediaGate.php`

**`ListingMediaGate`**

What a listing's photos must clear before renters see them.

Enforced here rather than at upload for two reasons. Computing a hash or a
sharpness score needs a decode, which #114 deliberately moved off the request;
and rejecting mid-batch gives an agent uploading ten photos a confusing partial
failure. Publish is already where the platform decides (quota, publishing
rights), so it is where one clear, actionable answer belongs.

**Every refusal names the offending photo.** "One of your photos is too small"
is not actionable when there are ten of them.

The minimum photo count (#131) is checked first and on its own terms: it is a
product rule, not a quality heuristic, so the `media.gates.enabled` switch
does not turn it off.

**`assertPublishable()`**

- Throws: when the listing has too few photos, or a photo would embarrass it

**`assertEnoughPhotos()`**

At least `media.min_photos_to_publish` images (#131, decision D5). Video
doesn't count, since a feed tile is a photo. The refusal carries the numbers
in `meta`.

**`problems()`**

One problem per photo, in display order. The agent's photo page and the
publish gate both use it, so the page can never call a photo good that the
gate then refuses.

- **Photos still being prepared block publishing** (2026-12-25). Before, they
  were skipped, so that a slow queue would not look like a rejected listing.
  That let an agent publish before any quality check ran, and showed the raw
  upload, with its GPS position. `LISTING_PHOTOS_PROCESSING` is its own code,
  so the client can say "wait" and not "refused".
- Preparation is not a quality check, so `media.gates.enabled` doesn't switch
  it off.
- A photo is compared with the earlier ones only. The first of two
  look-alikes stays good, and the later one names it in `duplicate_of`.

**`assertPublishable()`**

The error code is the first kind in `PhotoProblem` order. `meta.photos` lists
every photo to fix, so the agent corrects them in one go.

## `app/Services/Media/MediaPipeline.php`

**`MediaPipeline`**

Turns an uploaded image into the set of files the product actually serves.

Three things happen here, and the order between the first two is the whole
point of #114: **the date is read before anything re-encodes the file**, because
the new file has no metadata. The position is never read (#322).

Variants are addressed by convention, `m/{uuid}/{width}.{ext}`, rather than
recorded per row. Adding a width to the ladder then needs no schema change and
no backfill, and a take-down (#113) is a single prefix operation rather than a
walk over stored paths.

**`process()`**

Idempotent: re-running produces byte-identical derivatives and leaves the
original where it already is. That matters because the reprocess sweep and
a retried job can both land on the same row.

**`$attributes = [`**

EXIF is readable exactly once, on the first pass, from the raw upload.
Every later source is a file this pipeline already stripped — so a
reprocess that re-read it would find nothing and overwrite the stored
coordinates with null, silently erasing the signal it was built to
capture. The archived original existing *is* the marker that the read
has already happened.

**`'perceptual_hash' => $this->signature->perceptualHash($source),`**

Computed here, enforced at publish. Both need a decode, and the
decode is the work this job exists to keep off the request.
Recomputed on every pass: unlike EXIF they are derived from pixels,
which survive the round trip.

**`variantPath()`**

The public URL of one variant. Convention, not lookup.

A pooled demo row points at the shared pool's files (`demo:photos`); every
other row at its own.

**`poolVariantPath()`**

Where one variant of a demo pool photo lives (Phase C1).

**`if ($max > 0 && $pixels > $max) {`**

Checked before decoding: a file that is small on disk can be enormous
in memory, and the guard is worthless if it runs after the allocation.

**`writeDerivatives()`**

Encode the ladder: every configured width the source reaches, in every
format, and the smallest rung at the source's own width when the source
is narrower than all of them.

- `$pathFor`: where a width and format are stored
- `$skipExisting`: keep variants already on the disk (the demo pool)
- Returns how many files were written

**`if ($sourceWidth < $width && $width !== $smallest) {`**

Skip rungs above the source rather than upscaling into them: a
500px photo has no 1600px version worth serving, and writing one
costs storage to deliver a worse image. A source narrower than
every rung would otherwise produce nothing at all, so the
smallest rung is written at the source's own size.

**`buildPoolVariants()`**

Build one demo pool photo's variants (`demo:photos`, dev only), with the
same ladder and encoder an upload gets, so demo pages look like
production. Variants already on the disk are kept, so a restored CI
cache costs nothing.

- Returns how many files were written

**`archiveOriginal()`**

Keep a metadata-free full-size copy on the private disk, so the ladder can
change later without asking agents to re-upload.

**`discardUploadedCopy()`**

Remove the raw upload once the archive exists. It holds the GPS position, so
it isn't kept, even on a private disk.

**`localCopy()`, `copyToServer()`**

The image engine needs a real file, and a file on R2 has no local path. So the
source is copied to a temporary file, on every kind of disk, and deleted when
the work ends or fails. A copy of the wrong size stops the job: half a JPEG
still decodes, with a grey lower part.

**`discardAbandonedCopies()`**

A killed worker leaves its copy, with the GPS position. The next job on that
server removes copies older than any running job.

**`hidden: $media->concealed_at !== null`**

A job can run again after its photo was hidden. The sizes then go to
`concealed/` on the private disk. On the public one they would stay reachable,
because a photo already marked hidden is never hidden twice.

**`if ($media->isProcessed() && $this->hasUploadedCopy($media)) {`**

Only the last step failed, so only that step runs again.

Prefers the archived original so a reprocess does not depend on the
upload still being there; falls back to the upload on first run.

## `app/Services/Media/MediaVisibilityService.php`

**`MediaVisibilityService`**

Keeps served photos in step with what is actually on the market (#113).

Before this, "taking a listing down" removed it from search and left every
photo serving at its original URL forever — for a revoked agent, a frozen
fraudster, a swept over-quota listing and a banned account alike. The
enforcement removed the listing and not the content.

## The rule is a reference count, not a status copy

Photos hang off the **property**, and a property can carry several listings —
the same flat listed for rent and for sale. Concealing whenever *a* listing
leaves ACTIVE would blind a sibling listing that is live and innocent.

So: **a file is concealed when nothing visible still points at it.** Property
media is visible while the property has at least one ACTIVE listing; media
attached directly to a listing follows that listing alone.

## Why this is called explicitly rather than observed

A model observer would be the obvious mechanism and would silently miss the
most important path: {@see ListingTakedownService} deliberately uses one raw
`UPDATE … RETURNING` for correctness, and Eloquent events do not fire on bulk
statements. An observer here would give false confidence exactly where the
guarantee matters most.

**`private const CONCEALED_PREFIX = 'concealed/';`**

Where concealed derivatives are parked on the private disk. Prefixed rather
than renamed so the public key can be rebuilt exactly on restore.

**`syncForListing()`**

Re-evaluate everything a listing's change could affect: its own media, and
the property's, whose visibility depends on all sibling listings.

**`syncForProperty()`**

Property media is visible exactly while some listing on it is live.

**`syncForAgent()`**

Re-evaluate every property this agent owns.

Used by the bulk paths — revocation, the quota sweep, a ban — which change
many listings in one statement and cannot report per-property granularity.

## Lock the property first (#303)

Every path that changes a listing's status locks its property, then updates the
listing, then calls this service, all in one transaction. Two listings of one
property archived together would otherwise each see the other as still live, and
neither would hide the photos. Always keep that order: the reverse can deadlock
with `publish()`. Bulk paths use `Property::lockAllOwnedBy()`.

Deleting a listing or a property takes the same lock and checks again that
nothing is live. The policy checks before the lock, so a publish could finish in
between. The photos would then stay public with nothing left to hide them.

## Photos of drafts are private (#306)

Photos can only be uploaded while no listing of the property is live, so
`uploadForProperty()` marks every new photo as hidden when it saves it. The
pipeline then writes its sizes to the private disk, and publishing brings them
back like any other hidden photo. Each first publication moves its photos, so
they appear a few seconds after the text. Avatars are never hidden. Videos
aren't marked either: nothing would bring them back.

## Two marks (#303)

- `concealed_at`: visitors get no address for this photo. Set at once when a
  listing goes down, and cleared only when the files are public again.
- `files_pending_since`: the files haven't followed yet. It is saved in the same
  transaction as the listing change, so a crash can't lose the request.

On R2, moving one photo takes 24 requests. `SettlePhotoFiles` makes them, and
`media:settle-files` retries hourly what is still waiting.

**`orWhereNotNull('files_pending_since')`**

A job may be about to finish showing these photos. This update then waits for
its row lock and hides them again. Without it, they would stay public.

**`processedPhotosOf()`**

Nothing to move until the pipeline has produced derivatives. An upload
still waiting on the queue is not an error here.

**`settle()`**

The row is locked and the listing read again after the move. If the listing
changed meanwhile, the photo is marked as waiting. The change normally sent its
own job; if that one already ran, because the photo lock was lost, the hourly
sweep repairs the photo.

A pooled demo row shares its files with thousands of others, so hiding it is
the flag alone (Phase C1).

**`hideFiles()`**

Moved, not deleted: restoring a wrongly-suspected agent then costs a file
move rather than re-encoding their entire catalogue, which is what makes
{@see AgentPublishingService::restore()} cheap enough to actually use.

**`variantPaths()`**

Every variant key for this image.

Derived from the ladder rather than stored, which is what makes conceal and
reveal a fixed, predictable set of keys instead of a directory listing.

**`foreach ((array) config('media.widths') as $width) {`**

Deliberately the full configured ladder, not availableWidths(): a
concealed row reports no widths, so asking it would return nothing and
the reveal would restore nothing. Missing keys are skipped anyway.

## `app/Services/Monitoring/QueryMonitor.php`

**`QueryMonitor`**

Writes the slow-queries log (#229). It records three things: a single query
slower than `monitoring.slow_query_ms`, a unit of work whose queries add up
past `monitoring.query_budget_ms`, and, in production only, a lazy load that
everywhere else would have thrown.

Bound scoped, so each unit of work gets its own instance. The queue worker
forgets scoped instances before every job and Octane before every request,
and PHP-FPM builds a fresh application per request anyway. A budget, an
origin or a reported lazy load therefore never carries into the next unit.

Bindings are never written: they carry emails, phone numbers and document
hashes. The SQL, with its placeholders, is what identifies a query anyway.

**`private array $jobs = [];`**

Names of the jobs running in this unit, innermost last. A stack because
a job dispatched synchronously runs inside the request or job that
dispatched it, and the origin must go back to that one when it ends.

**`private array $lazyLoadsReported = [];`**

- Var: keyed "Model.relation"

**`queryExecuted()`**

Counts the query toward this unit's budget, and logs it if it alone was
slow. The budget is reported once, on the query that crosses it, with
the count so far: many quick queries point at an N+1, a few long ones
at a missing index.

**`lazyLoaded()`**

Logs a lazy load once per model and relation. Eloquent reports every
model in the collection, so a loop over 200 rows would otherwise write
200 identical entries.

**`origin()`**

What issued the query: the innermost job, else the route, else the
command. A job comes first because the worker running it is itself a
command, `queue:work`, which says nothing about the query.

A route is named by its template, "GET api/v1/listings/{listing}", so
one slow endpoint reads as one origin however many ids it is called with.

## `app/Services/Notification/NotificationDispatcher.php`

**`NotificationDispatcher`**

Single delivery gate for user notifications. Listeners send through here
instead of calling $user->notify() directly, so every notification is checked
against the type registry + the user's preferences first. The type key is read
from the notification's own databaseType() — no slug duplication at call sites.

## `app/Services/Notification/NotificationPreferenceService.php`

**`NotificationPreferenceService`**

Resolves whether a given notification type may be delivered to a user, and
persists user mute preferences. The delivery gate ({@see NotificationDispatcher})
consults isAllowed() before writing any notification row.

**`isAllowed()`**

A type is deliverable unless an admin has globally disabled it or the user
has muted it. Unknown/unregistered types are permissive (never silently
dropped) — every shipped type is seeded, so this only guards new emitters
that haven't been registered yet.

**`$type = $this->registry->find($typeKey);`**

Through the registry so the type row is read once per send rather
than twice — via() asks the same question moments later.

**`setMuted()`**

Set (upsert) a user's mute flag for a type.

## `app/Services/Notification/NotificationTypeRegistry.php`

**`NotificationTypeRegistry`**

Reads the notification type registry, once per request or queued job.

Registered as a **scoped** binding rather than a singleton: the registry is
admin-editable, and a singleton on a long-lived queue worker would keep
serving the state it saw when the worker booted. A scoped instance is rebuilt
for every job, so an admin muting a type or adding a channel takes effect on
the next notification rather than the next deploy.

Memoized within that scope because a single send asks twice — once for the
preference gate, once to resolve channels.

**`channelsFor()`**

Channels an admin has configured for this type, or null when the type is
not registered at all.

A null return means "not governed by the registry" — the notification's own
declaration stands. That is how the account-critical mail notifications stay
un-silenceable: they are deliberately absent from the registry.

**`forget()`**

Drop the memo. Used after an admin write inside the same request, so the
response reflects what was just saved.

## `app/Services/Onboarding/OnboardingService.php`

**`storeRenterSituation()`**

Create or update the user's renter situation.

**`updateRenterSituation()`**

Update the user's renter situation.

**`completeRenterSituation()`**

Mark the renter situation as completed.

**`storeSearchPreference()`**

Create a search preference for the user.

**`deleteSearchPreference()`**

Soft-delete a search preference.

**`resolveUuids()`**

Resolve UUID references to internal IDs for database storage.

## `app/Services/Payment/Contracts/PaymentProvider.php`

**`PaymentProvider`**

A payment gateway, reduced to the three things this application needs.

Deliberately three methods and no more. The routing layer already existed —
`payment_gateways`, the `country_currency_gateway` pivot and
{@see PaymentGatewayResolver} — expecting a driver that
was never written; `PaymentService` had a `match` with one arm.

**`initialize()`**

Start a charge and return where to send the payer.

**`verify()`**

Ask the provider, over an authenticated channel, what really happened.

Authoritative. Status decisions are made from this and nothing else.

**`referenceFromCallback()`**

Pull our own reference out of a callback body, and trust nothing else in it.

The callback is a *ping*: it says "look at this transaction", not "this
transaction succeeded". Providers differ in how they name the field and in
whether they authenticate the call at all, so extraction is the only part
that varies — the decision is always made by {@see self::verify()}.

## `app/Services/Payment/Data/PaymentIntent.php`

**`PaymentIntent`**

Everything a provider needs to start a charge, in provider-neutral terms.

The reference is ours, not theirs. Both providers accept a merchant-supplied
transaction id and key their status lookups on it, which is what lets the
verification path stay identical across drivers.

## `app/Services/Payment/Data/PaymentRedirect.php`

**`PaymentRedirect`**

Where to send the payer, and what the provider said while issuing it.

**`__construct()`**

- `$raw`: stored verbatim on the transaction, because
                                    the useful field in a failed initialisation is
                                    always the one nobody thought to map

## `app/Services/Payment/Data/PaymentVerification.php`

**`PaymentVerification`**

What the provider says about a transaction, asked over an authenticated
channel. **The only thing a status decision may be based on.**

A webhook payload is never sufficient: PayUnit documents no signature at all,
and even a signed CinetPay callback is only evidence that someone knew the
signing secret. Re-querying makes callback authenticity irrelevant — the worst
a forged ping achieves is a redundant lookup on a transaction the attacker
does not control.

**`__construct()`**

- `$amount`: what the provider says was actually paid; null when it
                              has not been paid, which is the case that matters
- `$gateway`: which provider processed it, null when none has

**`isSettled()`**

Whether this is safe to treat as money received.

Three conditions, not one — and the reason is a real observation rather
than caution. PayUnit returns `transaction_status: SUCCESS` on a
transaction that was merely *initialised*, with a null amount and a null
gateway. Reading the status alone would hand a paid subscription to anyone
who opens a checkout page and walks away.

So: the provider must say completed, must report an amount, and that amount
must match what was asked for.

## `app/Services/Payment/PaymentGatewayResolver.php`

**`PaymentGatewayResolver`**

Resolves the active payment gateway for a given (country, currency) tuple.

Backed by the `country_currency_gateway` pivot — one tuple can have multiple
gateways with one marked default. At launch only CEMAC × XAF × CinetPay is
active, but the resolver supports future expansion without changes to callers.

**`resolve()`**

- Throws: when no active gateway exists for the tuple

## `app/Services/Payment/PaymentProviderFactory.php`

**`PaymentProviderFactory`**

Maps a gateway code to the driver that speaks it.

The code comes from the `payment_gateways` table, so adding a provider is a
row plus a class — the pivot decides *which* countries and currencies reach
it, and this decides *how* to talk to it. Keeping those separate is what lets
a region move provider without a deploy.

**`default()`**

The configured default, for callers with no (country, currency) in hand.

**`throw new RuntimeException("No payment driver is registered for gateway '{$code}'.");`**

A gateway row exists but nothing implements it — the exact state
this codebase was already in, with `payment_gateways` and the pivot
built around a driver layer that had never been written.

## `app/Services/Payment/PaymentService.php`

**`PaymentService`**

Charges and reconciliation, provider-agnostic.

Everything gateway-specific lives behind {@see Contracts\PaymentProvider}. What
stays here is the part that must be identical whoever processes the money:
which transaction, for how much, and what happens once it is confirmed.

**`$payment->update(['status' => PaymentStatus::FAILED]);`**

The row exists either way, so a failed start is a FAILED payment
with the provider's own words attached rather than a gap.

**`handleWebhook()`**

Reconcile a transaction the provider has told us to look at.

**The callback is a ping, not evidence.** Only the reference is taken from
it; the outcome comes from an authenticated `verify()`. That is what makes
PayUnit's complete absence of webhook signing survivable — a forged callback
achieves one redundant status lookup on a transaction the sender does not
own — and it is stricter than trusting even a signed CinetPay body, which
proves the sender knew a secret and nothing about the payment.

Idempotent on the transaction: a second callback for a completed payment is
a no-op.

**`$verification = $this->providers->make($payment->gateway)->verify($reference);`**

Re-resolve from the row rather than trusting the caller: the gateway
that issued a transaction is the only one that can speak about it.

**`if ($verification->status === PaymentStatus::COMPLETED && ! $verification->isSettled((str…`**

`isSettled` requires a matching amount, not just a status. PayUnit
reports `SUCCESS` on a transaction that has only been initialised —
observed against their sandbox — so a status comparison alone would
activate subscriptions nobody paid for.

**`resolveReturnUrl()`**

Validate the return URL against the configured frontend host. Falls back to
the default subscriptions page when the caller passes a foreign host —
defence against open-redirect through user-controlled input.

## `app/Services/Payment/Providers/CinetPayProvider.php`

**`CinetPayProvider`**

CinetPay, moved behind the provider contract unchanged.

The behaviour is exactly what `PaymentService` did before — same endpoints,
same status mapping, same `code === '201'` success test. Only its shape moved,
so a provider swap is configuration rather than a rewrite.

**`referenceFromCallback()`**

CinetPay signs its callbacks, and that signature is still verified at the
controller before this is reached. The reference is nonetheless all that is
taken from the body: a valid signature proves the sender knew the secret,
not that the transaction succeeded.

**`mapMethod()`**

Carried over verbatim from the pre-refactor PaymentService, substring
matching and all: the provider returns free-form labels like "MTN Mobile
Money" or "VISA", and an exact-match table would silently start returning
null the first time one is reworded.

## `app/Services/Payment/Providers/PayUnitProvider.php`

**`PayUnitProvider`**

PayUnit — https://developer.payunit.net

Basic auth on the API user/password, plus the application token as `x-api-key`
and a `mode` header choosing sandbox or live. The application token differs
between the two modes, so a mode/token mismatch produces auth failures that
look exactly like bad credentials.

**`'total_amount' => (int) round((float) $intent->amount),`**

Whole units. PayUnit rejects a decimal string here, and XAF has no
minor unit anyway.

**`verify()`**

⚠️ **`transaction_status` alone is not evidence of payment.**

A transaction that has only been *initialised* — nobody has paid it, and
possibly nobody ever will — comes back as:

    "transaction_status": "SUCCESS",
    "transaction_amount": null,
    "transaction_gateway": null,
    "message": "payment in progress"

Observed directly against the sandbox, not inferred. Mapping that status to
COMPLETED would hand a paid subscription to anyone who opens a checkout page
and walks away.

So a missing amount is treated as *not yet paid*, whatever the status says,
and {@see PaymentVerification::isSettled()} additionally requires the amount
to match what was charged.

**`'SUCCESS' => ($amount !== null && $gateway !== null)`**

Only claim completion when the provider also reports what was taken
and which gateway took it. Either being null means it has not been
paid, regardless of the word in the status field.

**`referenceFromCallback()`**

PayUnit documents **no webhook signature, HMAC or verification header**.

That is survivable only because nothing here trusts the body: the reference
is extracted and everything else is discarded, then {@see self::verify()}
asks over an authenticated channel. A forged callback therefore achieves one
thing — a redundant status lookup on a transaction the sender does not own.

**`mapMethod()`**

PayUnit names the processor rather than the instrument — `CM_MTNMOMO`,
`CM_ORANGE`, `WORLD_VISA` — so the same substring matching the CinetPay
driver uses maps them onto the shared enum.

## `app/Services/Profile/ProfileService.php`

**`update()`**

Apply a partial update to the user's profile and, the first time the
profile crosses the completion threshold, stamp profile_completed_at and
dispatch ProfileCompleted (which the grant + notification listeners
observe). Only mass-assignable fields are written; status, country, and
referral_code are intentionally excluded from the Fillable set.

The names and the phone are saved on the user, the rest on the profile, in one
transaction.

**`updateAccount()`**

A new number or country code clears `phone_verified_at`: the proof was for the
old number. Sending the same number again keeps it.

**`markCompletionIfReached()`**

Stamp profile_completed_at and fire ProfileCompleted the first time a
profile crosses the threshold.

Public because the avatar is uploaded on its own endpoint since #135: if
completion were only ever judged on PATCH /profile, an agent who writes
their bio first and uploads their photo last would never cross it, and
the grant that completion earns would never be issued.

One-way on purpose. Removing the avatar afterwards does not un-complete
the profile, because the grant it earned is not clawed back either.

**`isComplete()`**

The completion threshold mirrors the ProfileCompleted contract: a bio, an
avatar, and a reachable business phone together signal a profile that is
useful to other users on the platform.

## `app/Services/Report/ReportService.php`

**`ReportService`**

Phase 9.3 — User-submitted reports.

Submission is idempotent on (reporter, target) — the same user reporting
the same target twice returns the existing row rather than creating a
duplicate. Admin review either upholds (reputation penalty on the target)
or dismisses (no-op for now; chronic spam reporters can be addressed via
the existing admin role-strip path).

**`submit()`**

Submit a new report. Idempotent on (reporter_id, reportable_*).

Self-reports are blocked at the service layer — a user can't report
themselves or their own listings.

**`try {`**

The existence check above is the fast path; the (reporter, target)
unique constraint is the race backstop. A concurrent double-submit
loses the insert and returns the existing row rather than surfacing a
500 to the client (the documented safe-retry contract).

**`existingReport()`**

The existing report by this reporter against this target, if any.

**`review()`**

Admin reviews a pending report. Upheld → reports_against++ on the
target user (or listing owner) + trust recompute. Dismissed → audit
row updated, no reputation effect.

**`if ($freezePublishing && $outcome === ReportStatus::UPHELD) {`**

Deliberately outside the transaction above. `revoke()` opens its own and
notifies the agent *after* committing it — called from inside ours, that
mail would go out while this transaction was still open, and a rollback
would leave an agent told their publishing was frozen when it was not.

The cost is that a failure here leaves an upheld report without its
freeze. That is the right way round: a visible error an admin can retry
beats an email that cannot be recalled.

**`freezeReason()`**

What the agent is told, and what the audit row records.

The admin's resolution notes when there are any — they are written for a
human and describe the actual finding. Falling back to an empty string would
reach the agent's mailbox as a blank line under "Reason:", so the report's
own reason stands in when notes were left off.

**`targetUser()`**

The user a report ultimately lands on. Users → themselves; listings →
their owner.

Public because the freeze-publishing guard (#96) has to answer "is this
report's target an agent?" before the review is accepted, and the answer
must come from the same resolution that applies the reputation penalty —
two implementations of "whose report is this really" would eventually
disagree, and the disagreement would be silent.

**`resolveTargetUserId()`**

Map a polymorphic target to the user whose reputation absorbs the
penalty. Users → themselves; listings → their owner.

## `app/Services/Review/ReviewService.php`

**`submit()`**

Submit a review for a completed visit.

**`try {`**

The exists() check above reads before this insert writes, so a double
submit passes it twice. `reviews.visit_id` is unique, and the second
insert gets the answer the check would have given rather than a 500
(#237). Its own transaction, so a caller's survives the violation.

**`getAgentReviews()`**

Get visible reviews for an agent.

**`show()`**

Get a single review with relationships.

**`adminIndex()`**

List all reviews for admin (including hidden).

**`toggleVisibility()`**

Toggle a review's visibility (admin action).

## `app/Services/Review/TrustScoreService.php`

**`recompute()`**

Recompute the trust score for a given user.

**`return DB::transaction(function () use ($userId): TrustScore {`**

Locked, with the counters read from the locked row (#238). The
counters move by atomic increments elsewhere, and a recompute that
read them first and wrote later could save a score missing an event
that landed in between, until the next recompute. Under the lock,
recomputes take turns, and a waiting one sees what the last committed.
The callers that hold other locks (report, visit) take this one last.

**`getScore()`**

Get the trust score for a user, creating a default one if it doesn't exist.

## `app/Services/Security/StorageSafety.php`

**`StorageSafety`**

Production files go to Cloudflare R2 (#300). A bucket is all public or all
private, so a wrong setting can publish every private file at once. The deploy
guard refuses:

- a file kind kept on the server's own disk
- a private file kind in the public bucket
- identity documents in a bucket, or with a key, that other files use
- a public bucket whose key also opens private files
- a disk that hides failed saves
- a public address without https, on `r2.dev` (rate-limited, for tests), or on
  the S3 address (signed requests only)
- an endpoint with a path: a bucket name there would receive every file

`problems()` gives at most one line per setting: the first thing to fix.

## `app/Services/Security/PhpSecurityFloor.php`

**`PhpSecurityFloor`**

Whether the PHP running the app has the critical security fixes it needs (#248).

It started with CVE-2026-109618 and CVE-2026-109619 ("php2shell", fixed on
2026-10-21), which let anyone run code on a PHP server without signing in.
Since 2026-12-24 it requires the releases of 17 December 2026: 8.4.28 and
8.4.29 together fix 29 more CVEs (#263). The deploy guard refuses any build
older than the listed release of its minor version.

A minor version missing from the table fails too: a new PHP version is
added deliberately, once someone has checked it carries the fixes. The next
PHP security release is one line in FIXED_RELEASES, with REASON updated.

**`public const FIXED_RELEASES = [`**

The first release of each minor version that has every fix in REASON.

**`public const REASON = 'the PHP security releases of 17 December 2026';`**

What the releases above fix, as the guard names it.

**`__construct()`**

- `$running`: the PHP version to judge: the one running this process unless a test names another

**`problem()`**

Why this PHP must not serve the app, or null when it has the fixes.

The whole version string is compared, which version_compare() gets right
on both counts that matter. A distribution's build tag starts with a
digit (`8.4.29-1+ubuntu24.04.1+deb.sury.org+1`) and ranks above the bare
release. A pre-release (`8.4.29RC1`, `8.4.29-dev`) ranks below it, and
rightly fails: a release candidate may predate an embargoed fix.

## `app/Services/Setting/PlatformSettingService.php`

**`PlatformSettingService`**

Resolves platform configuration with a DB override layer on top of the static
config files. The whole settings table is cached as one array keyed by `key`
(reads happen on hot paths — visit booking, feature gating), busted whenever
an admin writes an override via {@see flush()}.

**The cache holds plain data, never models (#142).** `config/cache.php` sets
`serializable_classes => false`, so the production `database` store hands any
cached object back as `__PHP_Incomplete_Class`. Caching the rows as Eloquent
models made every read after the first throw, and the test suite's `array`
store, which never serializes, could not see it.

**`public const CACHE_KEY = 'platform_settings.v2';`**

Versioned because the old key may still hold the pre-#142 model payload:
it was cached forever, and reading it back throws. A new key means a
deploy never reads a stale entry, with no cache-clearing step to forget.

**`get()`**

Effective value for a key: the DB override when set, otherwise the config
default (or the provided $default when the config key is absent too).

**`all()`**

Every setting's stored override and value type, keyed by `key`. Scalars
only, so it survives the cache round trip.

**`flush()`**

Drop the cached collection so the next read rebuilds from the database.

## `app/Services/Subscription/FeatureGate.php`

**`FeatureGate`**

Thin user-scoped facade over FeatureGateService — exists so call sites read as
`FeatureGateService::for($user)->can('heatmaps')` instead of passing the user
to every method.

**`defaultAudience()`**

Most feature checks know which audience they live in (e.g. listing-quota
checks are inherently agent-scoped). When the call site does not specify
one, fall back to whichever audience the user has the highest active tier
in, then renter, then agent — so a user with no subscription still gets
a deterministic answer.

## `app/Services/Subscription/FeatureGateService.php`

**`FeatureGateService`**

Resolves what a user can do based on their currently effective plan.

Per-instance memoization keeps repeated `can()`/`limit()`/`effectivePlan()` calls
within a single request from re-querying the database. The service is registered
as a singleton in the container, so all callers in a request share the same cache.

Phase 11.4 extends resolution to cover the soft-paywall grace window: once a
grant or paid subscription expires, the previous plan stays effective for
`platform_setting('subscription.grace_days')` more days. During grace, `can()`/`limit()`
answer as if the plan were still live, but `isInGracePeriod()` flips so callers
(notably SubscriptionResource) can surface an upgrade banner.

**`private array $resolutionCache = [];`**

Memoized plan resolutions, keyed "{user_id}:{audience}".

**`private array $paidPlanCache = [];`**

Memoized paid-only plan lookups, keyed "{user_id}:{audience}".

**`private array $featureCache = [];`**

Memoized feature values per plan id, keyed "{plan_id}:{feature_slug}".

**`effectivePlan()`**

Highest-tier plan currently granting access — either via an active
subscription/grant, or, when none is active, the most recently expired
record within the grace window. Returns null only when the user has
never had a plan in this audience (or every prior record has aged out
of grace).

**`effectiveUntil()`**

When access is set to lapse. During an active plan, the underlying
subscription/grant's `ends_at`/`expires_at`. During grace, `grace_until`.
Null when the user has no effective plan.

**`isInGracePeriod()`**

True when the user's most recent subscription/grant has expired but
the configured grace window has not yet closed.

**`graceUntil()`**

Timestamp at which grace-window access lapses. Only populated while
the user is in grace; null while a plan is still active or once grace
has closed.

**`paidPlan()`**

Highest-tier active *paid* subscription plan, ignoring grants and grace.
Drives the SubscriptionResource `paid_plan` field so the frontend can tell
"Premium because they paid" from "Premium because of a launch grant".

**`can()`**

Resolves whether the user's effective plan grants the given feature.

Bool features → returns the stored boolean. Non-bool features →
returns true when the plan declares any value for the feature.
No effective plan → false.

**`limit()`**

Numeric limit for the feature. `-1` is the "unlimited" sentinel.
Returns 0 when the user has no effective plan or the plan does not
declare the feature.

**`$active['plan']->tier_rank > 0`**

A running free plan doesn't cancel the extra days of a paid one. An admin can give the
free plan to anyone, and the listings would then come down before the announced day.
For the same reason, a free plan that ended is never counted as the last plan.

**`resolveActive()`**

Pulls the highest-tier currently-active plan from subscriptions + grants.
Each table is queried independently (instead of a SQL UNION) so we can
return both the resolved plan and the underlying record's expiry. Between two
records of the same tier, the later end wins: the agent keeps the plan until then.

**`resolveMostRecentlyExpired()`**

Finds the subscription/grant whose expiry is the most recent past timestamp
still inside the grace window. When both a sub and a grant fall in the
window, the one with the later expiry wins — that was the user's most
recent live access.

## `app/Services/Subscription/GrantService.php`

**`GrantService`**

Issues promotional grants per the four launch mechanisms (launch_promo,
signup_trial, action_earned, referral) plus manual admin grants. All
mechanisms go through this service so idempotency and audit semantics
live in one place.

**`applySignupGrants()`**

Apply every launch_promo and signup_trial campaign currently live.
Called from the registration flow.

**`issueForAction()`**

Issue grants for every action_earned campaign matching the given trigger
(one per audience). Idempotent per (user, campaign) so re-firing the
same trigger does not stack grants.

**`issueReferralPair()`**

Issue both halves of a referral pair (inviter's reward + invitee's reward).
Returns [inviterGrant, inviteeGrant] when newly issued, [null, null] when
the pair has already been issued (idempotent) or no live referral
campaign exists.

**`$existingInvitee = UserGrant::query()`**

Invitee can only redeem one referral code in their lifetime.

**`$existingInviter = UserGrant::query()`**

Each (inviter, invitee) pair earns the inviter exactly one reward.

**`try {`**

The existence checks above are the fast path; the referral partial
unique indexes are the race backstop. If a concurrent delivery of the
same pair beat us here, one of the inserts violates its index — roll
back both halves and report the pair as already issued.

**`issueManual()`**

Issue an arbitrary admin/support grant. The reason is mandatory so the
audit trail explains why a free upgrade was given.

**`issueForCampaign()`**

Idempotently issue (or return) a grant for the given campaign. Returns
the existing grant when one already exists for (user, campaign). Internal
helper — callers go through the public issue* methods above.

**`try {`**

The existence check above is the fast path; the (user_id, campaign_id)
partial unique index is the race backstop. A concurrent delivery of the
same trigger loses the insert and returns the winning row.

## `app/Services/Subscription/SubscriptionService.php`

**`SubscriptionService`**

Orchestrates `user_subscriptions` lifecycle. Today: activates a row when
the payment webhook reports a successful charge. Phase 11.6+ will add
renewal flows; auto-renew is deferred until tokenized payments land.

**`activateFromPayment()`**

Activate a paid subscription from a completed PaymentTransaction.

Idempotent on `user_subscriptions.cinetpay_ref` (unique-indexed): a
repeat call with the same gateway transaction id returns the existing
row rather than creating a duplicate. Per-user FeatureGateService cache
is flushed so the next `effectivePlan` lookup in the same request sees
the new subscription.

## `app/Services/Verification/VerificationService.php`

The identity agreement is recorded in the same transaction as the request: if the submission fails, neither is kept.

**`submit()`**

Submit a new identity verification (or resubmission after rejection).

- `$data`: Keys: document_type, document_number, document_file (UploadedFile), selfie_file (UploadedFile)

**`if (isset($data[$field])) {`**

The back is absent for a passport, which has no reverse — see
SubmitVerificationRequest.

**`try {`**

The pending check above reads before this insert writes, so two
submissions in flight together both pass it. The partial unique index
allows one under review per user (#237), and the loser gets the answer
the check would have given. Its own transaction, so a caller's survives
the violation on PostgreSQL.

**`rescue(fn (): bool => Storage::disk($disk)->delete(array_values($stored)));`**

Whatever failed, no row points at these files, and an identity document must
not stay in storage without one. `rescue()` reports a failed clean-up and lets
the first error through.

**`approve()`**

Admin approves a pending verification.

**`$this->assertDocumentNotAlreadyApproved($locked);`**

Re-assert the one-identity-one-account invariant at approval time. The
submit-time check can be bypassed when two accounts submit the same
document number before either is approved (neither is APPROVED yet),
so this is the authoritative gate. The partial unique index on
(document_number_hash WHERE status = approved) is the race backstop.

**`IdentityVerified::dispatch($approved->user);`**

After commit: the grant, booking and publishing clearance follow a
decision that stands.

**`reject()`**

Admin rejects a pending verification with a reason.

**`$rejected->user->notify(new IdentityRejectedNotification($reason, canResubmit: $rejected-…`**

A null cooldown means the attempt budget is spent, so the message has to
stop inviting a resubmission the service would refuse.

**`lockPending()`**

The verification, re-read under a row lock, if it is still pending (#235).

Two admins working one queue can open the same item together. Read again
under the lock, the second decision sees the first instead of overwriting
it, and only the first one's email or event goes out.

**`getStatus()`**

Get the latest verification for a user.

**`listPending()`**

List all pending verifications (admin view), longest wait first (#291). The id
breaks ties: without it, two requests from the same second could swap places
between pages, and one would be skipped. Roles and profile are loaded for every
row because the resource reads both.

**`loadForReview()`**

What the admin resource needs for a single request, including who decided it.

**`assertDocumentNotAlreadyApproved()`**

Reject approval when another account already holds an APPROVED verification
for the same document number. Mirrors the submit-time check but runs at the
authoritative moment (approval), closing the window where two accounts both
pass the submit-time check before either is approved.

**`hashDocumentNumber()`**

HMAC-SHA256 of the document number using a server-side pepper. A database
leak alone is insufficient to brute-force document numbers without also
obtaining the pepper from the application environment.

## `app/Services/Visit/VisitConfirmationService.php`

**`VisitConfirmationService`**

Phase 9.1 — no-show penalty mechanic.

Drives the platform's reputation response to visits that aged past their
scheduled time without confirmation. Replaces escrow's role of deciding
who "wins" when a visit doesn't go as planned: now the unconfirmed party
absorbs a no-show count on their trust score and the visit is marked
EXPIRED. Scanning lives in the scheduled command; the policy lives here.

**`private const SCAN_CHUNK_SIZE = 200;`**

Rows read per scan iteration. Bounds peak memory on a backlog.

**`processOverdue()`**

Scan SCHEDULED visits whose grace window has closed and apply no-show
penalties. Returns the number of visits processed so the calling
command can surface a count.

Penalty rules:
  - Only renter confirmed → agent no-showed.
  - Only agent confirmed → renter no-showed.
  - Neither confirmed    → renter no-showed (the renter booked the
    slot; absent any signal we hold them responsible).
  - Both confirmed → handled by the existing confirm() flow, never
    reaches this service.

**`Visit::query()`**

Chunked rather than ->get() (audit MED-3): a backlog — the scheduler
paused, or a spike in bookings — would otherwise pull an unbounded
result set into memory.

chunkById, not chunk: penalize() transitions each row out of
SCHEDULED and therefore out of this result set. Offset pagination
would skip rows as the set shrinks under it, whereas an id cursor is
unaffected.

**`expireUnanswered()`**

Expire PENDING requests whose visit time has passed (#50). Returns the
number expired.

No trust penalty and no VisitNoShow: an unanswered request is not a
no-show, since nobody agreed to be anywhere. What expiring buys is the
renter's `max_concurrent_pending` slot, which a request the agent never
answered held forever. No grace window either: `accept()` refuses once
the time has passed, so by then the request is already dead.

One bulk UPDATE, not a chunked scan: nothing is loaded into memory, and
the `status` predicate is re-checked per row under PostgreSQL's
READ COMMITTED, so a concurrent accept() that commits first is skipped.

**`penalize()`**

Apply the no-show penalty + state transition for a single visit. Public
so future flows (e.g. an admin "force-expire" action) can reuse it.

**`if ($locked->status !== VisitStatus::SCHEDULED) {`**

Defend against double-processing inside concurrent command runs.

**`TrustScore::query()->firstOrCreate(`**

Ensure the trust_scores row exists (new users may not have
hit the recompute pipeline yet) before incrementing.

**`if ($offender !== null) {`**

Dispatched after the transaction commits, not inside it (audit
MED-3). The listener writes a notification row synchronously by
design (see the Phase 10 entry in devLog), so firing it while the
lockForUpdate was still held meant the visit row stayed locked for
the duration of that write — and would stay locked for the duration
of any slower listener added later.

Null offender means the row was already processed by a concurrent
run and the transaction short-circuited; nothing to announce.

**`resolveOffender()`**

Returns the user id of the party who failed to show. See class docblock
for the rule table.

**`return $visit->renter_id;`**

Neither confirmed — the renter booked it, the renter holds the bag.

## `app/Services/Visit/VisitDisputeService.php`

**`VisitDisputeService`**

Phase 9.2 — Admin dispute resolution.

Resolves a DISPUTED visit into a final state. Reputation effects are
symmetric: upheld punishes the agent, dismissed punishes the renter
for raising a false dispute. Audit row in `visit_dispute_resolutions`
is the single source of truth on who decided and when; the unique
constraint on `visit_id` enforces "one resolution per visit, ever".

**`applyReputationPenalty()`**

Apply the reputation penalty for the given outcome. Returns the user id
whose trust score was touched so the caller can trigger a recompute.

Upheld dispute → agent.disputes_lost++ (the renter "won" — they raised
a legitimate concern). Dismissed dispute → renter.reports_against++
(the renter raised a false claim — same penalty as a third-party report).

## `app/Services/Visit/VisitService.php`

**`VisitService`**

Lifecycle service for visits. Post-Phase 14 the platform no longer touches
transactional money — `visit_fee` is informational only and is settled
directly between renter and agent off-platform. Cancel/confirm/dispute fire
reputation events (wired in Phase 9), not escrow transactions.

**`book()`**

Book a visit. Pure scheduling — no payment flow. Visit_fee is copied
from the listing as informational metadata only.

**`User::whereKey($renter->id)->lockForUpdate()->first();`**

Serialize concurrent bookings by the same renter so the duplicate
and pending-cap guards (check-then-insert) cannot be raced by a
double-submit. The renter row lock forces parallel requests to run
one at a time; the partial unique index below is the final backstop.

**`cancel()`**

Cancel a visit before completion. Authorization (caller must be a party)
is enforced by VisitPolicy at the controller boundary.

**`if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {`**

Checked on the locked row, never the passed-in model (#234): a
dispute, completion or expiry landing first would otherwise be
overwritten with CANCELLED.

**`accept()`**

The agent accepts a request: PENDING → SCHEDULED, and nothing else.

Accepting is deliberately not attendance (#129). When one call did both,
every scheduled visit already carried the agent's confirmation, so the
nightly sweep could never find an agent who failed to turn up.

A request whose time has passed can't be accepted: the agent cancels it
and the renter books a new time. The sweep expires it otherwise.

**`confirm()`**

Either party confirms they attended the visit. If both have now
confirmed, mark the visit COMPLETED.

Only an accepted (SCHEDULED) visit whose time has arrived can be
confirmed. Allowing it earlier let a renter confirm a pending request
and have the agent's acceptance complete a visit that never happened.

- `$data`: Optional: latitude, longitude

**`if ($visit->status !== VisitStatus::SCHEDULED) {`**

Re-validate status against the freshly locked row. The guard above
reads the stale passed-in model, so a concurrent dispute() (which
flips only status) could otherwise let a DISPUTED visit be confirmed
through to COMPLETED.

**`dispute()`**

Renter disputes the visit. Authorization (renter-only) is enforced by
VisitPolicy at the controller boundary. Reputation event side effects
are wired in Phase 9; for now this only flips the status.

**`if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {`**

On the locked row, as in cancel() (#234).

**`listForUser()`**

List visits for a user (as renter or agent).

Trust signals (trustScore, latestVerification, completed_visits_count)
are eager-loaded on the renter regardless of viewer — the resource layer
decides whether to expose them.

**`renterWithTrustSignalsEagerLoader()`**

Eager-loader closure for the renter relation that pulls trustScore +
latestVerification and counts completed visits in a single subquery.
Shared between the list and show paths so both views surface the same
data to the agent.

**`assertBookable()`**

Shared preconditions for booking. Country + listing-state + duplicate
guards + concurrent-pending throttle. KYC is enforced by the
`verified.id` middleware before this method runs.

**`assertPendingThreshold()`**

Throttle: a renter can hold at most `visits.max_concurrent_pending`
visits in PENDING or SCHEDULED state. Replaces escrow's economic
friction now that no funds are held. Cancelling or completing an
existing visit re-opens a slot.

Uses HttpResponseException so this surfaces as a proper 429 instead of
the controller-mapped 500 used by the other domain-rule violations
above — the throttle is operationally meaningful to clients (they need
to know to retry after resolving an existing request) so it warrants
a dedicated status code.

## `app/Services/Media/MediaFiles.php`

**`MediaFiles`**

Every place a photo's files can be: the upload, the public sizes, their parked
copies under `concealed/`, and the original. Deleting a photo used to remove
the upload only, which the pipeline had already discarded (#202).

**`pathsByDisk()`**

The public files come first: they matter most if a deletion stops halfway.

A demo photo shares its files with many rows (`pool_key`), so they are never
deleted with one row.

**`preview()`**

Archiving moves the public sizes to the private disk. The agent still has to
see them to edit the listing, so this looks in both places.

## `app/Services/Auth/TwoFactorService.php`

The second sign-in step of admins (#295): a six-digit code from an authenticator app, or one of eight recovery codes.

- Every change runs with the user's row locked. Two requests sent together can't both use the same code.
- A code is accepted from one step (30 seconds) before or after, and `last_used_step` refuses it a second time. That includes the code that turned the protection on.
- `begin()` refuses once the protection is on. Otherwise someone who only knows the password could replace the key with theirs.
- The key is encrypted and the recovery codes are hashed with `APP_KEY`. After a planned change, `APP_PREVIOUS_KEYS` keeps both working. Without it, codes answer `TWO_FACTOR_RESET_NEEDED` and every admin needs a reset.
- Parameters that hold a code are `#[SensitiveParameter]`. A recovery code stays valid when an error undoes its use, so it must not reach the log.
- Emails go through `rescue()`. The work is already saved by then, and an error would hide the recovery codes, which are shown once.
- A reset does not clear the hourly limit. Someone with the password can use it up, so change the password as well.
- `reset()` also deletes every session, because a lost phone may still be signed in.
- **Known limit:** until an admin turns the protection on, whoever holds the password can turn it on instead. The email sent at that moment is the warning. New admins should do it right after they get the role.

## `app/Services/Listing/LiveListingRanking.php`

Which listings an agent keeps when the plan ends: their own choice, then the most
saved, the most visit requests, the newest publication.

Only other people count, and each person counts once per listing. Otherwise an
agent could push up a listing by saving it or by booking visits. A cancelled
visit still counts, because it shows interest. A listing published before
2026-12-26 has no publication date, so its creation date is used.

## `app/Services/Listing/KeptListingsService.php`

The agent's own choice, saved as `kept_at` on the listing. A choice only counts
while the listing is online, and publishing clears it, so an old choice never comes
back. A partial choice is completed by the ranking. `choose()` locks the agent, then the
properties: without the second lock, a suspension at the same moment could deadlock. The update skips the model
events, because the public catalogue doesn't show the choice.

`planEnd()` and `lastPlanEnd()` feed the message above "Mes annonces". The second
one is shown for `subscription.end_notice_days` days, and only when listings really
went to draft.

## `app/Services/Subscription/PlanCoverageService.php`

The one place that says until when an agent is covered. It looks at every
subscription and offer of a paid agent plan and takes the latest end. A cancelled
subscription doesn't count before its end, as in `FeatureGateService`.

`effectiveUntil()` answers another question: when the best plan of today ends. With
two different plans the two dates can differ. Every agent plan above the free one
allows unlimited listings today. If one gets a lower number, an agent could lose
listings when the best plan ends, before the date given here.

## `app/Services/Subscription/PlanCoverage.php`

The dates an agent reads. The last day is the day of the last second covered, in
Douala: a promotion that ends at midnight on 30 June has 30 June as its last day.
`comesDownOn()` is the day of the first nightly check after the extra days, so the
emails announce the day it really happens.

## `app/Services/Subscription/PlanEndReminderService.php`

`plan_ends` holds one row per agent and per day the listings come down.
`reminded_days` is the smallest reminder already sent. This gives three rules
without other bookkeeping: a second run sends nothing, a server stopped for a day
sends the missed reminder with the real number of days left, and a new end date
starts a new row. An agent within the free limit gets one email only, but is warned
again if they go over it later.

## `app/Services/Subscription/PromotionGroup.php`

Which agents a promotion is for (#301). Everyone with the agent role whose account isn't
suspended, optionally limited to agents who own a property in one of the chosen
neighbourhoods, and to sign-up days. Suspended agents who come back get it later, from the
hourly task.

The days an admin picks are days in `subscription.timezone`. They are converted to UTC
before they reach the database, because Eloquent drops the time zone when it saves a date.
The end is the next midnight, not included.

## `app/Services/Subscription/PromotionForecast.php`

The dates and numbers the admin sees before deciding. They come from `PlanCoverage`, the
same code that decides when listings come down, so the screen can't promise another day.

After a change of the last day, no reminder is shown before the day of that change: it was
never sent.

`impact()` leaves out agents who are covered longer by a subscription or another offer.
Once the listings came down, it reads what really happened from `plan_ends`.

## `app/Services/Subscription/PromotionDeliveryService.php`

**`giveNextBatch()`**

Works in batches so that one job never runs too long. The promotion is locked and read
again for each batch: an admin may have stopped it or moved its end since the job was
queued, and a grant with the old date must never appear after that.

**`lock('for no key update')`**

Not `lockForUpdate()`. Writing a reminder locks the agent, then needs a light lock on the
promotion for its foreign key. Giving the plan locks the promotion, then needs the same
light lock on the agents. With the full lock, the two could wait for each other forever.

**`withTrashed()`**

At most once per agent: a grant an admin removed isn't given again an hour later.

**`announce()`**

`announced_at` is written before the email is queued and removed again if that fails, so
the hourly task retries it and nobody gets two.

**`changesSomethingFor()`**

No start email to an agent with a running paid subscription: "nothing to pay" would be
wrong for them. None either when another offer lasts longer. They still have the grant, so
the promotion takes over if the subscription ends first.

## `app/Services/Subscription/PromotionService.php`

What an admin can do. Before the first day everything can change. After it, only the last
day, or stop. Each action locks the promotion before it checks its status.

**`'slug' => 'promotion-'.…`**

A hash of the name and the first day. The unique index on the slug is what refuses a form
sent twice, which would give two promotions and two emails to everyone. Capitals and extra
spaces don't make another name. A readable slug could be too long, or the same for two
names made of symbols. A stopped or deleted promotion gives
its slug back, so the same name can be used again.

**`stop()`**

The grants change before the promotion: its slug is unique, so writing it takes a lock that
makes reminders wait.

Ends the promotion now. The 7 extra days that every plan has do the rest. The email leaves
the same day through `WarnOfStoppedPromotion`.

## `PlanCoverageService`: the last morning

A plan that ends at 06:00 has used its extra days at 06:00 seven days later, but the
listings only come down at the next nightly check. `current()` covers the agent until that
check, so the last reminder and the choice stay available. `lapsed()` still looks at the
extra days alone, because the nightly check must also handle a run that starts late.

## `PlanEndReminderService::warnOfStop()`

Counts as the reminder for the number of extra days (7), so the next ones are 3 and 1
days before. The daily reminder records the same number for a stopped promotion, because
it can run before the job that warns everyone.

## `ListingService::saveListing()`

Removing a saved listing only soft-deletes its row, and that row still holds the unique
`(user_id, market_activity_id)`. Saving again therefore restores it (#312). It gets a new
creation date, because the list shows the latest saves first.

## `app/Services/Agreement/AgreementService.php`

An agreement counts when the newest line for that document is "given" and carries the current version. Older lines stay as history.

`assertCompleteForSignUp()` protects Google sign-up: it runs before the account is created, so nothing about the person is stored without their agreement. The register routes do the same check in their form requests.

Agreements sent by someone whose Google account already exists here are recorded too: the client can't know in advance which case it is.

`record()` locks the person's row first, so two requests sent together record the agreement once.

Staff never need to agree: the admin app has no screen for these texts. The role is read only when something is missing, so ordinary requests don't pay for it.

Changing a version makes everyone agree again. Change it only when the meaning of the text changes, not for a typing mistake.

## `app/Services/Retention/`

One small class per kind of data in `Rules/`: `due()` says which rows have reached the end of
their period, `erase()` removes one of them. `DataRetention` runs them in a fixed order:
photos before listings, and listings before properties, because each one points to the next.

- **Read again under a lock.** Each row is looked up again with `due()` just before it is
  erased. Someone may have written in an old conversation since the list was made.
- **One failure doesn't stop the rest.** It is reported, counted, and tried again the next day.
- **Files first, row second**, for identity photos and chat. If storage fails, the row still
  points to the file. Listing photos work the other way: the row goes and the existing job
  `DeletePhotoFiles` removes the files with its own retries, as when an agent deletes a photo.
- **`expected()`** is the count of the dry run. Properties go last, so theirs also counts the
  ones that only wait for their photos and listings.

**`OpenCases`**

Chat is evidence. It stays while a visit is disputed or a report waits for a decision, on the
visit, the listing or one of the people. A dispute counts for every chat about that listing:
a chat hangs on a visit or on a listing, never on both. The photos of such a listing stay too.

**`DeletedListingsRule`**

A listing with a visit stays hidden and is not erased: visits are kept, and they need it. Its
photos go.

**`RetentionPeriods::invalid()`**

Refuses a period that is missing, below one day or not a whole number. The settings are read
strictly: a plain cast turns `3 653` into 3 days and `off` into on. `cutoff()` checks again, so
no other caller can skip the check.

**Used again while it is being erased**

`ChatService::addMessage()` and `ListingService::saveListing()` lock the old row first. Either
the task sees that it is in use again, or the person gets a clear answer.

## `app/Services/Verification/IdentityPhotos.php`

`eraseAllOf()` runs when a person takes back their agreement. A request that was still waiting
is withdrawn, since nobody can decide without the photos. A decision already taken stays: it
doesn't need them any more. A withdrawn request still counts as an attempt, otherwise sending
and withdrawing would get round the limit.

## `app/Services/Chat/MessageFiles.php`

Raises an error when storage refuses, so that the row that points to the file stays.
