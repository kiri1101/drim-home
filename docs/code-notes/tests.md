# Notes: tests

## `tests/Feature/Admin/AdminCrossModuleE2ETest.php`

**`beforeEach(function (): void {`**

Phase 12.7 — cross-module end-to-end wrap.

Each test drives a real admin action through the HTTP API and asserts the
effect lands in a *different* subsystem: suspension (12.1/12.2) → auth gate,
campaign config (12.4) → grant/feature-gate, notification preferences (12.5)
→ the Phase 10 delivery gate. Per-module behaviour is covered in the module
test files; these only verify the seams hold together.

**`$this->seed(RoleSeeder::class);`**

AuthService::register + role assignment look up roles by name.

**`e2eGateFor()`**

Resolve a fresh, cache-flushed gate service (memoization is per-instance and
survives within a request; tests need a clean read after mutations).

**`$this->withToken($userToken)->getJson('/api/v1/auth/me')->assertOk();`**

The user's token works before suspension. (The sanctum guard caches the
first-resolved user across requests in a single test, so forgetGuards()
before each identity switch forces re-resolution from the new bearer.)

**`app('auth')->forgetGuards();`**

Admin suspends through the API — audited + tokens revoked.

**`app('auth')->forgetGuards();`**

The previously-working token is revoked → 401.

**`$freshToken = $this->postJson('/api/v1/auth/login', [`**

A fresh login mints a token (the endpoint is public), but EnsureActiveAccount
blocks every authenticated request → 403 ACCOUNT_SUSPENDED.

**`it('activating the launch promo makes new signups receive a launch grant the gate resolve…`**

── Launch promo flip (12.4) → grant + feature gate ──────────────────────────

**`$before = e2eRegister('before@e2e.test');`**

Before the flip: a signup gets the standard trial but NO launch grant.

**`$campaign = PromotionalCampaign::query()->where('slug', 'launch-promo-renter')->firstOrFa…`**

Admin activates the renter launch promo via the campaign config API.

**`$after = e2eRegister('after@e2e.test');`**

After the flip: a new signup now also receives a LAUNCH-sourced grant, and
the gate resolves the premium plan it confers.

**`it('a muted notification type is suppressed when a real admin action fires the event', fu…`**

── Muted notification type (12.5) → Phase 10 delivery gate ──────────────────

**`$this->withToken($muted->createToken('phone')->plainTextToken)`**

The muted user silences identity_verified through the preferences API.
(forgetGuards() before each identity switch — the sanctum guard caches the
first-resolved user across requests in a single test.)

**`foreach ([$mutedVerification, $controlVerification] as $verification) {`**

Admin approves BOTH verifications through the real endpoint → IdentityVerified fires.

**`expect($muted->notifications()->where('type', 'identity_verified')->count())->toBe(0)`**

Same event, diverging only on the per-user preference: the muted user gets
nothing, the control user gets the notification.

## `tests/Feature/Admin/AdminMetricsTest.php`

**`$agentPlan = Plan::factory()->forAgents(5)->create();`**

Subscriptions (pinned agent plan; tier_rank 5 avoids the seeded 0–2).

**`PaymentTransaction::factory()->completed()->create(['plan_id' => $agentPlan->id, 'amount'…`**

Revenue: one completed (counted) + one pending (ignored). plan_id is
pinned to the existing plan — PaymentTransactionFactory would otherwise
roll a random Plan and risk the (audience, tier_rank) unique collision.

**`->and($second->json('data.generated_at'))->toBe($first->json('data.generated_at'))`**

generated_at sits inside the cached payload on purpose: it reports
when the snapshot was taken, so a dashboard shows its true age rather
than claiming every response is live.

**`->and(implode(' ', $queries))->not->toContain('payment_transactions');`**

The audit's acceptance criterion — no aggregate re-runs within the
TTL. payment_transactions is touched by the revenue aggregate and by
nothing else on this request, so it is the cleanest single witness.

**`config(['cache.default' => 'database']);`**

config/cache.php sets `serializable_classes => false`, so the `database`
store refuses to unserialize *any* class and hands back
__PHP_Incomplete_Class. This suite runs the `array` store, which does not
serialize at all — so an object slipping into the snapshot (a Collection
off a `pluck()`, say) passes every other test in this file and breaks the
live dashboard on every cache hit. Only running the real store catches it.

**`$cached = $metrics->overview();`**

miss: computes, serialises, stores

**`expect($cached)->toEqual($computed)`**

hit: comes back through unserialize()

**`$admin = User::factory()->withRole('admin')->create();`**

A grouped count returns no rows when there are no subscriptions, and an
empty PHP array encodes as `[]` where a populated one encodes as `{}`.
Seeding the audiences at zero keeps one shape for the client.

## `tests/Feature/Admin/AdminPlanFeatureConfigTest.php`

**`it('lists every plan with its feature values for an admin', function () {`**

---- The registry: read + authorization -------------------------------------

**`expect(featureValueOf('agent-free', 'listing_analytics'))->toBeNull();`**

agent-free is seeded with no listing_analytics pivot at all.

**`$admin = User::factory()->withRole('admin')->create();`**

-1 means unlimited; nothing below it has a meaning. Left unguarded, -5
makes ListingQuotaService compare `0 >= -5` and block the agent from
publishing anything, with no error anywhere to explain why.

**`it('enforces an admin-raised allowance at the publish endpoint', function () {`**

---- Real enforcement: the edit changes behavior at the call site ------------

**`$this->actingAs($agent)`**

At the seeded allowance of 2, a third listing is refused.

**`it('does not clobber an admin-configured feature value when the seeder re-runs', function…`**

---- The seeder must not clobber what an admin configured -------------------

**`$plan = agentFreePlan();`**

The create path has to keep working, or a feature value added to the seeder
could never reach a deployment that already has the plan row.

## `tests/Feature/Admin/AdminSettingsConfigTest.php`

**`expect(platform_setting('subscription.grace_days'))->toBe(14)`**

The override is a layer on top — config itself is untouched.

**`$this->actingAs($admin)`**

Clearing the override reverts to the config default.

**`config(['cache.default' => 'database']);`**

config/cache.php sets `serializable_classes => false`, so the `database`
store hands any cached object back as __PHP_Incomplete_Class. This suite
runs the `array` store, which never serializes, so caching the settings
as Eloquent models passed every test while every platform_setting() call
after the first threw in production. Only the real store catches it: the
first read below is a cache miss, every later one a hit through
unserialize().

**`config(['cache.default' => 'database']);`**

The old key was cached forever. After a deploy it still holds a payload
that unserializes to __PHP_Incomplete_Class, so the service must not read it.

**`it('enforces an overridden max_concurrent_pending at the booking endpoint', function () {`**

---- Real enforcement: the override changes behavior at the call site --------

**`$this->actingAs($admin)`**

Tighten the concurrent-pending cap to 1 via the admin API.

**`$listing = MarketActivity::factory()->active()->create();`**

already at the new cap

## `tests/Feature/Admin/AdminUserManagementTest.php`

**`it('matches a first and last name typed together', function () {`**

---- Search semantics after the trigram rewrite (#34) ------------------------

**`$admin = User::factory()->withRole('admin')->create();`**

Search now runs against one concatenated string, so a term spanning two
columns matches — which is how an admin actually types a name. The four
separate ILIKEs this replaced could never match it.

**`$admin = User::factory()->withRole('admin')->create();`**

The one way the concatenation could fail silently: `NULL || 'x'` is NULL
in PostgreSQL, so without `coalesce(phone, '')` every phoneless user would
drop out of every search while the query still looked perfectly correct.

**`$admin = User::factory()->withRole('admin')->create();`**

Unescaped, a term containing % silently matches every user in the table.

## `tests/Feature/Admin/AgentPublishingRevocationTest.php`

**`$agent = approvedAgent();`**

Most investigations end in nothing, and pulling an innocent agent's listings
costs visibility that cannot be given back.

**`->and($draft->fresh()->status)->toBe(MarketActivityStatus::DRAFT)`**

DRAFT, not ARCHIVED — archived is reserved for the terminal ban path.

**`expect($metadata['listing_uuids'])->toBe([$listing->uuid])`**

The count alone would not answer "which listings did we pull" months later.

**`it('surfaces upcoming visits without touching them', function () {`**

--- Visits are surfaced, never cancelled ---

**`$agent = approvedAgent();`**

Cancelling runs through the trust-score machinery and would penalise renters
for a platform-initiated action, so the admin decides per visit instead.

**`it('freezes edits to live listings while publishing is withdrawn', function () {`**

--- Live listings freeze while revoked ---

**`$agent = approvedAgent();`**

Otherwise the agent could rewrite a listing renters can still see, after a
reviewer had already looked at it.

**`->and($listing->fresh()->status)->toBe(MarketActivityStatus::DRAFT);`**

Putting listings back in front of renters is the agent's decision.

**`expect($live->fresh()->status)->toBe(MarketActivityStatus::ARCHIVED);`**

ARCHIVED, not DRAFT: suspension is terminal, and draft would say "coming back".

## `tests/Feature/Admin/AuditLogTest.php`

**`$this->actingAs(User::factory()->withRole('admin')->create())`**

The trail records what administrators do, so administrators must not be its
audience. An audit log reviewed by the people it watches is a formality.

**`$user = User::factory()->create();`**

The trail is no longer admin-only. "When did this address change, and to
what" is the first question in a suspected takeover, and nothing recorded it.

**`$log = app(AuditService::class)->record(null, 'account.password_reset');`**

Scheduled sweeps and rate-limiter trips have no human to attribute.

## `tests/Feature/Admin/NotificationConfigTest.php`

**`it('still delivers when nothing is muted or disabled', function () {`**

---- Delivery gate (the listener retrofit) ----------------------------------

## `tests/Feature/Admin/SuperAdminTest.php`

**`$owner = superAdmin();`**

One change in hasRole() covers all 11 admin route groups and every policy,
because EnsureRole delegates to it.

**`$admin = User::factory()->withRole('admin')->create();`**

The hierarchy is one-directional.

**`it('refuses to grant the superadmin role over the API', function () {`**

--- Not assignable through the API ---

**`$target = User::factory()->withRole('renter')->create();`**

Eliminates the escalation rather than guarding it: an admin cannot promote
themselves or a colleague, whatever they send.

**`it('refuses to suspend the owner', function () {`**

--- Not an administrable target ---

**`$owner = superAdmin();`**

The account that oversees the admins is the one that must stay reachable.

**`it('does not count the owner as an administrator for the last-admin guard', function () {`**

--- The last-administrator guard still counts real admins ---

**`superAdmin();`**

The owner satisfies `admin` through the hierarchy but does not hold the
role, so they must not make the real administrator set look larger than it
is — otherwise the last genuine admin could be stripped.

**`$this->actingAs($other)`**

Now one real admin remains; the guard must fire.

## `tests/Feature/ApiDocsTest.php`

**`it('serves the docs ui page on local environment', function () {`**

── Scramble API Docs Access ────────────────────────────────────

## `tests/Feature/Auth/AccountStateOnMeTest.php`

**`beforeEach(function (): void {`**

#133 (decision D3): three screens branch on account facts /auth/me did not
return. Sign-in & security needs to know whether there is a password to
change or one to set; Confirm email needs the address awaiting confirmation;
the agent home needs to know whether listings can go live, and why not.

**`$agent = User::factory()->withRole('agent')->create();`**

Both are the owner's alone: a pending address becomes the login identity,
and whether an account has a password tells an attacker how to attack it.

**`$admin = User::factory()->withRole('admin')->create();`**

Revocation clears the same column that "never approved" leaves empty, so
only the identity check can tell the two apart. Driven through the real
revoke endpoint so the status tracks what revocation actually does.

## `tests/Feature/Auth/AgentRegistrationTest.php`

**`'zone_coverage' => [doualaNeighbourhoodUuid('Bonanjo'), doualaNeighbourhoodUuid('Akwa')],`**

Picked from the reviewed list, so references, not names (#167).

**`$agent = User::factory()->withRole('agent')->create();`**

The whole point of gating the capability rather than the role: onboarding
continues while the identity sits in the review queue.

**`$agent = User::factory()->withRole('agent')->create();`**

Defence in depth: the middleware gives the caller a usable error code, but
the policy is what any future call site inherits. #25 happened because a
route group looked sufficient and was not.

## `tests/Feature/Auth/AuthTest.php`

**`it('registers with default CM country and no confirmation flag when no signals are presen…`**

── Country inference at registration (Phase 5.5 Commit C) ────────────────

## `tests/Feature/Auth/EmailCaseTest.php`

**`insertRawUser()`**

#225: PostgreSQL compares text case-sensitively and phone keyboards capitalise
the first letter of a field. An address must match whatever its case.

## `tests/Feature/Auth/EmailChangeTest.php`

**`Notification::fake();`**

Otherwise a typo at registration is unrecoverable: they can never confirm
the address they cannot read, and every other route is gated.

**`Notification::fake();`**

The hash covers the pending address, so cancelling invalidates any link
already in flight — no revocation list to maintain.

## `tests/Feature/Auth/EmailVerificationTest.php`

**`verificationUrlFor()`**

Build the link the notification would send, without going through mail.

**`$user = User::factory()->emailUnverified()->create();`**

A real token rather than actingAs(): logout revokes the current access
token, and actingAs() supplies a TransientToken with nothing to delete.

**`$user = User::factory()->emailUnverified()->create();`**

The hash binds the link to the address it was sent to, so a link generated
before an address change cannot confirm the new one.

## `tests/Feature/Auth/PasswordResetTest.php`

**`Notification::fake();`**

Otherwise this endpoint is a free account-existence oracle for anyone with
a list of emails — the same leak the login timing fix closed (SEC-9).

**`$user = User::factory()->create();`**

The property that makes this flow different from the signed links used for
email verification: those are idempotent, this one grants account control.

**`$this->actingAs(User::factory()->create())`**

Without this the endpoint is a password change with no re-authentication —
a takeover primitive for anyone holding a stolen session.

**`it('unblocks an email change for a social account once it has a password', function () {`**

--- The gap this closes for #78 ---

**`$this->actingAs($user)`**

Refused while there is nothing to re-authenticate against.

## `tests/Feature/Auth/SessionTest.php`

**`Auth::forgetGuards();`**

The Auth manager caches resolved guards across HTTP requests inside the
shared test container; reset it so the next bearer-auth call hits the DB
instead of returning the previously cached user.

## `tests/Feature/Auth/SignUpRaceTest.php`

**`beforeEach(function (): void {`**

Two sign-ups for one address at the same moment (a double click, a retry,
two tabs) both pass `unique:users,email`; then one inserts first, and the
other hits users_email_unique. That second one must read as "address
already used" (422), not a server error (500).

The race is recreated deterministically: just before a request's own
insert, a competing row lands, as a simultaneous request's would.

**`raceTheNextSignUp()`**

Lands a competing user just before the next User insert, with whatever $collide decides.

**`raceTheNextSignUp(function (User $user): array {`**

Same uuid, different address: a real bug, never "address already used".
The uuid is chosen here and given to both rows, because this listener runs
before HasUuid fills one (HasUuid keeps a uuid that is already set).

## `tests/Feature/Auth/SocialAuthTest.php`

**`$verifier = app(OAuthStateService::class)->consume($state);`**

The issued state must verify cleanly via the service.

**`$unchanged = User::where('email', 'collide@example.com')->firstOrFail();`**

The local account must not be silently linked.

## `tests/Feature/Chat/ChannelAuthorisationTest.php`

**`'broadcasting.default' => 'reverb',`**

The suite's `null` driver, like the local `log` driver, answers without checking
the channel, so these tests would pass on nothing.

**`require base_path('routes/channels.php');`**

Channels are registered on the driver that is active at startup. After the
switch to `reverb` they must be registered again, or every request is refused.

Each test sends a real token. `actingAs()` would hide the bug, because it signs
the user in on the session guard too.

## `tests/Feature/Chat/ChatBroadcastTest.php`

**`it('dispatches TypingStarted for a participant', function () {`**

── Typing indicator: audit findings SEC-10 (#20) / QUAL-15 (#21) ──
`typing()` used to fire TypingStarted/TypingStopped without any participation
check, so a non-participant could spoof a typing indicator at real
participants and confirm that a conversation UUID exists. Every other
conversation action goes through ChatService::ensureParticipant.

**`$this->conversation->participants()->where('user_id', $this->receiver->id)->delete();`**

ensureParticipant ignores soft-deleted participant rows.

## `tests/Feature/Chat/ConversationTest.php`

**`it('does not leak an existing visit conversation to a non-party', function () {`**

── IDOR regression: audit finding QUAL-1 (#19) ──────────────────
The duplicate-conversation short-circuit in the visit_id branch used to run
before the "are you a party to this visit?" guard, so any authenticated user
holding a visit UUID whose conversation already existed received the whole
envelope — both participants' user objects plus the latest message.

**`$this->actingAs($renter)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])`**

The conversation must already exist — that is the vulnerable branch.

**`$this->actingAs($agent)->postJson('/api/v1/conversations', ['visit_id' => $visit->uuid])`**

The agent is a party and a participant: they get the same conversation back,
and no second row is created.

**`$otherConv = Conversation::factory()->create();`**

Other's conversation (user not in it)

## `tests/Feature/Chat/MessageTest.php`

**`expect(Message::withTrashed()->find($message->id))->not->toBeNull();`**

soft-deleted, not visible via normal query

**`$this->assertDatabaseHas('messages', ['id' => $message->id]);`**

But the message still exists in the DB (for disputes)

## `tests/Feature/Concurrency/PhotoChangeDuringPublishTest.php`

**`beforeEach(function (): void {`**

#243, from the race-condition inventory (epic #239): a photo change racing a
publish. The #102 freeze is checked by the policy before the write; a publish
committing in between used to let the change land on a live listing, past the
publish gates. Photo writes and publishes now take the property's row lock,
and the photo writes check the freeze again under it.

**`publishRightAfterTheFreezeCheck()`**

Makes the listing live straight after the policy's freeze check passes: the
moment a publish committing between that check and the write lands in.

**`statementsDuring()`**

- Returns the SQL a callback issued, in order

**`it('refuses a photo delete whose listing went live after the freeze check, and keeps the …`**

── The freeze, checked again under the lock ──────────────────────

**`it('locks the property before the publish reads its photos', function () {`**

── The lock, taken before the read or the write ──────────────────

## `tests/Feature/Concurrency/RaceInventoryLowTest.php`

**`beforeEach(function (): void {`**

The 2026-10 race-condition inventory (#239): the low findings (#237) and
the scheduler's locks (#231).

The competing request is played by a query listener. It lands straight after
the read the race exploits and before the write that collides, outside any
savepoint the code under test opens: the order two real requests interleave in.

**`competeAfter()`**

Runs $competitor once, straight after the first query whose SQL contains $sql.

**`sqlIssuedBy()`**

- Returns the SQL a callback issued, in order

**`it('keeps one pending verification per user when two submissions race', function () {`**

── Identity submit: one pending verification per user ────────────

**`it('locks the property before counting its photos, so two first uploads cannot both be pr…`**

── First uploads to a property ───────────────────────────────────

**`it('signs in the account a concurrent first social sign-in created, instead of failing', …`**

── First social sign-in ──────────────────────────────────────────

**`competeAfter('from "users" where "email"', fn () => User::factory()->social(SocialProvide…`**

The other callback creates the account after this one looked by email.

**`config()->set('cache.default', 'redis');`**

Redis, as in production: the array store has no atomic add.

**`$second = null;`**

Where consume() reads before it writes, the second use runs in that gap.
An atomic add leaves no gap, so the second use then simply comes after.

## `tests/Feature/Concurrency/RaceInventoryTest.php`

**`beforeEach(function (): void {`**

The 2026-10 race-condition inventory (#239), medium findings.

A race is reproduced by running the competing write at the moment it would
land: a row changed behind a model already loaded, or a second request
started from inside the first. Where safety comes from lock ordering, which
one connection cannot contend with itself, the test pins the order instead.

**`businessRuleCode()`**

The code of the BusinessRuleException a call throws, or null.

**`statementsIssuedBy()`**

- Returns the SQL a callback issued, in order

**`it('counts a login attempt before checking the password, so a parallel burst cannot outru…`**

── #233 login lockout vs a parallel burst ────────────────────────

**`foreach (range(1, 9) as $attempt) {`**

Nine failures: one guess left before the account locks.

**`$real = Hash::getFacadeRoot();`**

A second guess arrives while the first is still being checked.

**`expect($concurrentStatus)->toBe(429);`**

The tenth attempt was the one in flight; the eleventh is refused unchecked.

**`it('refuses to cancel a visit that was disputed after the model was loaded', function () {`**

── #234 visit cancel / dispute re-check after the lock ───────────

**`it('refuses to reject a verification another admin approved after the model was loaded', …`**

── #235 identity review: one admin's decision, not both ──────────

**`it('locks the agent before counting their live listings, so two publishes cannot both pas…`**

── #236 publish quota under the agent's lock ─────────────────────

## `tests/Feature/Concurrency/RoleAndTrustScoreRaceTest.php`

**`beforeEach(function (): void {`**

#238, items 1 and 2 of the race-condition inventory (epic #239).

The competing write lands straight after the read the race exploits, from a
query listener. The trust-score test asserts that it did, since a listener
whose pattern never matched would leave it passing over nothing. The role test
runs its competitor either way, because the fixed code has no read to land after.

**`it('treats a role assigned by a concurrent click as assigned, not as an error', function …`**

── 1. Assigning a role twice at once ─────────────────────────────

**`$otherClick = fn () => $target->roles()->syncWithoutDetaching([$role->id]);`**

Where assignRole() reads the user's roles before inserting, the other
click inserts the role in that gap. An insert that reads nothing first
leaves no gap, and the other click comes after it instead. Either way
it runs once.

**`it('reads the counters after taking the lock, so a no-show landing mid-recompute is in th…`**

── 2. Recomputing a trust score while a counter moves ────────────

**`$raced = false;`**

A no-show is counted after the recompute first read the row.

## `tests/Feature/Concurrency/Wave1ConstraintsTest.php`

**`it('rejects confirm() when the visit was disputed after the model was loaded', function (…`**

Wave 1 of the 2026-07 audit remediation — the check-then-act concurrency
fixes. The behavioural idempotency of grants/booking/reports is already
covered by their own suites; these tests cover the net-new guarantees:
  - the TOCTOU / post-lock re-checks in application code, and
  - the partial unique indexes that back the guards at the database level.

**`it('rejects confirm() when the visit was disputed after the model was loaded', function (…`**

── #13 (QUAL-5) confirm() post-lock status re-check ──────────────

**`$visit = Visit::factory()->renterConfirmed()->create([`**

Renter has already confirmed; an agent confirm would normally complete it.

**`Visit::where('id', $visit->id)->update(['status' => VisitStatus::DISPUTED->value]);`**

Simulate a concurrent dispute() landing after $visit was loaded: the DB row
is now DISPUTED, but the in-memory model still reads SCHEDULED so the stale
guard would pass. The post-lock re-check must catch it.

**`expect(Visit::find($visit->id)->status)->toBe(VisitStatus::DISPUTED);`**

The dispute stands — it was NOT silently completed.

**`it('blocks approving a verification for a document already approved on another account', …`**

── #12 (QUAL-4) one identity → one verified account ──────────────

**`it('enforces one active visit per (renter, listing) at the DB level', function () {`**

── #15 (QUAL-3) one active visit per (renter, listing) ───────────

**`it('enforces one primary media item per parent at the DB level', function () {`**

── #17 (QUAL-7) one primary media per parent ─────────────────────

**`it('enforces one conversation per visit at the DB level', function () {`**

── #18 (QUAL-16) one conversation per visit ──────────────────────

**`it('enforces one campaign grant per (user, campaign) at the DB level', function () {`**

── #10 (QUAL-2) one grant per (user, campaign) ───────────────────

## `tests/Feature/Console/SeedDemoContentTest.php`

**`beforeEach(function (): void {`**

Every refusal below runs with the reference data present, so that without
the command's own check the seeder would succeed — and the test can only
pass because the check refused, not because something further down threw.

**`Storage::fake('public');`**

demo:seed builds the photo pool; keep it off the real disk and skip real encoding.

## `tests/Feature/Console/UpdateGeoIpDatabaseTest.php`

**`makeFixtureTarball()`**

Build an in-memory .tar.gz containing a stub .mmdb file, return its raw bytes.
Simulates the structure MaxMind ships: GeoLite2-Country_YYYYMMDD/GeoLite2-Country.mmdb.

## `tests/Feature/Country/CountryInferenceServiceTest.php`

**`stubGeoIpReader()`**

Stub the GeoIp2 Reader so tests don't need a real .mmdb on disk. The Reader
binding throws when the file is missing, so we replace the singleton with a
Mockery instance that returns whatever ISO code the test asks for.

**`expect($service->inferFromPhone('+14155552671', null))->toBeNull();`**

US is not in our active CEMAC seed — number is valid but country is inactive.

**`expect($result->country->iso_code)->toBe('CM');`**

Explicit was ignored (inactive), phone took over.

## `tests/Feature/Database/DemoContentSeederTest.php`

**`seedDemoCatalogue()`**

Run the demo seeder at a given size.

**`demoContentProjection()`**

Every listing field a fixture would capture, ordered by uuid so row order cannot hide a diff.

**`demoMediaProjection()`**

Every media field a fixture would capture. Parents are identified through the
url, which embeds the property or profile uuid; numeric ids are left out
because they keep counting across runs.

**`demoAgentProjection()`**

Every agent and profile field a fixture would capture.

**`$availableFrom = collect($first[0])->pluck('available_from');`**

Anchored to the seeder's frozen clock (2026-10-05), not the real one:
faker's own 'now' ignores Carbon, so this fails the moment available_from
is left to faker. Three of the twenty have no date and three are past.

**`$this->travelTo(now()->addDays(40));`**

A later day must not move anything: faker's own 'now' is the real clock.

**`$agentIds = DB::table('users')->where('email', 'like', '%@demo.drymhome.test')->pluck('id…`**

The agents go too, so the second run creates them again instead of
reusing the first run's rows — otherwise their fields compare equal by
construction.

**`$topFourShare = array_sum(array_slice($perLocation, 0, 4)) / 400;`**

Uniform data would validate a query plan the real catalogue never
produces, because selectivity is what drives the planner's choice.

**`seedDemoCatalogue(392);`**

392 = 8 whole periods of 49, the period of `intdiv($i, 7) % 7 === $i % 7`.

**`expect($salesPerType)->toHaveCount(7)`**

Property type rotates on `i % 7`; a sale rule that is a function of the
same residue puts every sale on one type, and a lopsided one still touches
all seven, so coverage alone proves nothing: every type gets exactly 8.

**`seedDemoReferenceData();`**

Reference data first. Without it the seeder still throws with the guard
deleted — "No neighbourhoods found" — and this test would pass for the
wrong reason. Production has neighbourhoods: LocationSeeder runs there.

**`DB::statement('TRUNCATE market_activities, media, properties CASCADE');`**

How the dev database came to hold 25 agents and no profiles:
profiles.avatar_media_id references media, so clearing the demo listings
with TRUNCATE … CASCADE empties profiles too and leaves the users.

**`seedDemoCatalogue(60);`**

60 listings over 25 agents: ten agents hold three, above the free plan's two.

**`expect(DB::table('amenity_property')->distinct()->count('amenity_id'))->toBe(DB::table('a…`**

Every amenity reachable by a filter, and properties that differ in how many they have.

**`$latin = '/\b(lorem|ipsum|dolor|amet|consectetur|voluptas|voluptatem|quia|sed|aut|eius|ne…`**

Faker's Latin, and the ASCII apostrophe the copy gate forbids.

**`expect($industrialGalleries)->toBeGreaterThan(0);`**

Every slot of an Industrial listing draws from one 6-photo category: the case a bad step breaks.

## `tests/Feature/Database/DockerEnvironmentTest.php`

**`variablesPinnedByPhpunit()`**

A variable set on a container beats phpunit.xml. If a development container set `DB_DATABASE`, running the suite in it would wipe the development database.

## `tests/Feature/Database/ReferenceSeedTest.php`

**`$amenity->update(['is_active' => false]);`**

An admin disabled it; re-seeding must not switch it back on (#105).

**`$doualaNeighbourhoods = count(file(database_path('seeders/data/douala-neighbourhoods.csv'…`**

The reviewed Douala list (#167), plus Cameroon and Douala themselves.

**`Location::query()->where('parent_id', $douala->id)->get()->each(fn (Location $hood) => ex…`**

A neighbourhood the review renamed keeps the uuid of its old name (#167).

## `tests/Feature/ExampleTest.php`

**`use Tests\TestCase;`**

use Illuminate\Foundation\Testing\RefreshDatabase;

## `tests/Feature/Listing/ConcludeListingTest.php`

**`beforeEach(function (): void {`**

#53 (decision D3): `SOLD` and `RENTED` existed in the enum and nothing ever
set them, so the board kept advertising homes that were already taken. The
decision was to wire them into a real flow rather than drop them.

The outcome comes from the listing's own type — a rental concludes as RENTED,
a sale as SOLD — so an agent can't mark a rental "sold".

**`$agent = concludingAgent();`**

A let home's photos should stop being served, exactly as when it is
archived — the media reference count drops to zero either way (#113).

**`$agent = concludingAgent();`**

The quota counts live listings, so concluding one is the honest way to
free a slot — better than an agent leaving a let home on the board.

**`it('refuses to publish a listing that is already live', function () {`**

---- The transition guards (#53's other half) ---------------------------------

**`$agent = concludingAgent();`**

Unpublish → edit → republish is the only way to change a live listing
(#102). A guard that refused an archived source would break it.

## `tests/Feature/Listing/FrozenPublishedContentTest.php`

**`->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');`**

A bare 403 cannot be told apart from "not yours", and only one of the
two is worth showing an "unpublish to edit" button for.

**`$agent = frozenAgent();`**

The most complete form of the same problem: a renter holding a booking
would find the thing they booked simply gone.

**`it('freezes the property while any of its listings is live', function () {`**

---- The property, which is where the bait-and-switch actually walks through -

**`$agent = frozenAgent();`**

Media hangs off the property and the renter-facing payload embeds the whole
property — title, rooms, amenities, photos. Freezing only the listing would
leave every one of those editable underneath it.

**`$agent = frozenAgent();`**

One live listing among several is exactly as freezing as all of them.

**`$agent = frozenAgent();`**

Attaching authorizes `update` on the property, so one rule stops both the
title being rewritten and the photos being swapped.

**`it('gives a stranger a bare 403 rather than explaining the content is published', functio…`**

---- Ownership still fails first, and silently -------------------------------

**`$agent = frozenAgent();`**

Ownership is checked before the freeze on purpose: telling a caller that
someone else's listing is "live and cannot be changed" confirms it exists.

**`it('warns an over-limit agent that unpublishing costs them the slot', function () {`**

---- The ratchet, and the warning that keeps it from being a trapdoor --------

**`$agent = frozenAgent();`**

Grandfathered agents sit above the allowance untouched. Unpublishing to edit
is the only way to change a live listing, and republishing then hits the
quota — so the slot is gone. That convergence is deliberate and gentle, and
stops being either if they find out afterwards.

**`->assertJsonPath('meta.republish_blocked', true);`**

3 still live against an allowance of 2: this one is not coming back.

**`it('shows an admin which agents are over their allowance', function () {`**

---- Admin visibility, derived rather than stored ----------------------------

**`expect($row['listing_allowance'])->toBe(['limit' => 2, 'active' => 4, 'over_limit' => tru…`**

Derived on read, never stored: a flag column would drift the moment a quota
changed or a subscription lapsed, with nothing to recompute it.

## `tests/Feature/Listing/ListingFeedPayloadTest.php`

**`activeListingWithMedia()`**

Create an active listing whose property carries visible and concealed media.

Concealed rows are created first when requested, so they hold the lowest ids
and would be returned by an unfiltered limit(3) — the filter has to earn it.

**`photosWithLateCover()`**

Five photos on a listing's property with `order` 0..4 in upload order, the
last of them chosen as the cover.

The cover is deliberately the fifth upload with the highest `order`: it then
sits outside the lowest three ids (so limit-then-sort drops it) and last by
position (so sorting `order` before `is_primary` puts it last). Only the
correct precedence, applied inside the per-parent window, leads with it.

**`foreach (['Piscine', 'Gardien', 'Balcon'] as $name) {`**

Ids ascend while names descend, so neither insertion nor id order is alphabetical.

## `tests/Feature/Listing/ListingQuotaSweepTest.php`

**`sweepListings()`**

Listings sharing one property — MarketActivityFactory otherwise creates a
PropertyType per listing from a small faker pool with a unique index on it,
which collides at volume (it survived locally and failed in CI once already).

**`it('returns only the extra listings to draft when an agent is over the allowance', function …`**

---- The core rule: over the limit loses only the extra ones ----------------

**`$agent = sweepAgent();`**

Free allowance is 2. With three live listings, one comes down.

**`it('sweeps an agent whose paid plan lapsed and grace closed', function () {`**

---- Both causes of the over-limit state -----------------------------------

**`$this->travel(45)->days();`**

Day 45: grant expired at 30, grace (7) closed at 37. Falls to the free floor.

**`$admin = User::factory()->withRole('admin')->create();`**

exactly at the seeded allowance — safe today

**`expect(activeCount($agent))->toBe(1);`**

The condition is "active > current limit", not "plan expired" — which is the
only form that covers an admin moving the line rather than a plan lapsing.

**`it('does nothing on a second run, because the first left nobody over the limit', function…`**

---- Idempotence, proven rather than assumed -------------------------------

**`return $notification->via($agent) === ['mail']`**

Mail-only and unregistered, like AgentPublishingRevokedNotification:
an event that pulls listings off the market must not be silenceable
by a notification preference.

**`it('warns an expiring agent how many listings they are about to lose', function () {`**

---- The warning that makes the sweep defensible ---------------------------
An agent losing three listings with no notice is harsh. The same agent warned
three days earlier, who did nothing, is a different situation entirely. The
expiry reminder already reaches the right people at roughly the right time, so
it carries the warning rather than a new notification competing with it.

**`expect($notification->toArray($agent)['listings_at_risk'])->toBe(3);`**

5 live, free allowance 2: the 3 extra ones come down.

**`$subscription = UserSubscription::factory()->create([`**

within the free allowance already

**`expect((new SubscriptionExpiringNotification($subscription, 2))->toArray($agent)['listing…`**

A blanket warning is noise for the majority, who lose nothing.

## `tests/Feature/Listing/ListingQuotaTest.php`

**`listingsFor()`**

Listings sharing one property.

MarketActivityFactory creates a Property per listing, and each Property creates
a PropertyType whose name comes from a small faker word pool with a unique
index on it. At these volumes that collides — it survived locally and failed in
CI. Sharing one property keeps the fixtures deterministic and much faster.

**`$agent = quotaAgent();`**

agent-free is seeded with max_active_listings = 2. Without a floor, an agent
who never pays resolves to no plan at all and could publish nothing, while
the free tier sat in the database advertising an allowance.
The number is pinned deliberately: changing the default should break this
test and make whoever changed it look at the free tier's shape.

**`$agent = quotaAgent();`**

agent-pro and agent-premium are seeded with the -1 unlimited sentinel.

**`$agent = quotaAgent();`**

The quota is on what renters can see, not on what an agent may prepare.

**`$this->travel(31)->days();`**

Day 31: expired, inside the 7-day grace window — still unlimited.

**`$this->travel(14)->days();`**

Day 45: grace closed. Falls to the free allowance rather than to zero.

**`$agent = quotaAgent();`**

This test used to assert that live listings stay live forever after an
allowance shrinks — "nothing is retroactively unpublished". #101 slice 2
deliberately reversed that: the nightly `listings:enforce-quota` sweep now
returns an over-limit agent's listings to draft.

What survives is the narrower and still-true half: publishing is blocked
immediately, at request time, while the listings already up stay visible
**until the sweep runs**. That gap is real and worth pinning — an agent whose
grace closes at noon keeps their listings until 04:00 the next morning, and
the API must refuse new ones throughout.

The sweep's own behaviour is covered in ListingQuotaSweepTest.

## `tests/Feature/Listing/ListingSearchEdgeCaseTest.php`

**`expect($response->json('data'))->toBe([]);`**

The property has two of the three requested amenities, so it must not
match. A count-constrained whereHas that compares wrongly returns every
property with *any* of them.

**`$byPrice = $this->getJson('/api/v1/listings?sort_by=price&sort_direction=desc')->assertOk…`**

Descending on purpose: with no tiebreaker the tied rows come back in
physical (insertion) order, which a descending id order contradicts.

## `tests/Feature/Listing/ListingTest.php`

**`$agent = User::factory()->withRole('agent')->publishingEnabled()->create();`**

publishingEnabled(): agent accounts cannot publish until an admin approves
them (audit #25), so a bare agent would get 403 AGENT_NOT_APPROVED here.

**`stubListingGeoIpReader()`**

--- Geo-fence (Phase 5.5 Commit C) ---

## `tests/Feature/Listing/ListingTrustPayloadTest.php`

**`expect($response->json('data.0.user'))->toHaveKey('trust')`**

assertJsonPath reads a missing key as null too, so pin that the key is
present: `trust: null` (no score yet) and no `trust` key at all (the
relation was never loaded) are different contracts.

**`seedAgentsWithTrustedListings()`**

Seeds agents who each have a trust score and three live listings.

**`feedQueryCount()`**

Runs the feed request and returns its query count and response.

**`config(['catalogue.cache.ttl' => 0]);`**

Measures the uncached build: a cached feed would hide a missing eager load.

**`expect($responseForFive->json('data'))->toHaveCount(15)`**

per_page=50 keeps both pages uncapped, so the second really holds twice
the rows and users; otherwise a page cap would hide a lazy load.

**`expect($responseForFive->json('data.*.user.trust.score'))->toHaveCount(15)->each->not->to…`**

A missing eager-load drops the key (whenLoaded), so check every value.

**`expect($queriesForTen)->toBe($queriesForFive);`**

Constant cost: doubling the agents must not add a single query.

## `tests/Feature/Listing/MapTest.php`

**`mapListing()`**

A listing with a map-visible location, active, ready for media to be attached.

**`mapImage()`**

A processed image, so MediaResource has variants to report.

**`config(['catalogue.cache.ttl' => 0]);`**

Measures the uncached build: a cached feed would hide a missing eager load.

**`$five = $queriesFor(5);`**

warm-up: first request may resolve one-off lookups

**`$listings = collect(range(0, 502))->map(function (int $i) use ($location, $owner, $proper…`**

created_at is a permutation of insertion order (503 is prime, so 7 is
coprime with it): id order and created_at order genuinely disagree, which
is what the demo seeder produces. Listing 100 is forced onto listing 200's
minute so only the id tiebreaker can order that pair, inside the cap.

## `tests/Feature/Listing/MinimumPhotosToPublishTest.php`

**`beforeEach(function (): void {`**

#131 (decision D5): a listing needs at least three photos to publish.

In the weighted photo feed a listing with no photos is an empty tile, and a
rental decision needs more than one room. The minimum is admin-tunable
(`media.min_photos_to_publish`), and independent of the photo quality gates.

**`minPhotosDraft()`**

A draft listing whose property carries the given photos. The media factory's
default is an image the pipeline hasn't processed yet, which the quality
gates skip, so only the count is under test here.

**`$agent = minPhotosAgent();`**

Counting only processed photos would make a slow queue look like a
rejected listing, which the quality gates already refuse to do.

**`config(['media.gates.enabled' => false]);`**

The gates switch disables the quality heuristics; the minimum is a
product rule and stays on.

## `tests/Feature/Listing/UpperBoundFilterTest.php`

**`upperBoundListings()`**

Three active listings at 50k / 100k / 150k with 1 / 2 / 3 bedrooms. Every
bound below splits them, so a bound that is ignored — rather than rejected
— fails these tests too.

## `tests/Feature/Localization/FrenchMessagesTest.php`

**`beforeEach(function (): void {`**

Laravel answers in French (#223): the product is French-first, and the
client shows Laravel's per-field messages as they are, so an English one
reaches the user unchanged.

## `tests/Feature/Location/NeighbourhoodSeedTest.php`

**`doualaNeighbourhoods()`**

#167: the reviewed Douala list (C2, Task N2).

Two kinds of database meet this change. A fresh one gets the list from the
seeder. One seeded before the review already holds the old 13, and the
review renamed two of them and moved nine: a one-time migration applies that,
in place, so whatever already points at those rows keeps pointing at them.

**`seedPreReviewDouala()`**

The tree as the seeder wrote it before the review: the 13, with their names,
positions and pinned uuids.

- Returns by name

**`it('seeds every neighbourhood in the reviewed list', function () {`**

── A fresh database: the seeder ──────────────────────────────────

**`it('renames Makepe and Ndokotti in place, so what points at them still does', function ()…`**

── A database seeded before the review: the migration ────────────

## `tests/Feature/MarketActivity/CurrencyContextTest.php`

**`]);`**

no country_iso_code or currency_iso_code — expect CM/XAF defaults

## `tests/Feature/Media/DemoPhotoCreditsTest.php`

**`$directory = dirname(__DIR__, 3).'/database/seeders/demo-photos';`**

The demo photo pool (Phase C1, spec §4). Every photo is credited with its
creator, source and licence (CC BY and CC BY-SA require it), every credited
photo exists, and every file stays small enough for the repository to
carry the set.

**`$manifest = json_decode((string) file_get_contents("{$directory}/manifest.json"), true, f…`**

A coarse screen, not a judgement of the pictures: it stops a photo like the
Nazi-murder memorial once used as a window view (#208) coming back unnoticed.

## `tests/Feature/Media/DemoPhotoPoolTest.php`

**`beforeEach(function (): void {`**

Demo media rows share one set of stock-photo files through `pool_key`
(Phase C1, spec §4): about 37,500 rows, 80 photos. Shared files must never
be moved or deleted through one row. Concealing or deleting a pooled row
changes the row, never the pool.

**`pooledKitchenPhoto()`**

A processed demo photo pointing at pool photo `kitchen-01`, whose six files exist.

**`app(MediaVisibilityService::class)->syncForProperty($media->mediable);`**

No live listing on the property, so its photos must be hidden.

**`it('never deletes the pool through one deleted row', function (): void {`**

Passes before this task too: MediaService::delete() removes only the upload
path today. It is the guard the fix for #202 (delete the derivatives of a
deleted photo) must keep green, or deleting one demo photo would delete the
pool under thousands of rows.

## `tests/Feature/Media/MediaPipelineTest.php`

**`jpegWithExif()`**

A real JPEG of the requested size, optionally carrying GPS EXIF.

`UploadedFile::fake()->image()` produces a valid image but never any EXIF, so
the stripping behaviour cannot be tested with it — a test that "proves" EXIF
is gone from a file that never had any proves nothing at all.

**`exifJpegWithGps()`**

Splice a minimal, valid EXIF APP1 segment carrying GPS into a JPEG.

Hand-built rather than pulled from a fixture binary so the test states exactly
what it is asserting about, and so the coordinates can vary per test.

**`$gpsIfdOffset = 26;`**

Every offset below is measured from the start of the TIFF header, which is
what makes the layout worth spelling out rather than computing inline:

  0   TIFF header .................. 8 bytes
  8   IFD0 — 1 entry ............... 2 + 12 + 4 = 18 bytes
  26  GPS IFD — 4 entries .......... 2 + 48 + 4 = 54 bytes
  80  GPSLatitude rationals ........ 24 bytes
  104 GPSLongitude rationals ....... 24 bytes

A rational triple is 24 bytes, too wide for an entry's inline 4-byte value
field, so entries 0x0002 and 0x0004 hold pointers instead.

**`$ifd0 = pack('n', 1)`**

IFD0: one entry, the GPS IFD pointer.

**`$media = app(MediaService::class)`**

A 500px source must not produce an 800 or 1600 variant — upscaling makes a
bigger file that looks worse.

**`$media = app(MediaService::class)`**

Below the smallest rung the ladder would write nothing at all, so the
smallest rung is written anyway, without upscaling.

**`$jpeg = Storage::disk('public')->get("m/{$media->uuid}/400.jpg");`**

The whole point of #114: a downloaded photo must not carry coordinates.

**`$original = Storage::disk('local')->get($media->original_path);`**

Extract, then strip everywhere. After processing, no stored file carries
coordinates — there is nothing left to leak through a misconfiguration.

**`$media = app(MediaService::class)`**

Reprocessing reads from the archived original, which this pipeline already
stripped — so a second EXIF read finds nothing. Without a guard it would
overwrite the stored coordinates with null and erase the signal, silently.
Changing the ladder and re-running is a normal operation, so this has to
hold.

**`it('moves the original onto the private disk and off the public one', function () {`**

---- Storage split, the half of #113 this slice can deliver -----------------

**`expect(fn () => app(MediaPipeline::class)->process($media->fresh()))`**

1.08M pixels against a 10k cap. Checked before decoding, because the
point is to never allocate the buffer at all.

## `tests/Feature/Media/MediaResourceUrlTest.php`

**`serializeMedia()`**

Serialize a media row the way every endpoint does.

## `tests/Feature/Media/MediaTakedownTest.php`

**`config(['media.min_photos_to_publish' => 0]);`**

Each fixture carries one photo so what is hidden and restored stays
traceable. The minimum photo count (#131) has its own tests in
MinimumPhotosToPublishTest, so it is switched off here.

**`propertyWithPhoto()`**

A property with one processed photo, plus `$count` live listings on it.

The photo is written straight into place rather than run through the pipeline:
these tests are about what happens to derivatives afterwards, and encoding a
real JPEG per test would triple the runtime to prove nothing extra.

**`it('hides photos when an admin revokes publishing and takes listings down', function () {`**

---- Every enforcement path must actually remove the images ----------------

**`app(ReportService::class)->review(`**

#96 freezes publishing but deliberately leaves listings live, so the photos
stay visible — the listings are still on the market.

**`it('keeps photos visible while another listing on the same property is still live', funct…`**

---- The sibling-listing trap ----------------------------------------------

**`$agent = takedownAgent();`**

A property can carry a rent listing and a sale listing, and the photos hang
off the property. Concealing on "a listing left ACTIVE" would blind the
sibling — which is live, innocent, and now has no images.

The rule is a reference count, not a status copy: conceal only when nothing
visible still points at the file.

**`expect(Storage::disk('public')->get(MediaPipeline::variantPath($media, 400, 'webp')))->to…`**

Concealing moves files rather than deleting them, so restoring a wrongly
suspected agent costs a move, not a re-encode of their whole catalogue.

**`it('reports no variants for a concealed photo', function () {`**

---- The API stops advertising what it will not serve ----------------------

**`expect($media->fresh()->variantUrls())->toBe([]);`**

Returning URLs that 404 would be worse than returning none.

**`app(MediaVisibilityService::class)->syncForListing(`**

Conceal a second time. Archiving twice used to be the way to trigger
this, but a listing can only be archived once since #53 — while the
sweep, a takedown and a revoke can all still sync the same property in
sequence, which is the case that must not lose the files.

**`app(ListingService::class)->archive($listing);`**

Nothing to move: the queue has not run yet. Must not throw.

## `tests/Feature/Media/PublishGateTest.php`

**`config(['media.min_photos_to_publish' => 0]);`**

These tests isolate one quality heuristic with one or two photos. The
minimum photo count (#131) is a separate rule, tested on its own in
MinimumPhotosToPublishTest, so it is switched off here.

**`photo()`**

A processed photo with the quality signals set explicitly.

The gate is about *deciding* on signals, not producing them — computing real
hashes here would test the signature maker twice and the gate not at all.

**`it('refuses a second photo that is a near-duplicate of the first', function () {`**

---- Near-duplicates: the vector the weighted feed creates -------------------

**`$agent = gateAgent();`**

Tile size in the feed is driven by photo count, so the rational move for an
agent is to upload the same room eight times. The design creates the
incentive; this closes it.

One bit apart out of 64 — the same photo, recompressed.

**`config(['media.gates.min_sharpness' => 20.0]);`**

Interiors in Douala are often dim, and a sharpness heuristic that rejects
dim rooms rejects honest listings. The threshold catches "clearly unusable",
not "not studio quality" — a false positive here costs an agent their
listing, which is far worse than letting a soft photo through.

**`it('does not block on photos the pipeline has not reached yet', function () {`**

---- What the gate must not do ---------------------------------------------

**`$agent = gateAgent();`**

An upload waiting on the queue has no signals. Refusing to publish because a
worker is behind would make queue lag look like a rejected listing.

**`$agent = gateAgent();`**

The minimum photo count is a product rule with its own test file (#131).
With it off, the quality checks alone must not refuse: nothing to inspect
means nothing to refuse.

**`try {`**

"One of your photos is too small" is not actionable when there are ten.

**`$hashA = $signature->perceptualHash($a);`**

same content, half size

**`expect(ImageSignature::distance($hashA, $hashB))->toBeLessThanOrEqual(8);`**

Resizing and recompressing must not defeat the check — that is exactly how
a duplicate would arrive.

**`expect($sharp)->toBeGreaterThan($flat);`**

A flat fill has no edges at all, which is the limiting case of blur.

**`imagePath()`**

A real JPEG on disk: either a flat fill or hard vertical stripes.

## `tests/Feature/Media/S3DiskTest.php`

**`it('builds an S3-compatible disk from configuration alone', function (): void {`**

plan/media-pipeline.md promises that moving media to S3-compatible storage
(Cloudflare R2 for derivatives) is a config swap: MEDIA_DERIVATIVES_DISK
points at an `s3`-driver disk and no code changes.

That promise silently depended on league/flysystem-aws-s3-v3, which was not
installed until this test was added. Without it, every local test passes and
the first upload in an environment configured for R2 throws. Nothing here
talks to a network: building the disk only constructs the client.

## `tests/Feature/Notification/NotificationApiTest.php`

**`$newest = $user->notifications()->latest()->first();`**

Newest first: the later notification leads.

## `tests/Feature/Notification/NotificationListenersTest.php`

**`$plan = Plan::factory()->forAgents(7)->create(['name' => 'Agent Pro']);`**

tier_rank 7 stays clear of the seeded plans (ranks 0–2), which share the
plans.(audience, tier_rank) unique index.

## `tests/Feature/Notification/QueuedNotificationTest.php`

**`it('queues every notification the platform sends', function () {`**

Audit #32 / epic #83 slice 1. Notification delivery moved off the request that
triggers it, now that the deployment runs a queue worker and mail is joining
the channel list.

Note this suite runs with QUEUE_CONNECTION=sync (phpunit.xml), so jobs execute
inline and no assertion here proves a worker exists in production. That is the
point of the first test: it pins the contract in code, because the environment
that would break it is one the test suite cannot reach.

**`expect(config('queue.connections.database.after_commit'))->toBeTrue();`**

Several services dispatch their events inside DB::transaction(); without
this a worker can read a row the transaction has not committed yet. Set on
the connection rather than per job so no future class can forget it.

## `tests/Feature/Notification/RegistryDrivenChannelsTest.php`

**`it('sends a registered notification wherever the registry says', function () {`**

---- The registry now decides ----------------------------------------------

**`$user = channelUser();`**

The whole point: enabling push on a notification type is an admin config
change, not a deploy. `default_channels` had existed since Phase 12.5 with
nothing reading it.

**`$user = channelUser();`**

Distinct from muting the type: the type stays active and visible, it just
has nowhere to go. A real decision, so it is honoured rather than
second-guessed into a default.

**`$user = channelUser();`**

Belt and braces behind the request-level validation: a value that reached
the column some other way must be dropped, not passed to the notifier.

**`it('leaves account-critical mail out of the registry’s reach', function () {`**

---- What the registry must never reach -------------------------------------

**`$user = channelUser();`**

These notifications declare their own via() and are deliberately absent
from the registry. An event that stops an agent trading must not be
silenceable by a preference — so "has an explicit via()" and "is not
configurable" are the same fact, enforced by the language.

**`$user = channelUser();`**

Even if someone registers a key matching one of them, the class-level
override wins because via() is never inherited.

**`$this->actingAs($admin)`**

Accepting it would store a type that looks configured and sends nothing.

**`it('does not revert an admin’s channel choice when the seeder re-runs', function () {`**

---- The seeder must stop reverting operator configuration (#105) -----------

**`expect(NotificationType::query()->where('key', 'subscription_expiring')->value('default_c…`**

The clobbering bug: a deploy that seeds used to silently reset this, with
no error and no log line.

**`NotificationType::query()->where('key', 'visit_no_show')->update(['name' => 'Typo']);`**

The split is by owner, not a blanket freeze: identity columns are still the
seeder's to fix, which is how a typo'd label gets shipped.

**`expect($registry->find('profile_completed')->name)->not->toBe('Changed');`**

Memoized within the request or job; a long-lived worker gets a fresh
instance per job, which is why the binding is scoped and not a singleton.

## `tests/Feature/Notification/WebPushTest.php`

**`'webpush.vapid.public_key' => 'BM1qGrKPTdEC6l1nLKRVBsRTVFcBpBUuGDoBLKgYlLp0F4gRe6b9Y1uK0k…`**

Structurally valid test keys; nothing here reaches a real push service.

**`expect($user->pushSubscriptions()->count())->toBe(1);`**

A browser re-subscribes on every service worker update. Each one must not
add a row, or a daily user accumulates a duplicate notification per update.

**`$first = pushUser();`**

A shared phone: one agent signs out, another signs in, the browser reuses
its push subscription. The endpoint must follow the new owner, or the
device keeps delivering the previous user's notifications.

**`expect($owner->pushSubscriptions()->count())->toBe(1);`**

Silent no-op rather than a 404: telling a caller that an endpoint exists
but is not theirs confirms another user's device to them.

**`$user = pushUser();`**

iOS 18.4+ renders `web_push: 8030` payloads with no service worker at all.
Chrome hands the raw JSON to the worker, which reads the same `notification`
object. One payload, both platforms — rather than branching on a user agent
the push service has already discarded.

**`config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);`**

An environment without keys must degrade to "no push", never to an
exception that fails the whole notification and takes mail down with it.

**`expect($user->pushSubscriptions()->count())->toBe(1);`**

Degraded to silence, and the device is still registered for when keys arrive.

**`$mock->shouldReceive('flush')->once()->andReturnUsing(`**

A Generator, because that is what the library returns.

**`expect(PushSubscription::query()->count())->toBe(0);`**

404/410 means the browser dropped it. Retrying forever would be a growing
pile of guaranteed failures.

**`expect(PushSubscription::query()->count())->toBe(1);`**

A timeout or a 500 is the push service's problem, not evidence the device
is gone. Deleting on any failure would unsubscribe users during an outage.

**`fakeReport()`**

A stand-in for the library's MessageSentReport.

**`TestPushNotification`**

A notification that opts into push.

## `tests/Feature/Notifications/AccountEmailsTest.php`

**`accountEmail()`**

The five account emails in French, linking to French client paths (#223).
They are the first messages a new renter or agent receives: an English one
reads as spam or phishing, and an agent who can't read the reset email is
locked out.

English is detected by whole words, case-sensitively: "Confirmez" must not
count as "Confirm", and the change link's path contains "confirm" in
lowercase.

**`accountEmail()`**

The kinds are strings, not closures: Pest calls closures it finds in a dataset.

## `tests/Feature/Payment/PaymentGatewayResolverTest.php`

**`$cm = Country::firstWhere('iso_code', 'CM');`**

Flutterwave is seeded inactive — wire a (CM, XAF, flutterwave) row to confirm the
resolver rejects it even though the pivot row exists.

**`DB::table('country_currency_gateway')`**

Replace the active cinetpay pivot for CM+XAF with the inactive flutterwave one.

## `tests/Feature/Payment/PaymentProviderTest.php`

**`payunitStatus()`**

The shape PayUnit actually returns, reproduced from a live sandbox call.

**`it('does not treat an initialised-but-unpaid transaction as complete', function () {`**

---- The trap the sandbox revealed -----------------------------------------

**`Http::fake(['*/paymentstatus/*' => Http::response(payunitStatus([`**

Observed directly against PayUnit's sandbox: a transaction that has only
been *initialised* reports transaction_status SUCCESS, with a null amount
and a null gateway. Reading the status alone would hand a paid subscription
to anyone who opens a checkout page and walks away.

**`$verification = new PaymentVerification(`**

Paying 100 for a 5000 plan must never activate it.

**`return $request->hasHeader('x-api-key', 'test-token')`**

Basic auth on user/password, the application token as x-api-key, and
the mode header — a mode/token mismatch is the failure that looks
exactly like bad credentials.

**`it('takes only the reference from a callback body', function () {`**

---- The callback is a ping, not evidence ----------------------------------

**`expect($provider->referenceFromCallback([`**

Everything else in the body is discarded, so a forged callback achieves
one redundant status lookup on a transaction the sender does not own.

**`expect(fn () => app(PaymentProviderFactory::class)->make('flutterwave'))`**

The state this codebase was already in: payment_gateways and the pivot
existed around a driver layer that had never been written.

**`paymentIntent()`**

A minimal intent for driver-level tests.

## `tests/Feature/Performance/CatalogueCacheTest.php`

**`beforeEach(function (): void {`**

The public catalogue is cached in Laravel (Phase C1, spec §2). These tests
count queries rather than time requests: a count is the same on every
machine, while a timing on a CI runner is noise.

They run on Redis, the store production uses. The array store keeps PHP
objects in memory, so a payload that is not a plain array would pass there
and break in production (serializable_classes=false).

**`sqlDuring()`**

Every SQL statement a request runs.

**`catalogueReads()`**

The statements that read the catalogue's own tables. Validation's indexed
existence checks on locations, property types and amenities still run on a
cache hit, so they are left out.

**`DB::table('market_activities')->where('id', $listing->id)->update(['status' => MarketActi…`**

Raw, so no model event empties the cache: only the binding can notice.

## `tests/Feature/Performance/CatalogueInvalidationTest.php`

**`beforeEach(function (): void {`**

Every write that changes what the public catalogue shows empties its cache
(Phase C1, spec §2). Model events cover Eloquent writes; the two bulk
statements that fire none bump by hand. A bump waits for its transaction.

**`expectToEmpty()`**

Asserts that the write empties the family: its version moves.

**`liveListingOf()`**

A live listing on a photo-less property the agent owns.

**`$agent = catalogueAgent();`**

The listing has no photos. Concealing one would save a Media row and
bump on its own, and the test would pass without the bump it guards.

**`Exceptions::fake();`**

The cache exists for speed: a Redis error while emptying it must never skip
the #113 photo takedown or the audit row that follow the bump.

**`extends`**

A working store whose increment fails, as Redis does when it drops mid-operation.

## `tests/Feature/Performance/ChatIndexTest.php`

**`it('indexes conversation_participants on user_id first', function () {`**

── Audit finding MED-1 (#31) — unindexed participant lookup ──────
`listConversations` asks "every conversation this user takes part in":
WHERE EXISTS (SELECT 1 FROM conversation_participants
WHERE conversation_id = conversations.id AND user_id = ?)
The only index was unique(conversation_id, user_id). A btree can only be
searched from its leading column, so that index serves `ensureParticipant`
(which knows both ids) but cannot enumerate one user's rows — the lookup
fell back to scanning the whole participants table, which grows with total
platform conversations rather than with the user's own.
Same root cause as HIGH-2 (#30): on PostgreSQL a foreign key does not
create an index, unlike MySQL/InnoDB.

**`$matching = array_filter(`**

listConversations pages with latest('updated_at'); without an index that
is a sort over every conversation row on each request.

**`DB::statement('SET LOCAL enable_seqscan = off');`**

enable_seqscan=off removes the small-table shortcut so the plan reveals
whether an index *can* serve this access path at all. See SearchIndexTest
for why a plain "must not Seq Scan" assertion would prove nothing here.

## `tests/Feature/Performance/FeedQueryPlanTest.php`

**`seedFeedRowsForPlanner()`**

The planner needs real statistics to have a real opinion. Against an empty
table every candidate index costs within a rounding error of every other and
the winner is decided by cost-model noise — which is how an earlier version of
this assertion went red on CI and green locally for no reason that mattered.

**`expect($mediableIndexes)->toHaveCount(1)`**

Two identical indexes cost a write on every media insert and buy nothing.
The survivor is named because the 2026_08_27 migration's down() drops the
other one by name: dropping the wrong one would leave that rollback
removing the only lookup index media has.

**`expect($plan)->not->toContain('Sort Key');`**

"Sort Key" also catches an Incremental Sort, which is what an index on
available_from alone produces for the tiebreaker.

## `tests/Feature/Performance/ListingEagerLoadTest.php`

**`queryCountFor()`**

── Audit finding HIGH-1 (#29) — currency/country N+1 ─────────────
MarketActivityResource reads `currency` and `country` on every item, and
both columns are NOT NULL so both relations always exist. None of the five
list queries eager-loaded them, so each row lazily fired two extra queries —
a 100-row page cost ~200 avoidable round-trips on the busiest public
endpoint in the application.
These tests assert the *shape* of the cost, not an absolute number: add more
rows and the query count must not move. Pinning an exact count would break
on every unrelated eager-load change while proving nothing about scaling.

**`queryCountFor()`**

Every authenticated measurement below acts as `$user->fresh()`. Reusing one
User instance across both requests would memoize its `roles` / `profile`
relations on the first, so the second request would issue two fewer queries
and the comparison would measure model warm-up rather than row count. A
fresh instance per request also mirrors production, where each request
rehydrates the user from the database.

**`queryCountFor()`**

Count the database queries a callback issues.

**`config(['catalogue.cache.ttl' => 0]);`**

Measures the uncached build: a cached feed would hide a missing eager load.

**`it('always exposes currency and country on a listed item', function () {`**

── Contract guard ────────────────────────────────────────────────
currency_id and country_id are NOT NULL, so both are part of every listing
payload's guaranteed shape — never optional, never conditional on which
endpoint served them. This pins that, so a future attempt to fix an N+1 by
hiding the fields behind whenLoaded() fails loudly instead of silently
dropping documented fields from the API.

## `tests/Feature/Performance/QueryMonitoringTest.php`

**`uses(RefreshDatabase::class, WithConsoleEvents::class);`**

Console events reach the event bus only when a test asks; outside tests they
always do, and the command a query came from is read from them.

**`beforeEach(function (): void {`**

── Slow-query tracking (#229) ────────────────────────────────────
Slow queries are made slow for real, with pg_sleep, rather than by firing a
QueryExecuted event with an invented duration: the listener under test is
the one the framework calls, timed the way the framework times it.

**`app()->forgetScopedInstances();`**

The seeding in tests/Pest.php ran inside this test's unit of work. A
fresh monitor starts the budget from zero, as each request and job does.

**`slowQueryLog()`**

Routes the slow-queries channel to a handler the test can read.

**`slowQueryEntries()`**

- Returns the context of every entry with this message

**`SleepingQueriesJob`**

A job whose only work is a number of 30 ms queries.

**`it('reports a unit of work whose queries add up past the budget, once', function () {`**

── A unit of work's total ────────────────────────────────────────

**`dispatch(new SleepingQueriesJob(1))->onConnection('database');`**

Two jobs under the budget, then one over it. Were the total carried from
job to job, the second job would be blamed for the first one's time.

**`$this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '-…`**

The worker shares the suite's process, which is past the 128 MB default
long before this test runs: the worker would stop after one job (exit 12).

## `tests/Feature/Performance/RedisCacheStoreTest.php`

**`beforeEach(function (): void {`**

The cache and the rate limiter run on Redis from Phase C1 (spec §2). These
tests use the real store, never the array store: only a store that
serializes shows what survives the round trip (serializable_classes=false).

## `tests/Feature/Performance/ScheduledScanTest.php`

**`queriesIssuedBy()`**

── Audit finding MED-3 (#32) — unbounded scheduled scans ─────────
Both scheduled jobs did `->get()` then `foreach`, pulling an entire growing
table into memory. A backlog — the job paused, or a spike in bookings —
makes peak memory unbounded. `processOverdue` additionally dispatched
VisitNoShow *inside* its `lockForUpdate` transaction, so a slow listener
held the visit row lock for its whole duration.
Chunking is asserted through the SQL the scan issues rather than by
measuring memory: a chunked read is a bounded window (LIMIT + an id cursor),
an unbounded `get()` has neither. Creating enough rows to observe real
memory movement would make the suite minutes slower and still be noisy.

**`queriesIssuedBy()`**

- Returns the queries a callback issued

**`expect($scan)->toContain('limit 200')`**

A bounded window ordered by the id cursor — the shape chunkById emits,
and the shape an unbounded ->get() cannot have.

**`$baseline = DB::transactionLevel();`**

RefreshDatabase wraps each test in its own transaction, so the baseline
nesting level is 1, not 0. What matters is that the listener does not run
one level deeper — i.e. not inside penalize()'s lockForUpdate transaction.

**`it('processes every overdue visit across the scan', function () {`**

── Behaviour guards — chunking must not skip or double-process ───

**`UserSubscription::factory()->create([`**

Outside the reminder window — must not be picked up.

**`Event::fake();`**

Faked only now: Event::fake() replaces the dispatcher that Eloquent's
own creating/created hooks ride on, so faking before the factories run
would stop HasUuid populating `uuid` and the inserts would fail.

## `tests/Feature/Performance/SearchIndexTest.php`

**`SET LOCAL enable_sort = off`**

Earlier tests leave dead rows behind, which shifts the cost estimates until a full sort of 50 rows looks cheaper than the index. Turning full sorts off, like sequential scans, leaves one question: can the index deliver this order? Without `created_at` in the index the test still fails.

**`seedListingsForPlanner()`**

── Audit finding HIGH-2 (#30) — missing composite search index ───
The geo-fenced browse always runs
WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC, id DESC
and on PostgreSQL `foreignId()->constrained()` creates the FK but NOT an
index, unlike MySQL/InnoDB. So country_id was unindexed and no composite
matched the access path, leaving a seq scan plus a sort on every browse.
Column *order* is the thing worth pinning — a composite only serves this
query while country_id leads and created_at trails.

**`seedListingsForPlanner()`**

indexDefinitionsFor() lives in tests/Pest.php — shared with the other Wave 3
index findings.

**`seedListingsForPlanner()`**

Enough listings, spread across countries and statuses, for the planner to
have a real opinion — then ANALYZE so it actually holds one.

⚠️ This is not decoration. The plan assertion below used to run against an
empty table, where every candidate index costs within ~0.04 of every other and
the winner is decided by cost-model noise rather than by which index is
better. That is a coin flip, and it landed differently on CI (PostgreSQL 16)
than locally (15.17) the moment an unrelated change perturbed the estimates —
a red build caused by nothing that mattered.

Rows are bulk-inserted against one user and one property because the assertion
is about the *shape* of the data the planner sees, not about relationships.

**`DB::statement('SET LOCAL enable_seqscan = off');`**

enable_seqscan=off removes the small-table shortcut, so the plan shows
whether an index *can* serve this predicate and ordering at all — which
is the question the finding actually asks. Scoped to the transaction the
test already runs in, so it cannot leak into another test.

**`DB::enableQueryLog();`**

The SQL is captured from ListingService::search() itself rather than
written out here. A hand-written copy is what went stale once already:
the id tiebreaker was added to the app and this test kept explaining a
query the application no longer ran. LIMIT is part of that query — the
browse is paginated, and pagination is what makes the ordering worth
indexing.

**`expect($sql)->toContain('order by "created_at" desc, "id" desc');`**

Pin the capture to the query this test claims to be about, so a change to
the app's ordering cannot silently turn this into a different assertion.

**`expect($plan)->toContain('market_activities_country_id_status_created_at_index')`**

The deployed composite is (country_id, status, created_at) and carries no
id, so PostgreSQL adds an Incremental Sort that orders only within runs of
equal created_at — usually one row, measured at ~0.08 ms. That is
acceptable; a *full* sort of the match set is not. "Presorted Key" is what
distinguishes the two: it appears only when the index already delivers
created_at order. Extending the index to (…, created_at, id) belongs with
the keyset-pagination work.

## `tests/Feature/Profile/AvatarUploadTest.php`

**`beforeEach(function (): void {`**

#135 (decision D3): the profile only ever took an avatar *URL*, so there was
no way to upload a photo — and any external URL was rendered to everyone who
viewed the profile, which is a tracking pixel that logs who looks at which
agent, or an image that changes after moderation.

The avatar now goes through the media pipeline like a listing photo: EXIF
stripped once, derivatives generated, stored on our own disk.

**`Queue::assertPushed(ProcessMediaUpload::class);`**

Queued, not inline: the decode is exactly the work the queue exists for.

**`it('ignores an avatar URL sent to the profile endpoint', function () {`**

---- The external URL is gone -------------------------------------------------

**`$user = User::factory()->create();`**

The whole point: nobody can point the avatar at a URL they control.

**`Event::fake([ProfileCompleted::class]);`**

Completion is worth a grant, and it used to be judged only when the
profile was PATCHed. With the avatar on its own endpoint, an agent who
writes their bio first and uploads their photo last would otherwise never
cross the threshold.

**`$user = User::factory()->create();`**

profile_completed_at is a one-time stamp; the grant it earned is not
clawed back, so neither is the flag.

## `tests/Feature/Profile/ProfileTest.php`

**`giveProfileAnAvatar()`**

Give the profile an uploaded avatar. Since #135 completion needs media, not
a URL; uploading one is covered in AvatarUploadTest, so this attaches the row
these tests need without going through the endpoint.

**`giveProfileAnAvatar($profile);`**

profile_completed_at is intentionally not mass-assignable, so set it directly.

## `tests/Feature/Profile/PublicAgentProfileTest.php`

**`beforeEach(function (): void {`**

#134 (decision D3): the Agent profile screen had no API. Only
`GET /agents/{user}/reviews` existed, so a renter could read an agent's
reviews but not see who they were reviewing.

Public, so it carries no contact PII (contact is chat-only), and it 404s for
anyone whose listings a renter could not already reach, so the route cannot
be used to find out whether an account exists.

**`'zone_coverage' => Location::query()->whereIn('name', ['Makepe Missoke', 'Bonamoussadi'])…`**

References to the reviewed list (#167); the public still sees names.

**`$agent = publishedAgent();`**

Contact is exchanged in chat and never surfaced cross-user (audit 2026-05).

**`$agent = publishedAgent();`**

Reading a public profile must not write a trust_scores row either.

**`it('returns 404 for someone who is not an agent', function () {`**

---- Who has no public profile ----------------------------------------------

**`$cm = Country::firstWhere('iso_code', 'CM');`**

A signed-in visitor sees the country on their profile, exactly as
GET /listings scopes them. A single listing stays reachable by link.

**`$sameCountry = User::factory()->identityVerified()->inCountry($cm)->create();`**

Sanctum::actingAs, not $this->actingAs: the route is public, so the
resolver reads the sanctum guard explicitly (as GET /listings does).

## `tests/Feature/Profile/ZoneCoverageTest.php`

**`beforeEach(function (): void {`**

Agent areas as neighbourhood references (#167, C2 Task N3).

An agent picks their areas from the reviewed Douala list, so `zone_coverage`
now holds location uuids rather than free text. A place the list lacks goes
in `zone_proposals`, for an admin to add (#226). The public still sees
names; the owner gets the references too, to fill the picker back in.

**`it('converts stored names to references and keeps the rest as proposals', function () {`**

── Converting what agents already declared ───────────────────────

## `tests/Feature/Report/AdminReviewReportTest.php`

**`expect((float) $score->score)->toBe(47.00);`**

base 50 + reports_against weight (-3) = 47

**`$response = $this->actingAs($admin)`**

Admin sees admin-only fields

## `tests/Feature/Report/ReportFreezesPublishingTest.php`

**`it('refuses to freeze on a dismissed report', function () {`**

---- Incoherent input is refused, not silently ignored ---------------------

**`expect($report->fresh()->status->value)->toBe('pending');`**

The report is untouched — a refused freeze must not half-resolve it.

**`expect($log->metadata['reason'])->not->toBeEmpty();`**

An empty reason would reach the agent's mail as a blank line.

**`it('leaves live listings visible — taking them down stays a separate decision', function …`**

---- What it deliberately does not do --------------------------------------

**`expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull();`**

A threshold would hand anyone who can file three reports the power to stop
a competitor trading. Enforcement stays a human decision, every time.

## `tests/Feature/Review/ReviewTest.php`

**`app(TrustScoreService::class)->recompute($agent->id);`**

Initial trust score computed when review was created (not via API, so compute manually)

## `tests/Feature/Review/TrustScoreTest.php`

**`TrustScore::factory()->create([`**

Add dispute losses to push score further down

**`it('updates trust score after review via API', function () {`**

── Integration: Review submission recomputes score ─────────────

## `tests/Feature/Schema/AdminQueryIndexTest.php`

**`planFor()`**

Issues #33 and #34. Three admin queries had no usable index: the two
new-user counts on the dashboard, the active-subscription count, and the user
search — which used four leading-wildcard ILIKEs and so could not use any
btree at all.

The search index is the one that can break silently. It is built on a SQL
*expression*, and PostgreSQL only consults an expression index when the query
is written against that same expression. Edit User::SEARCH_EXPRESSION without
shipping a matching migration and the search keeps returning correct rows
while quietly reverting to a sequential scan of the largest table. Nothing but
a plan assertion catches that.

**`planFor()`**

The query plan PostgreSQL would use, with sequential scans penalised.

Test tables hold a handful of rows, where a seq scan is genuinely the cheapest
plan no matter what indexes exist — so an unpenalised EXPLAIN here proves
nothing. Penalising it asks the question we actually care about: *can* this
query reach the index at all? `SET LOCAL` keeps the setting inside the
RefreshDatabase transaction so it cannot leak into another test.

**`expect(planFor(User::query()->search('jane doe')))`**

If this fails, User::SEARCH_EXPRESSION and the expression the index was
built on have drifted apart — see 2026_09_02_135840_add_trigram_search_index_to_users.

**`User::factory()->count(5)->create();`**

`latest()` was an unindexed sort on every page of the user directory. The
index added for the dashboard counts serves it backwards, for free.

**`$plan = Plan::factory()->forAgents(7)->create();`**

`user_subscriptions` already had `(user_id, status)` and `(ends_at)`, and
neither works here: a btree is only searchable from its leading column, so
the first cannot start at `status` and the second cannot narrow on it. The
composite leads with the equality predicate and closes with the range one.

**`$rows = [];`**

Seeded and ANALYZEd rather than asserted on three rows, because unlike the
`users` cases above this one has a genuine competitor: the pre-existing
`(ends_at)` index *can* answer the range predicate on its own. On an empty
table the two cost within a rounding error of each other and the winner is
decided by cost-model noise — which is exactly how the sibling
`SearchIndexTest` assertion passed locally on PostgreSQL 15 and failed on
CI's 16. With real statistics the composite wins because it is better.

## `tests/Feature/Schema/ConcurrentIndexMigrationTest.php`

**`allowlistedNonConcurrentIndexMigrations()`**

The standing rule from #90: every migration that adds an index to a table
that already exists builds it CONCURRENTLY.

A plain CREATE INDEX holds an ACCESS EXCLUSIVE lock on the table for the whole
build, blocking every read and write to it. That is invisible on an empty
database, which is exactly how this became a three-migration problem instead
of a one-migration one: each was individually waved through as it landed,
because on a development machine each was genuinely harmless.

This test is the thing that stops a fourth. It also documents, in the
allowlist below, the cases where the rule legitimately cannot apply.

**`allowlistedNonConcurrentIndexMigrations()`**

Migrations that add an index or unique constraint to an existing table
without CONCURRENTLY, each with the reason it is allowed to.

Two grounds for allowing one:

  COLUMN     — the index is added in the same `ALTER TABLE` as the column it
               indexes. A concurrent build needs that column already
               committed, so complying means splitting one migration into
               two — for a lock that is instantaneous on the empty table
               these all ran against.
  CONSTRAINT — `$table->unique()` compiles to `ADD CONSTRAINT`, which has no
               concurrent form. Complying means `CREATE UNIQUE INDEX
               CONCURRENTLY` followed by `ADD CONSTRAINT … USING INDEX`,
               which changes the object type and the `down()` that drops it.

Both grounds share a premise worth stating: **on the first deploy every one of
these runs against an empty table**, so the lock costs nothing. They are
listed rather than rewritten because the rewrite would be churn with real
risk and no benefit. A migration written *after* launch has neither excuse.

- Returns migration basename => reason

**`'2026_04_04_015846_add_missing_columns_to_locations.php' => 'COLUMN',`**

COLUMN — indexes `name` in the same ALTER that adds it. `locations` is
also bounded reference data, a few hundred rows at most.

**`'2026_04_04_015848_add_social_auth_columns_to_users.php' => 'COLUMN, CONSTRAINT',`**

COLUMN + CONSTRAINT — adds both social_provider columns, then a unique
constraint across the pair.

**`'2026_04_04_212511_add_uuid_to_all_tables.php' => 'COLUMN, CONSTRAINT',`**

COLUMN + CONSTRAINT — adds `uuid` to every table and makes it unique.
Also backfills, so it could never have been lock-free anyway.

**`'2026_04_05_115221_add_idempotency_key_and_status_index_to_payment_transactions.php' => '…`**

COLUMN + CONSTRAINT — adds idempotency_key, then a unique constraint
over (user_id, idempotency_key) plus a status index.

**`'2026_04_05_115705_add_unique_user_id_to_profiles.php' => 'CONSTRAINT',`**

CONSTRAINT — index-only, but `unique()` is a constraint, not an index.

**`'2026_04_27_100001_migrate_wallets_to_per_currency_unique.php' => 'CONSTRAINT',`**

CONSTRAINT — also rewrites wallet rows, so it is a data migration that
happens to end in a unique constraint.

**`'2026_05_16_172401_add_referral_code_to_profiles.php' => 'COLUMN, CONSTRAINT',`**

COLUMN + CONSTRAINT — adds referral_code and makes it unique.

**`'2026_09_19_224151_move_profile_avatar_to_media.php' => 'COLUMN, CONSTRAINT',`**

COLUMN + CONSTRAINT — adds avatar_media_id with its foreign key in the
same ALTER, and drops the avatar_url column it replaces (#135).

**`migrationSourceWithoutComments()`**

A migration's source with comments removed.

Stripping them is not cosmetic. Several of these migrations *discuss*
`CREATE INDEX` and `Schema::table()->index()` in their docblocks — explaining
why they no longer do it — so a plain text scan flags the files that were
fixed and reports nothing about the ones that were not.

**`migrationUpBody()`**

Only `up()` is scanned. `down()` legitimately rebuilds whatever `up()` dropped
— the escrow migration re-creates the index it removes — and a rollback is a
deliberate, supervised act, not something that runs unattended on a live box.

**`blockingIndexBuildsIn()`**

Index-building that would take an ACCESS EXCLUSIVE lock, or an empty list.

**`$segments = preg_split(`**

Indexes declared inside `Schema::create()` are fine: the table is being
created, so it is empty and the lock is instantaneous. Only `Schema::table()`
touches something that may already hold rows.

**`$migrations = [`**

CREATE INDEX CONCURRENTLY cannot run inside one, and Laravel wraps
PostgreSQL migrations by default — so dropping this property silently
turns every one of these back into a blocking build.

**`DB::statement('DROP INDEX media_one_primary_per_parent_unique');`**

A concurrent unique build validates existing rows at the *end* of its
second pass, and this migration cannot run in a transaction — so without
an up-front probe a single duplicate aborts it after minutes of work,
leaving the indexes built before it committed and an invalid one behind.

**`Media::factory()->count(2)->create([`**

mediable_id is polymorphic and carries no foreign key, so an arbitrary id
is enough to make two primaries collide on one parent.

**`->toContain('424242')`**

…and which rows broke it, so the operator can act without a query.

**`->toContain('Nothing has been changed');`**

And that they have lost nothing by hitting this.

**`expect(DB::select("SELECT 1 FROM pg_class WHERE relname = 'media_one_primary_per_parent_u…`**

Aborting before any build is the point: no index was created, so a retry
after cleanup starts from a known state rather than a partial one.

**`$migration = require database_path('migrations/2026_07_07_120000_add_wave1_concurrency_co…`**

The negative case matters as much: a probe that reported duplicates on
healthy data would block every deploy. `up()` itself is not called here —
its CREATE INDEX CONCURRENTLY cannot run inside the test transaction —
but every probe query is exercised exactly as the migration runs them.

## `tests/Feature/Schema/ForeignKeyIndexTest.php`

**`allowlistedUnindexedForeignKeys()`**

Issue #90. On PostgreSQL a foreign key creates a constraint and nothing else,
so an FK column is unindexed unless someone adds one explicitly. That gap
produced three findings one at a time (#30, #31, #89) before a sweep showed 38
of 70 FKs had no index.

Fixing 38 stops the bleeding; it does not stop the 39th. This test pins the
whole set: any FK that is neither indexed nor on the allowlist below fails CI,
and skipping one deliberately means writing the reason down here.

**`allowlistedUnindexedForeignKeys()`**

FKs that are deliberately NOT indexed, each with the reason.

Three grounds for skipping:
  BOUNDED  — reference/config table of at most a few hundred rows. The planner
             will prefer a sequential scan anyway, so an index is pure write
             cost.
  ATTRIB   — records who did something. Never filtered on, and the parent
             (a user) is soft-deleted, so no referential-integrity scan fires.
  UNUSED   — no query filters on it today. Revisit if one appears; the cost of
             adding an index later is one migration.

**`'countries.default_currency_id',`**

BOUNDED — reference data, a few hundred rows at most.

**`'identity_verifications.reviewed_by',`**

ATTRIB — "who performed this", never a query predicate.

**`'market_activities.currency_id',`**

UNUSED — no current query filters on these.

**`'payment_transactions.currency_id',`**

listings are never filtered by currency

**`'profiles.country_id',`**

revenue-by-plan reporting does not exist yet

**`'search_preferences.location_id',`**

the geo-fence reads one user's own profile, by user_id

**`'search_preferences.property_type_id',`**

alert matching is not implemented

**`$unindexed = array_map(`**

Guards the other direction: an allowlist entry that gained an index is a
stale justification, and stale justifications are how the list rots into
something nobody trusts.

**`$definitions = indexDefinitionsFor('market_activities');`**

Issue #89 specifically: GET /my-listings filters user_id, and column order
is the part a later migration can silently break.

## `tests/Feature/Security/AccountRateLimitTest.php`

**`beforeEach(function (): void {`**

#224: sign-up, sign-in and password reset are limited per device, under a
per-IP ceiling, as C1 made the api and public limiters. On mobile data in
Douala thousands of phones can share one address, so strangers on one IP
must not use up each other's budget. The per-email budgets stay: they
protect one account and one inbox whatever the device.

The ceiling is shrunk to 8 so it is reached in a handful of requests.

**`accountRequestAs()`**

One account request, sent the way the Nuxt server sends it: from the trusted proxy, vouching for a device.

## `tests/Feature/Security/CorsHardeningTest.php`

**`$allowedOrigin = 'https://app.drymhome.test';`**

── Audit finding SEC-15 (#27) — CORS over-permission ─────────────
`allowed_methods` and `allowed_headers` were both ['*'] while
`supports_credentials` was true. The origin list was already an explicit
allow-list with no patterns, so the genuinely dangerous
credentials-plus-reflected-any-origin combination never occurred — but a
credentialed CORS surface should not advertise verbs and headers the API
does not serve.
No RefreshDatabase here on purpose: HandleCors answers the preflight before
the request reaches routing, so none of these touch the database.

**`beforeEach(function () use ($allowedOrigin) {`**

Pin the allow-list instead of inheriting it from the developer's .env, which
now feeds config/cors.php through CORS_ALLOWED_ORIGINS / FRONTEND_URL. Two
entries also keep php-cors on its origin-matching path: given exactly one
allowed origin it echoes that origin unconditionally and leaves enforcement
to the browser, so a single-origin list cannot demonstrate a refusal.

**`$preflight = function (string $origin, string $method = 'POST') {`**

Issue a browser preflight. The Access-Control-Request-* headers are what a
real browser sends ahead of a credentialed cross-origin request.

**`it('refuses a verb the api does not serve instead of reflecting it', function () use ($pr…`**

Note on what is worth asserting here: php-cors never emits a literal '*'.
Given allowed_methods = ['*'] it echoes back the method the browser asked
for, and given allowed_headers = ['*'] it echoes the requested header list.
So "the response does not contain a star" is green even while the wildcard
is in place. The property that actually distinguishes a bounded config is
that an unsupported verb or header is refused rather than reflected.

**`expect($methods)->toContain('GET', 'POST', 'PUT', 'PATCH', 'DELETE')`**

Every verb in routes/api.php, and nothing beyond it.

**`expect(mb_strtolower((string) $headers))`**

Authorization carries the Sanctum bearer token; application/json is not a
CORS-safelisted Content-Type, so both must be advertised explicitly or
every authenticated cross-origin request fails preflight.

**`it('still allows the configured frontend origin', function () use ($preflight, $allowedOr…`**

── Preservation guards — behaviour that must survive the tightening ──

## `tests/Feature/Security/DemoMediaSafetyTest.php`

**`it('fails when demo media rows sharing the photo pool are present', function (): void {`**

Demo media share stock-photo files through `pool_key` (Phase C1). They must
never reach a real database unnoticed, so the deploy guard fails on any
row that carries one. The command exits non-zero in this suite whatever
happens (Scramble is installed), so each test pins its own line.

## `tests/Feature/Security/LimiterIsolationTest.php`

**`redisConfiguredWith()`**

#201: the rate limiter must never share the evicting cache. Eviction is per
Redis instance, so if the limiter's counters lived beside the catalogue
cache, anyone could flood the cache with distinct searches, push their own
counters out and reset their limits. The limiter gets its own store and its
own non-evicting instance; the deploy guard refuses anything else.

phpunit.xml keeps the suite's counters in the array store (CACHE_LIMITER_STORE),
so the shipped default is read from the config file itself. The deploy guard
exits non-zero in this suite whatever happens (Scramble is installed), so each
test pins its own line.

**`redisConfiguredWith()`**

A Redis connection whose CONFIG GET answers like an instance configured with $settings.

**`fakeRedisConnections()`**

Points Redis::connection() at fakes, by connection name; a missing name throws, like an unreachable instance.

**`limiterOnItsOwnInstance()`**

The default store on Redis, the limiter on its own connection to another instance.

## `tests/Feature/Security/LoginHardeningTest.php`

**`$assertComparedAgainstRealHash = function () {`**

── Audit finding SEC-9 (#23) — timing-based user enumeration ─────
login() read the user, then `! $user || ! Hash::check(...)`. When the email
did not exist, || short-circuited and the deliberately-slow bcrypt compare
never ran, so unregistered emails answered measurably faster. Same JSON,
different timing — enough to enumerate accounts.

**`$assertComparedAgainstRealHash = function () {`**

A real bcrypt digest, not '' — an empty/invalid hash short-circuits inside password_verify.

**`it('throttles repeated login attempts for the same email and IP', function () {`**

── Audit finding SEC-12 (#24) — brute-force protection ───────────

**`foreach (range(1, 10) as $i) {`**

One attempt per IP keeps the per-(email+IP) limiter well clear, isolating
the per-account counter — the distributed-stuffing case the finding names.

**`foreach (range(1, 8) as $i) {`**

Budget reset: another 8 failures must not trip the 10-failure threshold.

**`foreach (range(1, 6) as $ignored) {`**

Burn the login limiter for this IP.

**`$this->postJson('/api/v1/auth/register', [`**

Registration has its own limiter, so it is still reachable.

## `tests/Feature/Security/MassAssignmentTest.php`

**`it('ignores a status key passed to fill', function () {`**

── Audit finding SEC-11 (#22) ───────────────────────────────────
profiles.status drives suspension (EnsureActiveAccount / User::isSuspended)
and country_id drives the listing geo-fence. Both were mass-assignable and
shielded only by UpdateProfileRequest omitting them from its rules, so any
future path filling a Profile with less-filtered data would let a user
self-lift a suspension or move themselves between country scopes.
These assert the guard at the *model* level, independent of any form request.

**`$this->actingAs($user)->patchJson('/api/v1/profile', [`**

EnsureActiveAccount blocks the request outright; the point is that even if
that middleware were ever bypassed, the model would not accept the key.

**`it('still suspends and reactivates through the moderation service', function () {`**

── Regression: the legitimate server-side writers must still work ──

## `tests/Feature/Security/PhpSecurityFloorTest.php`

**`runningPhp()`**

php2shell (#248): CVE-2026-109618 and CVE-2026-109619 let anyone run code on
a PHP server without signing in. The guard now requires the releases of
17 December 2026 (8.5.14, 8.4.29, 8.3.38) and refuses an older build of each
minor version, including the ones that only have the php2shell fix (#263).
The command exits non-zero in this suite whatever happens (Scramble is
installed), so each test pins its own line, and runs as the PHP it names
rather than whichever one runs the suite.

**`it('keeps composer\'s php floor at or above the guard\'s fixed 8.4 release', function ():…`**

composer.json's floor is the first line of defence: Composer refuses to
install, and the autoloader refuses to run, on an older PHP, on every
machine. It must never fall behind the guard's fixed 8.4 release, so the
next PHP security release raises both.

## `tests/Feature/Security/PiiExposureTest.php`

**`it('does not expose the agent contact on a public listing', function () {`**

Contact PII (email, phone, verification timestamps, social provider) must
never appear in a payload one user receives about another, nor on any public
route. On this platform contact is exchanged in-app via chat. PII lives only
on the self endpoints (UserResource) and the admin detail view
(AdminUserResource). These tests pin that contract.

**`$this->actingAs($renter)->getJson("/api/v1/visits/{$visit->uuid}")`**

Renter views the agent.

**`$this->actingAs($agent)->getJson("/api/v1/visits/{$visit->uuid}")`**

Agent views the renter — the trust-signal-enriched shape still omits contact.

## `tests/Feature/Security/ProductionSafetyTest.php`

**`it('fails when the reverb secret is still the committed placeholder', function () {`**

── Audit findings SEC-16 (#28) and SEC-15 (#27) — deploy guard ───
`app:verify-production-safety` already asserted that Scramble is absent and
APP_DEBUG is off. Two blind-copy hazards it did not cover:
* `.env.example` ships placeholder Reverb credentials. Deployed verbatim
they are a publicly-known broadcast secret.
* `config/cors.php` hardcoded localhost origins, so a credentialed CORS
allow-list containing developer machines could reach production.
The command exits non-zero in this suite regardless, because Scramble is a
dev dependency and therefore installed — matching the existing assertions in
tests/Feature/ApiDocsTest.php. Each test below pins its own check's line.

**`config(['broadcasting.connections.reverb.secret' => 'drim-home-secret']);`**

The literal value in .env.example — never valid outside local.

**`it('fails when frontend_url holds more than one url', function () {`**

── FRONTEND_URL must be exactly one absolute URL ────────────────
Six call sites read it. `config/cors.php` splits it on commas; the other five
concatenate it as a string to build redirect targets, OAuth callback URIs and
the payment open-redirect allow-host. A comma-separated value therefore passes
the one check a human would exercise in a browser while silently producing
malformed URLs everywhere else -- including a password-reset link that goes out
by email, and an open-redirect guard whose parsed host can never match anything.
Multiple frontend origins belong in CORS_ALLOWED_ORIGINS, which is built for a
list. This guard makes the mistake a failed deploy rather than a silent one.

## `tests/Feature/Security/RateLimitTest.php`

**`it('throttles sensitive report submissions after 5 per minute', function () {`**

Rate limiting (audit S3). Counters reset between tests because the global
beforeEach in Pest.php flushes the array cache the limiter writes to.

**`$this->postJson('/api/v1/payments/webhook', [])`**

Signature verification fails closed (403) on an empty payload, but the
throttle middleware still stamps its headers on the way out.

## `tests/Feature/Security/TokenHardeningTest.php`

**`$login = function (User $user): string {`**

── Audit finding SEC-14 (#26) — token hardening ──────────────────
Tokens were minted with Sanctum's default wildcard abilities and no
identifying prefix. The wildcard is a deliberate first-party choice (see the
docblock on AuthService::issueToken); the missing prefix was not — without
one, a token pasted into a public repo or a log looks like any other random
string and no secret scanner can spot it.

**`$login = function (User $user): string {`**

Log in and return the plain-text token the client receives.

**`expect(config('sanctum.token_prefix'))->not->toBe('')`**

Sanctum's wire format is "<id>|<secret>"; the prefix lives on the secret.

**`$this->withHeader('Authorization', 'Bearer '.$token)`**

The prefix is hashed into the stored digest, so a mismatch between mint
and lookup would break every authenticated request in the application.

**`expect($user->tokens()->sole()->abilities)->toBe(['*']);`**

Pins the decision rather than the default: these are first-party SPA
tokens and are scoped by policies, not abilities. If a restricted or
integration token is ever introduced, this test should fail and force
the ability set to be reasoned about explicitly.

## `tests/Feature/Security/TrustedProxyTest.php`

**`beforeEach(function (): void {`**

Laravel believes X-Forwarded-For only from the addresses in TRUSTED_PROXIES
(Phase C1, spec §1). The backend stays publicly reachable for webhooks,
social callbacks and the admin app; trusting every caller would let anyone
choose the IP that the rate limits and the guest country fence key on.

## `tests/Feature/Security/VisitorRateLimitTest.php`

**`beforeEach(function (): void {`**

Guests are limited per device, behind a per-IP ceiling (Phase C1, spec §1).
A LAN or a carrier-grade NAT puts many people behind one address, and one
busy device must not lock the rest out. The device id is sent by the Nuxt
server as X-Device-Id and believed only from a trusted proxy.

Budgets are shrunk per test so a limit is reached in a handful of requests.

**`publicReadAs()`**

One public read, sent the way the Nuxt server sends it.

## `tests/Feature/Seeders/PaymentGatewaySeederTest.php`

**`$this->seed(PaymentGatewaySeeder::class);`**

A driver exists for PayUnit, but routing traffic there is an
operational decision rather than a deploy side effect: it needs
is_active flipped *and* the country_currency_gateway pivot repointed.

## `tests/Feature/Seeders/PromotionalCampaignSeederTest.php`

**`it('does not switch off a running launch promo when the seeder re-runs', function () {`**

---- The bug this closes ----------------------------------------------------

**`campaign('launch-promo-agent')->update([`**

The business-affecting half of #105, and the reason it was the worst of the
three: `launch-promo-*` ships inactive and is *started* by flipping
`is_active`. A deploy that seeded therefore switched a live promotional
campaign back off — no error, no log line, and diagnosed weeks later as
"conversions dropped".

**`campaign('referral-agent')->update(['is_active' => false]);`**

An agent campaign: it ships on, so switching it off is a real change
(the renter ones ship off since #130, which would make this vacuous).

**`campaign('signup-trial-agent')->update(['config' => ['days_from_signup' => 14]]);`**

The admin edit is a merge-patch, so a seeder rewrite would silently undo
whatever an operator tuned — here, a trial shortened from 30 days to 14.

**`it('still corrects the identity columns it owns', function () {`**

---- What the seeder still owns ---------------------------------------------

**`campaign('signup-trial-agent')->update(['name' => 'Typo']);`**

The split is by owner, not a blanket freeze. `slug`, `name`, `type` and
`plan_id` are explicitly not admin-editable (see UpdateCampaignRequest), so
they remain the seeder's to fix — which is how a typo'd label ships.

**`it('seeds the agent campaigns on, except the launch promo, and every renter campaign off …`**

---- Fresh installs are unaffected -------------------------------------------

**`expect(campaign('launch-promo-agent')->is_active)->toBeFalse()`**

No row exists, so the defaults apply — the create path has to keep working
or a new environment starts with nothing switched on. Renter campaigns
ship off since #130: no renter paid tier has an enforced feature.

**`expect(campaign('signup-trial-agent')->plan->slug)->toBe('agent-pro')`**

#130: Premium buys nothing Pro doesn't and is off sale, so a trial of it
would hand users a plan they can't renew.

**`$premium = Plan::query()->where('slug', 'agent-premium')->value('id');`**

plan_id is seeder-owned, so an environment seeded before #130 is fixed by
the next seed as well as by the data migration.

## `tests/Feature/Seeders/RoleSeederTest.php`

**`$this->seed(RoleSeeder::class);`**

The row exists so the console command has something to attach, but
holding it requires `php artisan superadmin:designate` — it is never
granted through the API. See UserModerationService.

## `tests/Feature/Subscription/ActionEarnedListenersTest.php`

**`expect($grants->pluck('plan.slug')->all())->toBe(['agent-pro']);`**

Only the agent campaign is live since #130: renter trials unlock nothing.

## `tests/Feature/Subscription/EndToEndLifecycleTest.php`

**`gateFor()`**

End-to-end lifecycle tests for Phase 11.

Each test wires multiple subsystems together (signup → grants →
gate-service → soft paywall → CinetPay charge → webhook → reminder
command → admin CLI). Per-subsystem unit tests live in their own files;
these only verify the integration seams.

**`expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-pro…`**

1. Right after signup — the Pro trial is active (#130: trials grant Pro,
the highest tier on sale; renters get no trial).

**`$this->travel(31)->days();`**

2. Travel past grant expiry into the grace window (day 31).

**`$this->travel(10)->days();`**

3. Travel past the grace window (grant expired 38 days ago, grace was 7).

**`$user->markEmailAsVerified();`**

Stand in for the user clicking the emailed link — the platform is gated on
a confirmed address, so a real lifecycle passes through this step.

**`$this->travel(31)->days();`**

Travel into the grace window (day 31).

**`$subscribeResponse = $this->actingAs($user)`**

Subscribe — returns the redirect URL + pending payment uuid.

**`$payload = ['cpm_trans_id' => $payment->gateway_transaction_id];`**

CinetPay calls back → webhook activates the sub.

**`$current = $this->actingAs($user)`**

SubscriptionResource reflects the new state — paid wins over grace.

**`$this->travel(5)->days();`**

Replay the webhook some time later.

**`$this->travel(28)->days();`**

Travel to within the 3-day reminder window (sub ends 30d from purchase).

**`$invitee->markEmailAsVerified();`**

Stand in for the invitee clicking the emailed link before using the platform.

**`$this->actingAs($inviter)`**

Both users should see an effective plan via /subscriptions/current.

## `tests/Feature/Subscription/GracePeriodTest.php`

**`UserGrant::factory()->create([`**

Expired grant within grace — would otherwise resolve as grace.

**`UserSubscription::factory()->create([`**

Active lower-tier subscription — wins because it is currently live.

**`UserGrant::factory()->create([`**

Higher-tier grant, expired earlier.

**`UserGrant::factory()->create([`**

Lower-tier grant, expired more recently — wins.

**`expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();`**

3 days expired with only 2 days grace → locked.

## `tests/Feature/Subscription/GrantServiceTest.php`

**`PromotionalCampaign::query()->where('slug', 'signup-trial-renter')->update(['is_active' =…`**

The renter campaign ships switched off (#130); switched on, it grants too.

**`PromotionalCampaign::query()->where('slug', 'verified-identity-bonus-renter')->update(['i…`**

Two matching campaigns: the renter one ships switched off (#130).

## `tests/Feature/Subscription/PublicPlansEndpointTest.php`

**`it('lists the plans on sale to a guest, grouped by audience in tier order', function () {`**

#132 (decision D3): the client can't discover what to subscribe to.
`POST /subscriptions/{plan:uuid}/subscribe` takes a plan UUID, and the only
plan listing was admin-only. The Plans page is visible to guests, and it sells
only what the code enforces (#130), so the public shape carries enforced
entitlements and nothing else.

**`Plan::factory()->forAgents(7)->create(['slug' => 'agent-late']);`**

Inserted after the seeded renter plans, so only real sorting puts it
before them: insertion order alone would list it last.

**`$pro = collect($this->getJson('/api/v1/plans')->json('data'))->firstWhere('slug', 'agent-…`**

Agent Pro is seeded with listing_analytics, lead_management and more;
none of them gate anything, so pricing must not sell them (#130).

**`$body = $this->getJson('/api/v1/plans?audience=renter')->assertOk()->getContent();`**

An empty PHP array serialises as [], which a client reading
entitlements.max_active_listings would have to special-case.

**`Http::fake([`**

The point of the endpoint: a client can go from the pricing page to
checkout without knowing a UUID in advance.

## `tests/Feature/Subscription/ReferralSignupTest.php`

**`expect(UserGrant::query()`**

One live signup campaign since #130: the agent Pro trial.

**`$code = strtoupper(Str::random(8));`**

Can't self-refer at registration since we don't yet have a profile, but
we model the equivalent: a user creating an account using their *own*
future code is impossible — the code only exists post-creation. The unit-
level self-referral guard in GrantService is the safety net for any code
path that re-fires referral issuance after the fact.

**`$response->assertUnprocessable();`**

Code does not exist in profiles ⇒ validation fails. The self-referral
attack surface only opens later if a profile-update flow lets users
change their own code; GrantService::issueReferralPair already rejects.

**`expect(Profile::query()->where('referral_code', $user->profile->referral_code)->count())-…`**

Just for clarity — the existing profile auto-generated a referral_code.

## `tests/Feature/Subscription/SellOnlyEnforcedPlansTest.php`

**`const D4_HIDDEN_PLANS = ['agent-premium', 'renter-explorer', 'renter-premium'];`**

#130 (decision D4): pricing sells only entitlements the code enforces.

Of the seeded plan features only `max_active_listings` is read anywhere, so
Agent Premium buys nothing Pro doesn't, and neither renter paid tier buys
anything. Those three plans come off sale. Every promotional campaign used to
grant a Premium plan: the agent ones now grant Pro, the same effective
entitlement, and the renter ones are switched off because a renter trial
unlocks nothing.

**`it('puts only plans with an enforced entitlement on sale on a fresh install', function ()…`**

---- What is on sale ---------------------------------------------------------

**`Plan::query()->where('slug', 'agent-pro')->update(['is_active' => false]);`**

PlanSeeder used to write is_active => true on every run, so taking a plan
off sale lasted until the next deploy that seeded: the #105 bug class.

**`sellOnlyEnforcedPlansMigration()`**

What the campaigns grant on a fresh install (a Pro trial, nothing for
renters) is asserted where each grant path is tested: GrantServiceTest,
ActionEarnedListenersTest, ReferralSignupTest and EndToEndLifecycleTest.

**`sellOnlyEnforcedPlansMigration()`**

---- Existing environments: the data migration -------------------------------

**`restorePreD4State()`**

Put the database back in its pre-#130 shape: everything on sale, every campaign on Premium.

**`PromotionalCampaign::query()->where('slug', 'launch-promo-agent')->update(['is_active' =>…`**

An operator's own switch on an agent campaign is theirs, and must survive.

## `tests/Feature/Subscription/SubscriptionCurrentEndpointTest.php`

**`it('carries enforced entitlements, not every seeded feature', function () {`**

---- #141: My plan sells nothing the code does not enforce --------------------

**`$user = User::factory()->create();`**

The same problem as #130, one screen along. Agent Pro is seeded with
listing_analytics, lead_management, a response-time badge and zone
coverage; none of them gate anything, so a My plan screen built from this
payload would list four features the product does not have.

**`$user = User::factory()->create();`**

description is English-only seeder text; the client renders its own,
translated, from the entitlements (#132).

## `tests/Feature/Subscription/SubscriptionExpiryTransitionTest.php`

**`$sub = subscriptionEnding(`**

Cancellation is a deliberate act with its own timestamp. A lapsed-date sweep
must not rewrite that history into the blander "expired".

**`it('does not disturb the grace window when it flips a row', function () {`**

---- The regression this whole change hinges on ----------------------------

**`$user = User::factory()->create();`**

The reason flipping status is safe at all: resolveMostRecentlyExpired()
filters purely on time and never reads `status`. If that ever changes, the
sweep would silently end everyone's grace period early — entitlements
vanishing a week before they should, with nothing in the logs.

grace_days defaults to 7, so a subscription that ended 2 days ago is inside it.

**`it('stops counting lapsed subscriptions as active, without waiting for the sweep', functi…`**

---- The metric the dead state was corrupting ------------------------------

**`$admin = User::factory()->withRole('admin')->create();`**

QUAL-9: the metric counted status=ACTIVE with no date guard, so every
subscription ever sold stayed "active" forever. Making it time-correct means
the number is right between sweeps too, not only after one has run.

## `tests/Feature/Verification/AgentApprovalTest.php`

**`$renter = User::factory()->withRole('renter')->create();`**

Renters verify their identity too — it gates booking a visit — and most
verifications will be theirs. Granting on approval alone would hand the
capability to exactly the people the gate exists to keep it from.

**`it('emails the rejection reason, which was previously persisted and never sent', function…`**

--- Rejection reaches the user ---

## `tests/Feature/Verification/VerificationTest.php`

**`for ($i = 1; $i <= config('verification.max_attempts'); $i++) {`**

Create max_attempts (3) rejected verifications

## `tests/Feature/Visit/NoShowMechanicTest.php`

**`expect((float) $score->score)->toBe(46.00);`**

base 50 + no_show weight (-4) = 46

**`TrustScore::factory()->create([`**

Renter has 2 prior no-shows on their trust score.

**`it('penalises an agent who accepted and never turned up, end to end through the API', fun…`**

── #129 (D2) the agent branch, reached through the API ──────────
Every test above builds its visit with the factory. Until #129 the agent
branch was only reachable that way: accepting a request stamped
agent_confirmed_at, so no SCHEDULED visit produced by the API could ever
be "confirmed by the renter only". This walks the real path instead.

**`it('expires an unanswered request once its time has passed, and leaves future ones pendin…`**

── #50 requests the agent never answered ────────────────────────

**`$accepted = Visit::factory()->scheduled()->create(['scheduled_at' => now()->subHour()]);`**

Accepted and just held, so still inside its confirmation grace window.

## `tests/Feature/Visit/ResolveDisputeTest.php`

**`$this->actingAs($admin)`**

Visit is now CANCELLED, so resolve() rejects it.

**`expect((float) $score->score)->toBe(45.00);`**

base 50 + disputes_lost weight (-5) = 45

## `tests/Feature/Visit/VisitTest.php`

**`it('lets the agent accept a pending visit without recording attendance', function () {`**

── #129 (D2) accepting a request is not attending the visit ─────

**`it('allows up to max_concurrent_pending pending visits per renter', function () {`**

── Concurrent-booking throttle (Phase 14) ─────────────────────

**`Visit::factory()->pending()->count(2)->create(['renter_id' => $renter->id]);`**

Pre-seed 2 pending visits — same renter, different listings.

**`$listing = MarketActivity::factory()->active()->create();`**

3rd booking succeeds (at the limit).

**`$this->actingAs($renter)->postJson("/api/v1/visits/{$stale->uuid}/cancel")`**

At the limit: 4th would 429

**`$this->actingAs($renter)->postJson('/api/v1/visits', [`**

3 visits total, but only 2 are pending/scheduled — booking 4th total/3rd pending is OK.

**`it('exposes renter trust signals when the agent fetches the visit', function () {`**

── Trust signals on agent's view (Phase 14) ────────────────────

**`Visit::factory()->bothConfirmed()->count(2)->create(['renter_id' => $renter->id]);`**

Past completed visits inflate the count

**`$renterPayload = $response->json('data.renter');`**

Deliberate: the score is already public through GET /trust-scores/{user},
so showing renters their own reveals nothing new.

**`expect($renterPayload)`**

The enriched shape stays agent-only.

## `tests/Pest.php`

**`indexDefinitionsFor()`**

Every index definition on a table, as PostgreSQL reports it — e.g.
"CREATE INDEX foo ON public.bar USING btree (a, b)".

Shared because the Wave 3 audit findings each pin an index by column order,
which is the part a later migration can silently break.

**`fakeImageProcessor()`**

Binds an image processor that reads real dimensions but encodes nothing,
for tests about which variants are written rather than how (Phase C1).

**`registrationFor()`**

A valid renter sign-up for an address, as the client sends it (Phase C2).

**`pest()->beforeEach(function () {`**

Auto-seed reference data (currencies, countries, payment gateways) before
every Feature test that opts into RefreshDatabase.

Why: factories for Profile, MarketActivity, Visit look up rows in those tables
(e.g. Currency::firstWhere('iso_code', 'XAF')); without seeding, factory-driven
tests fail with FK violations. Seeders are idempotent (updateOrCreate-based).

**`Cache::flush();`**

The array cache store persists across tests in a process. Flush it so each
test starts clean: platform settings are re-read from their freshly seeded
state (not an override a prior test wrote), and rate-limiter counters reset
— otherwise `throttle:` hits keyed by the auto-incremented (and per-test
reset) user id would accumulate across tests and trip spurious 429s.

## `tests/Feature/Performance/ListingEagerLoadTest.php`

The `my-listings` test sends one request before it counts, because the first
one fills the platform settings cache.

## `tests/TestCase.php`

`actingAs()` gives an admin a session that did the second step, so tests about other things need no code. `AdminTwoFactorTest` never uses it: it signs in with real tokens. `Sanctum::actingAs()` gives no admin rights.

## `tests/Support/InMemoryBucket.php`

An S3 bucket held in memory. `Storage::fake()` gives a local folder, where
`path()` returns a file that can be opened, so it hides exactly the mistakes
that break R2. Here Laravel's real S3 code runs, and only the network is
replaced. `writesAllowed` makes later saves fail; `bytesSent` cuts files short.

## `tests/Feature/Listing/KeepBestListingsTest.php`

Each ranking rule has a listing that another rule would put first, so removing one rule
changes the result.

## `tests/Feature/Subscription/PlanEndReminderTest.php`

The dates are counted by hand from the example the user approved: the last day is
30 June, seven more days, and the listings come down on 8 July.

## `tests/Feature/Admin/PromotionTest.php`

The dates come from the approved screens: 15 January to 30 June, reminders on 24 June, 1, 5
and 7 July, listings down on 8 July.

## `tests/Feature/Concurrency/PromotionRaceTest.php`

`change` must wait and `reminder` must not: see the lock in `PromotionDeliveryService`.
