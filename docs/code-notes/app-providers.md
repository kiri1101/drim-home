# Notes: app/providers

## `app/Providers/AppServiceProvider.php`

**`register()`**

Register any application services.

**`$this->app->singleton(CatalogueCache::class);`**

One instance per request: CatalogueCache::batch() holds its state.

**`$this->app->scoped(NotificationTypeRegistry::class);`**

The image engine is a configuration choice, not a code one. Binding the
interface here is what lets `media.driver` move between GD, Imagick and
a future libvips driver without a caller changing.

Singleton because a queue worker grinding through a backlog would
otherwise rebuild the manager for every derivative of every image.

**`$this->app->scoped(NotificationTypeRegistry::class);`**

Scoped, not singleton. The registry is admin-editable, and a singleton
on a long-lived queue worker would keep serving the state it saw when
the worker booted — an admin enabling push would take effect on the
next deploy rather than the next job.

**`$this->app->bind(WebPush::class, fn (): WebPush => new WebPush(`**

One WebPush client, configured from the VAPID keypair. Bound here so
the channel can be handed a test double, and so an environment with no
keys still resolves — the channel checks configuration itself and
degrades to sending nothing rather than throwing.

**`new GuzzleClient(['timeout' => (int) config('webpush.timeout')]),`**

v11 takes a PSR-18 client here, not a timeout — per its own
docblock, "configure timeouts/proxies/redirects directly on this
client instance". Passing an int silently type-errors at
construction, which surfaces only when something first tries to
push.

**`boot()`**

Bootstrap any application services.

**`configureRateLimiting()`**

Named rate limiters applied in routes/api.php.

- `api`: baseline for the authenticated group, keyed per user (falls back
  to IP for the rare unauthenticated edge so the key is never null).
- `sensitive`: tight cap on deliberate, low-frequency writes (identity
  verification + report submission) to blunt spam/abuse.
- `webhook`: per-IP cap on the public CinetPay callback — high enough for
  legitimate gateway retries, low enough to blunt flooding. Signature
  verification still happens inside the handler.
- `login` / `register`: split out of the old shared `throttle:10,1` on the
  auth group (audit SEC-12). See the notes on each below.

**`RateLimiter::for('public', fn (Request $request): array => $this->visitorLimits($request,…`**

Every unauthenticated read: reference data, plans, listings, agents (Phase C1).

**`RateLimiter::for('login', fn (Request $request): array => [`**

The account limiters count per visitor (the device the Nuxt server
vouches for, else the address), under a per-IP ceiling (#224), as the
api and public limiters do: on mobile data thousands of phones share one
address, and strangers on it must not use up each other's budget.

Sign-in, all of which must pass:
 - per (email + visitor): the tight one. No human makes 5 attempts a
   minute on one account from one device.
 - per visitor: caps one device spraying many accounts, which the first
   limit would otherwise miss (each email gets its own bucket).
 - the per-IP ceiling: stops a client that drops cookies, which gets a
   fresh device, and a fresh budget, on every request.

None of them sees a distributed attack on ONE account, since every request
lands in a different bucket. The per-account failed-login counter in
AuthService::login covers that case.

**`RateLimiter::for('register', fn (Request $request): array => [`**

Registration is a once-per-user action: 5 a minute per device leaves room
for a retried form without permitting bulk account creation.

**`RateLimiter::for('password-reset', fn (Request $request): array => [`**

Password recovery, like sign-in. The per-email budget stays independent
of the device: it caps how often a stranger can send mail to somebody
else's inbox through this endpoint, from however many devices.

**`RateLimiter::for('emailed-link', fn (Request $request): array => [`**

Email confirmation, and confirming or cancelling an address change (#288).
Counted per account in the link and per visitor. The links open straight from
an inbox, so there is no device id and the visitor is the IP address: counting
by address alone let strangers on one mobile address block each other. The
visitor stays in the key so that nobody can use up another person's budget by
calling the route with their account id.

**`RateLimiter::for('social', fn (Request $request): array => [`**

Both social sign-in routes, per device (#288).

**`accountCeiling()`**

The per-IP ceiling over sign-in, sign-up, password recovery (#224), emailed
links and social sign-in (#288).

Each limiter counts its own ceiling, because Laravel prefixes every limit's
key with its limiter's name.

**`accountEmail()`**

The address a budget is keyed on, in the form User stores it (#225), so
"Aicha@Mail.com" and "aicha@mail.com" share one budget. The throttle runs
before the form request normalises the input.

**`visitorLimits()`**

One visitor's budget, under the per-IP ceiling (Phase C1, spec §1).

A whole LAN, or thousands of phones behind a carrier-grade NAT, can share
one public IP, so a guest is limited per device rather than per address.
The ceiling still stops a client that drops cookies, which would
otherwise get a fresh device id, and a fresh budget, on every request.

ThrottleRequests stamps the X-RateLimit-* headers of whichever limit has
the fewest attempts remaining, so they describe the visitor's own budget
until the ceiling is the closer one.

**`visitorKey()`**

Who the visitor is, for rate limiting: the signed-in user, else the
device the Nuxt server vouches for, else the address.

X-Device-Id is believed only from a trusted proxy (TRUSTED_PROXIES), and
only as a UUID. Anything else falls back to the address, so a caller can
mint budgets neither by inventing ids nor by sending garbage.

**`assertVerificationPepperConfigured()`**

Fail fast outside local/testing if VERIFICATION_HASH_PEPPER is empty.
The pepper is the only thing standing between a leaked DB and brute-forced
national ID numbers, so a missing value in non-dev environments is fatal.

**`assertGeoIpConfigured()`**

Fail fast outside local/testing if MaxMind credentials are missing.
The GeoIP database is downloaded with these creds and provides the IP-fallback
branch of country inference at registration; without it, only phone-based
inference works. The local .mmdb file is allowed to be absent — it's seeded
post-deploy via `php artisan geoip:update`.

**`configureApiDocs()`**

Configure Scramble API documentation access.

Security layers:
1. require-dev only — absent from production via `composer install --no-dev`
2. Routes suppressed in production — even if package leaks, no endpoints registered
3. Gate: local/testing = open, test/staging VPS = admin only, production = denied
4. Middleware in config/scramble.php: RestrictedDocsAccess enforces the gate

**`closeApiDocsInProduction()`**

Layer 2: suppress default routes in production. It is called from `register()`
because Scramble queues its routes in its own `boot()`, and package providers
boot before ours. Called from our `boot()`, it came too late and did nothing (#269).

**`Scramble::afterOpenApiGenerated(function (OpenApi $openApi) {`**

Add Sanctum bearer token as the default security scheme

**`Gate::define('viewApiDocs', function ($user = null) {`**

Layer 3: gate — local/testing = open, non-local = admin only

**`return $user?->hasRole('admin') ?? false;`**

test VPS / staging: only authenticated admins

## `app/Providers/QueryMonitoringServiceProvider.php`

**`QueryMonitoringServiceProvider`**

Slow-query tracking (#229): forbids lazy loading, and feeds every query and
every command and job boundary to {@see QueryMonitor}.

Its own provider rather than more of AppServiceProvider, which already
carries the rate limiters, the API docs and the boot-time assertions.

**`register()`**

Register any application services.

**`boot()`**

Bootstrap any application services.

**`configureLazyLoading()`**

A lazy load throws everywhere but production, so the suite fails on a
new N+1 before it ships. In production it is logged instead: a page that
runs a few extra queries is better than one that breaks.

The handler is passed in every environment, null outside production.
It is static, so a handler set by an earlier boot (a test playing
production) would otherwise outlive the application that set it.

**`trackOrigins()`**

Tells the monitor which command or job is running, so each entry names
its origin. The route needs no hook: the monitor asks the router.

**`Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => $this->mon…`**

The Queue facade documents no hook for a job that throws; its event is listened to directly.

**`monitor()`**

Resolved per event, never captured at boot: the instance is scoped, and
a captured one would outlive the job or request it belongs to.

## `app/Providers/AppServiceProvider.php`: resource models for the API docs

**`documentedResourceModels()`**

Scramble finds a resource's model from an `@mixin` comment. Comments aren't allowed in code, so this method gives it the same list in PHP: every `XResource` maps to `App\Models\X`, plus the eight that don't follow the name. It fills a public static property that Scramble doesn't document, so check it when upgrading Scramble. It runs only where Scramble is installed, and never in production.

## `app/Providers/AppServiceProvider.php`: `two-factor` limiter

Counts per account, not per session: a new sign-in would otherwise give new tries. `viewApiDocs` still checks the role only. It has no token to check, and production has no docs page.

## `app/Providers/AppServiceProvider.php`: `promotion` and `campaign` in routes

Both are rows of `promotional_campaigns`. `{campaign}` finds automatic offers only and
`{promotion}` finds promotions only. Otherwise `PATCH /admin/campaigns/{id}` could move the
end of a promotion without moving the agents' grants.
