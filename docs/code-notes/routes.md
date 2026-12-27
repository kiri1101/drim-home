# Notes: routes

## `routes/api.php`

`/media/{medium}/preview` has its own limit, `throttle:own-media`: a page of
thumbnails would use up the ordinary 60 requests a minute.

**`Route::prefix('auth')->group(function () {`**

Auth routes (public, rate-limited). Login and register carry their own
named limiters rather than the old shared throttle:10,1 — credential
stuffing and bulk signup are different threats with different budgets
(audit SEC-12). Login layers a per-account failed-attempt counter on top,
inside AuthService, so distributed attacks on one account are also capped.

**`Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:regis…`**

Renter signup. The `role` field is gone — agents use their own route, so
the endpoint decides the role rather than the payload (audit #25).

**`Route::post('/password/forgot', [PasswordController::class, 'forgot'])->middleware('throt…`**

Public password recovery. Its own limiter rather than throttle:sensitive,
because the threat here is mail-bombing an address someone else owns —
that needs a per-email budget, not only a per-IP one.

**`Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])`**

Public because it is opened from an inbox, where no bearer token exists.
The temporary signature is the credential; it is validated in the
controller rather than by `signed` middleware so failures can redirect
to the SPA instead of showing a mail client a raw 403.

`throttle:emailed-link` replaces `throttle:10,1`, which gave five public routes
one shared counter per IP address (#288).

**`Route::get('/email/change/confirm/{id}/{hash}', [EmailChangeController::class, 'confirm'])`**

Same reasoning: opened from an inbox, signature is the credential.

**`Route::post('/payments/webhook', [PaymentWebhookController::class, 'handle'])`**

CinetPay payment notification webhook (public — signature verified inside)

**`Route::middleware('throttle:public')->group(function () {`**

Public reads. Unthrottled until Phase C1, although each one is an
anonymous query a scraper can repeat. `public` limits per device under a
per-IP ceiling (AppServiceProvider::visitorLimits()).

**`Route::get('/plans', [PlanController::class, 'index']);`**

Public pricing: plans on sale and their enforced entitlements (#132)

**`Route::get('/listings/map', [ListingController::class, 'map']);`**

Public listings (browse, search & map)

**`Route::get('/agents/{user}', [PublicAgentController::class, 'show']);`**

Public: Agent profile, their live listings, reviews & trust scores

**`Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->prefix('auth')->group(func…`**

Authenticated but reachable with an unconfirmed email address. Everything
here is either account identity (who am I), account exit (log out), or the
means to finish confirming — locking a user out of these would leave an
unverified account with no way forward and no way back.

**`Route::post('/email/change', [EmailChangeController::class, 'request'])`**

Unverified-accessible on purpose: someone who mistyped their address at
registration can never confirm it, so this is their only way out.

**`Route::post('/password/set', [PasswordController::class, 'set'])`**

Social accounts have no password, which blocks them from re-authenticating
for an email change. This is how they get one.

**`Route::middleware(['auth:sanctum', 'active', 'throttle:api', 'verified.email', 'agreements'])->group(fu…`**

Auth routes (authenticated). `throttle:api` is the baseline per-user cap;
sensitive writes layer a tighter `throttle:sensitive` on top. `verified.email`
gates the platform itself: an account is inert until its address is confirmed. `agreements` then asks for the
current texts, see `EnsureAgreements.php` in `app-http.md`.

**`Route::get('/profile', [ProfileController::class, 'show']);`**

Profile (self-management — every user has a profile)

**`Route::middleware('role:agent')->group(function () {`**

Agent properties & listings (role: agent)

**`Route::post('/listings/{listing}/publish', [ListingController::class, 'publish'])`**

The one agent action that reaches renters, so the one that needs
clearance (audit #25). Everything else in this group — properties,
draft listings, media — stays open to any agent, so a new signup can
build their inventory while their identity sits in the review queue.

**`Route::post('/listings/{listing}/conclude', [ListingController::class, 'conclude']);`**

Rented or sold: bookkeeping on the agent's own listing, so it is
not behind agent.approved like publishing is (#53).

**`Route::get('/saved-listings', [SavedListingController::class, 'index']);`**

Saved listings (any authenticated user)

**`Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:sensiti…`**

Reports (Phase 9.3) — user-facing submission, admin endpoints below.

**`Route::prefix('subscriptions')->group(function () {`**

Subscription state + payment initiation (Phase 11.4 + 11.5)

**`Route::prefix('notifications')->group(function () {`**

In-app notifications (Phase 10.2)

**`Route::prefix('push-subscriptions')->group(function () {`**

Web push device registration (#115). Inside `verified.email` with the
rest of the authenticated surface: an unconfirmed account should not be
accumulating notification endpoints.

**`Route::prefix('admin/metrics')->middleware('role:admin')->group(function () {`**

Admin: dashboard metrics (Phase 12.3)

**`Route::prefix('admin/audit-logs')->middleware('role:superadmin')->group(function () {`**

Admin: audit trail (Phase 12.1)

**`Route::prefix('admin/audit-logs')->middleware('role:superadmin')->group(function () {`**

Superadmin only — separation of duties. The trail records what
administrators do, so administrators must not be its audience; an audit
log reviewed by the people it watches is a formality. The owner is the
only reader, and their own actions are recorded in it too, because a
trail with a hole where the most privileged account sits is not
defensible evidence.

**`Route::prefix('admin/users')->middleware('role:admin')->group(function () {`**

Admin: user management & moderation (Phase 12.2)

**`Route::prefix('admin/agents')->middleware('role:admin')->group(function () {`**

Admin: agent publishing rights — withdrawn and restored independently of
identity verification, so a verified agent can be stopped while a case is
investigated without pretending their ID is invalid.

**`Route::prefix('admin/campaigns')->middleware('role:admin')->group(function () {`**

Admin: trial-grant config — campaigns (edit-only) + manual grants (Phase 12.4)

**`Route::prefix('admin/notification-types')->middleware('role:admin')->group(function () {`**

Admin: notification type registry (Phase 12.5)

**`Route::prefix('admin/plans')->middleware('role:admin')->group(function () {`**

Admin: plan entitlements — edit what each tier allows (#101)

**`Route::patch('/{plan}/features/{feature:slug}', [AdminPlanController::class, 'updateFeatu…`**

withoutScopedBindings: a nested parameter with a custom key is
scoped to its parent by default, which would resolve {feature}
through $plan->features() and 404 on any feature the plan does not
already carry — exactly the case this endpoint needs to support.

**`Route::prefix('admin/settings')->middleware('role:admin')->group(function () {`**

Admin: platform settings — slim DB override store (Phase 12.6)

**`Route::prefix('admin/visits')->middleware('role:admin')->group(function () {`**

Admin: Visit dispute resolution (Phase 9.2)

**`Route::prefix('admin/reports')->middleware('role:admin')->group(function () {`**

Admin: Report triage (Phase 9.3)

## `routes/console.php`

**`Schedule::useCache(config('cache.limiter'));`**

The overlap locks live on the store that never evicts (#231). The cache's
Redis instance evicts under memory pressure, so a lock held there can vanish
mid-run and let a second copy of a command start. The limiter's instance
never evicts (#201), and deploy check 9 refuses to pass until it doesn't.

**`Schedule::command('subscriptions:check-expiring')->dailyAt('09:00')->withoutOverlapping();`**

Daily 09:00 UTC — fire SubscriptionExpiring events for paid renter subscriptions
ending in the next 3 days.

**`Schedule::command('plans:remind-ending')->dailyAt(config('subscription.reminder_time'))->withoutOverlapping();`**

Daily 09:00 UTC by default, after the nightly check. An agent whose listings came down that night
is no longer covered, so they get no late reminder (#301).

**`Schedule::command('visits:process-confirmations')->dailyAt('02:00')->withoutOverlapping();`**

Daily 02:00 UTC — process overdue visit confirmations (no-show mechanic).
Low-traffic window so trust score recomputes don't compete with peak load.

**`Schedule::command('subscriptions:expire-lapsed')->dailyAt('03:00')->withoutOverlapping();`**

Daily 03:00 UTC — close the subscription lifecycle: ACTIVE rows past ends_at
become EXPIRED (audit #51). Bookkeeping only; entitlement is time-based and
unaffected. Runs before the quota sweep so anything reading status downstream
sees honest state.

**`Schedule::command('listings:enforce-quota')->dailyAt(config('subscription.sweep_time'))->withoutOverlapping();`**

Daily 04:00 UTC by default — return over-limit agents' extra listings to draft (#101, #301).
Its own slot rather than alongside the 02:00 job: this one reads plan state and
writes listings, and there is no reason to contend with trust-score recomputes.
Ahead of the 09:00 expiry reminder so an agent is never warned about listings
that came down hours earlier.

## `routes/console.php`: `data:erase-expired`

Once a day, at night (`RETENTION_TIME`). It does nothing until `RETENTION_ENABLED=true`.
