# Notes: app/console

## `app/Console/Commands/BuildDemoPhotos.php`

**`BuildDemoPhotos`**

Builds the demo photo pool's variants on the derivatives disk (Phase C1).

The originals are committed (`database/seeders/demo-photos/`); the variants
never are. They are built here by the production pipeline, so demo pages
show exactly what an upload would produce. `demo:seed` runs this; CI caches
the result, keyed on the originals.

## `app/Console/Commands/CheckExpiringSubscriptions.php`

Renters only since #301. Agents get the reminders of `plans:remind-ending`, which also
covers promotions and offers.

**`private const SCAN_CHUNK_SIZE = 200;`**

Rows read per scan iteration. Bounds peak memory on a wide window.

**`UserSubscription::query()`**

Chunked rather than ->get() (audit MED-3). user_subscriptions is a
core growing table and the window widens with --days, so a single
read is unbounded in principle. Unlike the overdue-visit scan these
rows stay in the result set — chunkById is still the right choice,
since an id cursor is stable regardless.

`user` is eager-loaded per chunk: the listener notifies each
subscription's user, which was otherwise one query per row (#230).

## `app/Console/Commands/DesignateSuperAdmin.php`

**`DesignateSuperAdmin`**

The only way to grant the superadmin role.

Deliberately a console command and not an endpoint: holding it should require
shell access to the server, which is a different credential from an admin
login. See {@see UserModerationService} for the API-side
refusal.

**`$existing = User::query()`**

The model is a single owner. Nothing in the schema enforces that — a
unique constraint on a pivot row for one specific role is not
expressible — so this is where it is upheld, and it warns rather than
refuses because a deliberate handover has to be possible.

## `app/Console/Commands/ExpireLapsedSubscriptions.php`

**`#[Signature('subscriptions:expire-lapsed')]`**

Close the subscription lifecycle (audit #51 / QUAL-11).

`SubscriptionStatus` shipped with four cases and only `ACTIVE` was ever
written, so a subscription that ended last month still described itself as
active. Entitlement was never affected — every resolver already requires
`ends_at > now` — but the column lied to anyone reading it directly, including
the admin metrics and any future client.

**This is a bookkeeping sweep, not an entitlement one.** It must not change who
can do what, and a test pins exactly that: the grace window is resolved purely
on `ends_at`, never on `status`, so flipping a row leaves a user's grace period
untouched. If that ever stops being true, this command would silently end
everyone's grace early.

**`$expired = UserSubscription::query()`**

One UPDATE rather than a chunked loop. There is nothing to compute per
row and no side effect to fire — no notification, no event — so reading
the rows into PHP only to write them straight back would be pure cost.
`CANCELLED` rows are excluded by the status filter: cancellation is a
deliberate act with its own timestamp, and rewriting it as the blander
"expired" would destroy that distinction.

## `app/Console/Commands/GenerateVapidKeys.php`

**`#[Signature('webpush:vapid')]`**

Mint a VAPID keypair for this environment.

Prints rather than writes. `.env` is not tracked and differs per environment,
and a command that edits it silently is a command that overwrites a working
key on a second run — which would disconnect every existing subscriber with
no error and no way to tell what happened.

## `app/Console/Commands/SeedDemoContent.php`

**`SeedDemoContent`**

Seeds the demo catalogue at a chosen size.

Volume is an option rather than a constant because the point of this data is
to make query plans measurable: 5,000 is the realistic launch catalogue, and
re-running at 50,000 is how the plan-shape assertion gets checked against a
volume where PostgreSQL may legitimately choose differently.

**`handle()`**

Refuse production and a malformed count before anything is written.

The count is validated rather than cast: `(int) 'abc'` and `(int) '-5'`
would quietly seed the agents and no listings, and report success.

**`$catalogue->batch(fn () => $seeder->run());`**

One cache bump for the whole catalogue, not one per row (Phase C1).

**`$this->call('demo:photos');`**

The pooled photos need their variants; existing ones are kept.

## `app/Console/Commands/UpdateGeoIpDatabase.php`

**`$response = Http::withOptions(['sink' => $tarballPath])`**

MaxMind's permalink endpoint accepts the license key as a query
parameter; account_id is only used by the geoipupdate binary for
request tracking, not by this download endpoint.

**`$phar = new PharData($tarballPath);`**

PharData wants a .tar (or .tar.gz) — extract the archive in place,
then walk its contents to find the .mmdb file inside the dated subdir.

**`if (PHP_OS_FAMILY === 'Windows' && file_exists($finalPath)) {`**

Atomic swap: rename is atomic on the same filesystem on Linux/macOS.
On Windows, rename over an existing file fails — unlink first.

**`$entries = @scandir($directory) ?: [];`**

scandir-based recursion. RecursiveDirectoryIterator can hold file handles
on Windows that prevent rmdir from succeeding inside the same process.

## `app/Console/Commands/VerifyProductionSafety.php`

**`VerifyProductionSafety`**

Deployment guard: asserts that nothing which is safe only in development has
followed the code into production — dev packages, debug output, placeholder
credentials from `.env.example`, or developer origins on the CORS allow-list —
that the last migration run did not leave the schema damaged, that files go to
the right buckets (#300), that people agree to final texts (#302), and that PHP itself has the critical security fixes (#248).

Run as part of the deploy pipeline: `php artisan app:verify-production-safety`
Returns exit code 1 if any check fails — blocks deployment.

**`private const PLACEHOLDER_REVERB_SECRET = 'drim-home-secret';`**

The Reverb secret committed to .env.example — valid for local use only.

**`if (class_exists(Scramble::class)) {`**

Check 1: Scramble must not be installed in production

**`if (config('app.debug')) {`**

Check 2: APP_DEBUG must be false

**`if (! app()->environment('production')) {`**

Check 3: APP_ENV should be production

**`if ($this->reverbSecretIsUnsafe()) {`**

Check 4: the Reverb secret must not be the value shipped in .env.example

**`$unsafeOrigins = $this->unsafeCorsOrigins();`**

Check 5: no developer origins on the credentialed CORS allow-list

**`$frontendUrlProblem = $this->frontendUrlProblem();`**

Check 6: FRONTEND_URL must be exactly one absolute origin

**`$invalidIndexes = $this->invalidIndexes();`**

Check 7: no index left behind invalid by a failed concurrent build

**`$pooledMedia = $this->pooledMediaCount();`**

Check 8: no demo media, whose rows share stock-photo files (Phase C1)

**`$limiterProblem = $this->limiterProblem();`**

Check 9: the rate limiter never shares the evicting cache (#201)

**`if ($this->storeDriver((string) config('cache.default')) === 'redis'`**

The cache's instance, by contrast, needs a cap, or distinct searches grow it without bound.

**`$phpProblem = $php->problem();`**

Check 10: PHP has the critical security fixes, which only an upgrade brings (#248)

**`reverbSecretIsUnsafe()`**

The Reverb secret signs broadcast auth responses. `.env.example` ships a
placeholder so local development works out of the box; deployed verbatim
that placeholder is a publicly-known signing key (audit SEC-16).

**`frontendUrlProblem()`**

Why this is a deploy-blocking check and not a style preference.

Six call sites read `FRONTEND_URL`. `config/cors.php` splits it on commas;
the other five concatenate it as a string — the email-verification and
email-change redirects, the password-reset link, the OAuth callback URIs,
and the payment open-redirect allow-host. So a comma-separated value passes
the single check a human would exercise in a browser (CORS) while producing
malformed URLs everywhere else, including a reset link that leaves by email
and a `parse_url` host that can never match a legitimate return URL.

A path component is rejected for the same reason: every caller appends its
own (`/auth/reset-password`, `/subscriptions`), so a base path would be
silently dropped by some and doubled by none.

- Returns the problem, phrased to follow "FRONTEND_URL", or null when valid

**`unsafeCorsOrigins()`**

Origins that must never reach a credentialed production CORS allow-list:
a wildcard, or anything resolving to a developer machine (audit SEC-15).

**`invalidIndexes()`**

Indexes PostgreSQL has marked invalid.

`CREATE INDEX CONCURRENTLY` does not clean up after itself: a build that
fails — a duplicate row, a cancelled session, a disk hiccup — leaves the
index in place with `indisvalid = false`. It is the worst of both states,
never used to answer a query but still updated on every insert. Worse, it
remains visible to `CREATE INDEX ... IF NOT EXISTS`, so re-running the
migration reports success and builds nothing.

Every index migration in this project is concurrent by standing rule
(#90), so this is the failure mode to watch for after any deploy that
migrated.

- Returns the invalid index names, or null if the database could not be reached

**`pooledMediaCount()`**

Media rows pointing at the demo photo pool, or null when the database is
not reachable.

**`limiterProblem()`**

Why the rate limiter is checked at all (#201).

Production caps the cache's Redis instance with an eviction policy, or
catalogue entries fill it. Eviction applies to the whole instance, not
per database, so counters kept beside the cache would be evicted too,
and anyone flooding the cache with distinct searches could reset their
own limits. Returns why the limiter is unsafe, or null.

**`limiterStore()`**

The store the framework's RateLimiter is built on: `cache.limiter`, else the default store.

**`redisEndpoint()`**

host:port of a Redis connection, from its URL when it has one; "localhost" is the loopback address.

**`redisSetting()`**

One setting from a Redis instance (CONFIG GET), or null when the instance
cannot be reached or refuses the command (some managed services do).

## `app/Console/Commands/ResetTwoFactor.php`

For a superadmin who lost both the phone and the recovery codes. The audit line has no actor, which means it was run on the server.

## `app/Console/Commands/SettleWaitingPhotoFiles.php`

Runs hourly. It sends a new job for each photo still waiting after
`media.jobs.stale_after_minutes`, which is longer than a job's own retries. The
warning it logs means photos of hidden listings may still be public.

## `VerifyProductionSafety`: the queue

`sync` runs jobs inside the request: people wait for R2, and nothing is retried
(#303). The check only accepts drivers that hand jobs to a worker, and only with
`after_commit` on: a fast worker could otherwise look for a photo that isn't
saved yet, and the job would be dropped without an error.

## `app/Console/Commands/RemindEndingPlans.php`

Runs daily at 09:00 UTC. The rules are in `PlanEndReminderService`.

## `app/Console/Commands/GivePromotions.php`

Hourly. Starts planned promotions and adds agents who joined since the last run.

## `app/Console/Commands/EraseExpiredData.php`

`--dry-run` counts even while the task is switched off, because that is when somebody needs
the numbers. The command fails when one record could not be erased, so that the scheduler
shows it. The log line holds counts only, never a name or a file.

## `VerifyProductionSafety`: expired data

Production fails while the task is off or a period is below one day: the periods promised to
people would not be kept.
