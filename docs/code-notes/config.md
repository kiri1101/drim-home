# Notes: config

## `config/auth.php`

**`'oauth_state_ttl' => (int) env('OAUTH_STATE_TTL_SECONDS', 600),`**

TTL (in seconds) for the signed OAuth state token returned by
/api/v1/auth/social/{provider}/redirect. The PKCE code_verifier is
embedded inside the state, so the value bounds how long a callback may
lag the redirect before being rejected as expired.

## `config/broadcasting.php`

**`'default' => env('BROADCAST_CONNECTION', 'null'),`**

Default Broadcaster

This option controls the default broadcaster that will be used by the
framework when an event needs to be broadcast. You may set this to
any of the connections defined in the "connections" array below.

Supported: "reverb", "pusher", "ably", "redis", "log", "null"

## `config/cache.php`

**`'limiter' => env('CACHE_LIMITER_STORE', 'limiter'),`**

Rate Limiter Store

Where the rate limiter keeps its counters (#201). Never the cache's
store: production caps the cache's Redis instance with an eviction
policy, and eviction applies per instance, so anyone flooding the
cache with distinct searches could push their own counters out and
reset their limits. The `limiter` store has its own Redis connection,
which production points at a second instance that never evicts;
`app:verify-production-safety` refuses anything else.

**`'stores' => [`**

Cache Stores

Here you may define all of the cache "stores" for your application as
well as their drivers. You may even define multiple stores for the
same cache driver to group types of items stored in your caches.

Supported drivers: "array", "database", "file", "memcached",
                   "redis", "dynamodb", "octane",
                   "failover", "null"

**`'limiter' => [`**

The rate limiter's counters only (see `limiter` above).

**`'serializable_classes' => false,`**

Serializable Classes

This value determines the classes that can be unserialized from cache
storage. By default, no PHP classes will be unserialized from your
cache to prevent gadget chain attacks if your APP_KEY is leaked.

## `config/catalogue.php`

**`return [`**

Public catalogue cache

How long the public catalogue stays in the cache (App\Services\Listing\
CatalogueCache). Writes empty it at once through version keys, so a
lifetime only bounds what nothing invalidates: an agent's name, avatar and
trust score inside listing payloads (Phase C1, spec §2).

Zero turns caching off, which helps when debugging.

**`'ttl' => (int) env('CATALOGUE_CACHE_TTL', 60),`**

The feed, the map, single listings and the location tree (its counts move with every listing).

**`'reference_ttl' => (int) env('CATALOGUE_REFERENCE_CACHE_TTL', 3600),`**

Property types and amenities.

**`'max_page' => 5,`**

Deeper feed pages are rare; leaving them out bounds how many entries one search can create.

## `config/cors.php`

**`'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'],`**

Audit SEC-15 (#27): bounded rather than ['*']. php-cors reflects the
requested verb back when this is a wildcard, so a wildcard advertises
methods the API never serves. This is every verb in routes/api.php.

**`'allowed_origins' => array_values(array_filter(array_map(`**

Driven entirely by env so developer origins cannot ship to production —
they used to be hardcoded here. Comma-separated; falls back to
FRONTEND_URL, which production must set anyway (OAuth redirects and the
payment open-redirect defense both read it).

`app:verify-production-safety` fails the deploy if a loopback origin or
a wildcard survives into this list.

**`'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With', 'X-X…`**

Audit SEC-15 (#27): the set the SPA actually sends. Authorization carries
the Sanctum bearer token and application/json is not a CORS-safelisted
Content-Type, so both are required for any authenticated cross-origin
request. X-XSRF-TOKEN serves the stateful `sanctum/csrf-cookie` path.

Adding a custom request header on the frontend means adding it here too,
otherwise the browser blocks the request at preflight.

**`'supports_credentials' => true,`**

Kept on: `sanctum/csrf-cookie` is in `paths`, so the stateful SPA path
needs it. Safe because `allowed_origins` is an explicit allow-list with
no patterns — the dangerous combination is credentials plus a reflected
arbitrary origin, which cannot occur here.

## `config/filesystems.php`

**`'throw' => true,`**

Local disks raise an error when a save or a delete fails, like the R2 ones.
Otherwise moving a photo on a full disk would delete it and report success.

**`$r2 = static fn (string $bucket): array => [`**

Three buckets with three keys: `r2_public`, `r2_private`, `r2_identity`. R2 has
no permissions per file, so each bucket is all public or all private.

- `throw`: a failed save raises an error. Laravel's default hides it, and the
  row would point at a file that doesn't exist.
- `options.CacheControl`: how long copies of a public photo live. Cloudflare
  keeps one for 10 minutes, so a hidden listing's photos stop answering soon
  after. A browser keeps its own copy for a day.

## `config/chat.php`

**`'disk' => env('CHAT_DISK', 'local'),`**

Attachments are private. `MessageController::download()` checks that the reader
takes part in the conversation, then sends the file.

## `config/database.php`

**`'limiter' => [`**

The rate limiter's counters (#201). Locally and in CI this is the
same server as the cache, in its own database. Production points it
at a second Redis instance that never evicts (maxmemory-policy
noeviction): eviction applies per instance, never per database.

## `config/geoip.php`

**`'account_id' => env('MAXMIND_ACCOUNT_ID'),`**

MaxMind account credentials. The dev key is generated at
https://www.maxmind.com/en/accounts/.../license-key — one key per
environment, named `drim-home-{env}`. Required outside local/testing.

**`'edition_id' => env('MAXMIND_GEOIP_EDITION_ID', 'GeoLite2-Country'),`**

Edition of the GeoLite2 database. Country precision is sufficient for
CEMAC bloc geo-fencing — we don't need lat/lon or city-level data.

**`'database_path' => env(`**

Path to the locally-stored .mmdb file. Lives in private storage so it's
never publicly accessible. Refreshed weekly via `php artisan geoip:update`.

**`'download_url' => env('MAXMIND_DOWNLOAD_URL', 'https://download.maxmind.com/app/geoip_dow…`**

Permalink endpoint MaxMind exposes for license-key-authenticated
downloads. Fetched via HTTP Basic auth (account_id:license_key).

## `config/logging.php`

**`'channels' => [`**

Log Channels

Here you may configure the log channels for your application. Laravel
utilizes the Monolog PHP logging library, which includes a variety
of powerful log handlers and formatters that you're free to use.

Available drivers: "single", "daily", "slack", "syslog",
                   "errorlog", "monolog", "custom", "stack"

**`'slow-queries' => [`**

Written by App\Services\Monitoring\QueryMonitor; thresholds in config/monitoring.php.

**`'days' => env('LOG_SLOW_QUERIES_DAYS', 14),`**

`days`, not the docs' `max_files`: the installed LogManager reads `days`.

## `config/media.php`

**`'jobs' => [`**

The jobs that handle photo files (#303). Each `*_backoff` list holds the seconds
before each retry; one more failure than its length ends the job. `tries` also
counts the times a job waited for another one on the same photo.

**`'driver' => env('MEDIA_IMAGE_DRIVER', 'gd'),`**

Image driver

`gd` is the default because it is the only engine present everywhere this
code runs: it ships with PHP, it is in the CI extension list, and this
build has WebP *and* AVIF support. Imagick is not installed locally or in
CI, so defaulting to it would produce a pipeline that runs in neither.

Switching to `imagick` (or a libvips driver later) is a config change, not
a rewrite — that is the whole point of going through Intervention.

**`'disks' => [`**

Disks

Originals are archival: they are re-encoded from when the ladder changes,
and they are never served. They live on a private disk because a
full-resolution file has no reason to be reachable by URL (#114).

Uploads are the untouched files. They hold the GPS position until they are
processed, so they wait on a private disk (#178, #182).

Derivatives are the only thing the public ever sees. In production they go to
`r2_public` and the two others to `r2_private` — see plan/media-pipeline.md.

**`'widths' => [400, 800, 1600],`**

Derivative ladder

Three widths, chosen against the feed rather than picked round numbers:
400 covers a two-column phone tile at 2x, 800 covers a desktop feed column
at 2x, and 1600 covers the listing-detail hero. A fourth size would cost
storage and encode time for a breakpoint nothing requests.

Images are only ever scaled *down*. Upscaling a small original produces a
larger file that looks worse, which is the opposite of the point.

**`'formats' => ['webp', 'jpg'],`**

WebP first, JPEG as the fallback for anything that cannot take it.
AVIF is available in this GD build but deliberately not enabled yet: it
encodes far slower, and the saving over WebP does not pay for that on a
queue that has to keep up with bulk uploads.

**`'max_source_pixels' => (int) env('MEDIA_MAX_SOURCE_PIXELS', 50_000_000),`**

Decompression guard

A JPEG that is small on disk can be enormous once decoded — a "pixel
bomb". GD allocates roughly 4 bytes per pixel, so 100 megapixels is about
400MB of memory for one image, on a queue worker that may be running
several. Dimensions are checked before decoding and the file is rejected.

**`'min_photos_to_publish' => (int) env('MEDIA_MIN_PHOTOS_TO_PUBLISH', 3),`**

Minimum photos to publish (#131, decision D5)

In the weighted feed a listing with no photos is an empty tile, and a
rental decision needs more than one room. Counts every image on the
listing and its property, processed or not; video doesn't count.

A product rule, not a quality one, so `gates.enabled` below does not turn
it off. Admin-tunable at runtime as a platform setting under this key.

**`'gates' => [`**

Publish gates

Quality checks enforced when a listing is published, judged on signals the
pipeline computed earlier. All deterministic — no model, no API.

**`'min_long_edge' => (int) env('MEDIA_GATE_MIN_LONG_EDGE', 800),`**

Long edge in pixels. 800 matches the middle ladder rung: below it, the
feed is serving an upscale, which looks worse than serving nothing.

**`'min_sharpness' => (float) env('MEDIA_GATE_MIN_SHARPNESS', 12.0),`**

Variance-of-Laplacian floor. Deliberately low.

Interiors in Douala are often dim, and a sharpness heuristic that
rejects dim rooms rejects honest listings. A false positive costs an
agent their listing; a false negative costs one soft photo. The
threshold catches "clearly unusable", never "not studio quality" —
tune it against `media.sharpness` on real uploads before raising it.

**`'duplicate_distance' => (int) env('MEDIA_GATE_DUPLICATE_DISTANCE', 6),`**

Maximum Hamming distance between two 64-bit hashes still counted as the
same image. 6 of 64 tolerates rescaling and recompression while leaving
genuinely different views of one room comfortably clear.

## `config/monitoring.php`

**`return [`**

Query monitoring (#229)

What the `slow-queries` log channel records, in milliseconds. A single
query over `slow_query_ms` is logged on its own. A request, command or job
whose queries add up past `query_budget_ms` is logged once, with how many
queries it took to get there.

250 ms for one query is slow for anything a user waits on. A second of
database time per request is where a page starts to feel broken on a
mobile connection that already spent its own second getting there.

## `config/payment.php`

**`'default' => env('PAYMENT_PROVIDER', 'cinetpay'),`**

Active provider

Which driver handles a charge when the routing layer does not name one.

Routing already exists and predates this: `payment_gateways`, the
`country_currency_gateway` pivot and PaymentGatewayResolver pick a gateway
per (country, currency). This value is the fallback for when that lookup
yields a code with no driver behind it, and the switch for moving the whole
platform between providers without touching the pivot.

**`'timeout' => (int) env('PAYMENT_TIMEOUT', 20),`**

Fail fast. Every call here happens either inside a user's request (the
checkout redirect) or inside a queued webhook reconciliation, and a
provider having a bad day should not hold either open.

**`'mode' => env('PAYUNIT_MODE', 'test'),`**

`test` or `live`. The application token differs between the two, so
changing one without the other produces auth failures that look
exactly like bad credentials.

## `config/queue.php`

`after_commit` is on for every worker queue, so moving from `database` to `redis`
later can't start a job before its data is saved.

**`'database' => [`**

after_commit: hold every dispatch until the surrounding database
transaction commits. Several services here dispatch their domain events
inside DB::transaction(), so without this a worker can pick up a job
while the transaction that created its subject is still open — and read
a row that does not exist yet, or one about to be rolled back.

Set at the connection rather than per job: a safety property that has to
be remembered on every new class is one that will eventually be missed.

## `config/sanctum.php`

**`'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'drymh_'),`**

Audit SEC-14 (#26). Defaulted here rather than left to env: a hardening
measure that only works when someone remembers to set a variable is a
hardening measure that will be missing in production.

Safe to change. Sanctum hashes the prefixed string into the stored
digest and re-hashes whatever the client presents, so tokens minted
under a different prefix keep authenticating.

## `config/scramble.php`

**`'api_path' => 'api/v1',`**

Your API path. By default, all routes starting with this path will be added to the docs.
If you need to change this behavior, you can add your custom routes resolver using `Scramble::routes()`.

**`'ui' => [`**

Customize Stoplight Elements UI

**`'title' => 'DrymHome API',`**

Define the title of the documentation's website. App name is used when this config is `null`.

**`'theme' => 'light',`**

Define the theme of the documentation. Available options are `light`, `dark`, and `system`.

**`'hide_try_it' => false,`**

Hide the `Try It` feature. Enabled by default.

**`'hide_schemas' => false,`**

Hide the schemas in the Table of Contents. Enabled by default.

**`'logo' => '',`**

URL to an image that displays as a small square logo next to the title, above the table of contents.

**`'try_it_credentials_policy' => 'include',`**

Use to fetch the credential policy for the Try It feature. Options are: omit, include (default), and same-origin

**`'layout' => 'responsive',`**

There are three layouts for Elements:
- sidebar - (Elements default) Three-column design with a sidebar that can be resized.
- responsive - Like sidebar, except at small screen sizes it collapses the sidebar into a drawer that can be toggled open.
- stacked - Everything in a single column, making integrations with existing websites that have their own sidebar or other columns already.

**`! in_array(env('APP_ENV', 'production'), ['local', 'testing']) ? 'auth' : null,`**

On non-local/non-testing environments (test VPS, staging), require authentication
so the viewApiDocs gate can check the admin role

## `config/session.php`

**`'domain' => env('SESSION_DOMAIN'),`**

Session Cookie Domain

This value determines the domain and subdomains the session cookie is
available to. By default, the cookie will be available to the root
domain without subdomains. Typically, this shouldn't be changed.

**`'serialization' => 'json',`**

Session Serialization

This value controls the serialization strategy for session data, which
is JSON by default. Setting this to "php" allows the storage of PHP
objects in the session but can make an application vulnerable to
"gadget chain" serialization attacks if the APP_KEY is leaked.

Supported: "json", "php"

## `config/subscription.php`

**`'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),`**

Soft paywall grace window

Number of days after an active grant or paid subscription expires that
feature access is still permitted as if the plan were active. During
this window FeatureGateService::can()/limit() respond as before, but the
SubscriptionResource exposes `is_in_grace_period=true` so the frontend
can render an upgrade banner. Once the window closes the feature is
hard-locked.

**`'reminder_days'`, `'end_notice_days'`, `'sweep_time'`, `'reminder_time'`, `'timezone'`**

See `docs/environment.md`. The nightly check and the date in the emails read the same
`sweep_time`, so they can't disagree.

## `config/throttle.php`

**`return [`**

Rate limits

Requests per minute for the named limiters in AppServiceProvider. Guests
are counted per device (the X-Device-Id the Nuxt server sends), signed-in
users per account, and every request also per IP, against
`per_ip_per_minute`.

`public` is higher than `api` because one search page fans out into its
feed, its map and up to eight counts. The IP ceiling is a starting value:
how many people share one address on MTN or Orange data in Douala is
unknown until real traffic says so. CI raises every value, because all of
its browser tests come from one machine.

`account_per_ip_per_minute` is the ceiling over sign-in, sign-up and
password recovery (#224). Those count per device below it, so strangers on
one mobile address don't use up each other's budget; the ceiling stops a
client that drops cookies. Their per-email and per-device budgets are fixed
in AppServiceProvider.

`emailed_link_per_minute` counts per account in the link and per visitor, and
`social_per_minute` per device; both stay under the same ceiling (#288).

## `config/trust.php`

**`'no_show' => -4,`**

Phase 9.1 — penalty per registered no-show. Lighter than
disputes_lost because a single no-show is forgivable, but it
compounds quickly across repeat offenders.

## `config/trustedproxy.php`

**`return [`**

Trusted proxies

The addresses allowed to tell Laravel who the visitor is, through
X-Forwarded-For and X-Device-Id: the Nuxt server, and any reverse proxy in
front of Laravel. Comma-separated. Laravel's TrustProxies middleware reads
this key at request time.

Never "*": the API stays publicly reachable for payment webhooks, social
callbacks and the admin app, and trusting every caller would let anyone pick
the IP the rate limits and the guest country fence key on (Phase C1).

## `config/verification.php`

**`'hash_pepper' => env('VERIFICATION_HASH_PEPPER'),`**

Server-side pepper for HMAC-SHA256 of document numbers. A DB leak alone
is useless without env access. Never rotate without a rehash plan — the
hash is deterministic, so changing the pepper invalidates every existing
row's duplicate-detection lookup.

## `config/visits.php`

**`'max_schedule_days' => (int) env('VISIT_MAX_SCHEDULE_DAYS', 90),`**

Maximum booking window

Renters cannot schedule a visit further than this many days in the
future.

**`'max_concurrent_pending' => (int) env('VISIT_MAX_CONCURRENT_PENDING', 3),`**

Concurrent pending visits per renter

Cap on how many visits a single renter can have in PENDING or SCHEDULED
state at once. Replaces escrow's economic friction now that the platform
no longer holds funds. Trying to book past this returns 429
TOO_MANY_PENDING_VISITS.

**`'confirmation_grace_hours' => (int) env('VISIT_CONFIRMATION_GRACE_HOURS', 24),`**

No-show grace window

Hours past `scheduled_at` that a SCHEDULED visit can sit unresolved
before the platform treats it as a no-show. The scheduled command
`visits:process-confirmations` scans for such visits and (a) increments
`trust_scores.no_show_count` on whichever party did not confirm, then
(b) transitions the visit to EXPIRED. Tunable per environment if
launch metrics show users need more leeway.

## `config/webpush.php`

**`'vapid' => [`**

VAPID

Voluntary Application Server Identification. The keypair identifies this
server to every push service (FCM, Mozilla, Apple) — a browser subscribes
against the public key, and a push message is only accepted if it carries a
JWT signed with the matching private key.

Generate a pair with `php artisan webpush:vapid`.

⚠️ The keypair is per environment and effectively permanent. Rotating it
invalidates every existing subscription silently: browsers keep their old
endpoints, the push service rejects the new signature, and users simply
stop receiving notifications with nothing to indicate why. Treat it like a
signing secret, not a rotatable credential.

**`'subject' => env('VAPID_SUBJECT', 'mailto:support@drymhome.cm'),`**

Contact address for the push service operator, `mailto:` or an https
URL. Required by RFC 8292 — it is how they reach you before they start
rejecting your traffic, so a real inbox matters.

**`'ttl' => (int) env('WEBPUSH_TTL', 14400),`**

How long a push service should hold an undelivered message, in seconds.

Four hours rather than the spec's multi-day maximum: everything pushed here
is time-sensitive — a visit outcome, an expiring plan, a new-device login.
A notification about a plan that lapsed yesterday is noise, and noise is
what teaches people to disable notifications.

**`'urgency' => env('WEBPUSH_URGENCY', 'normal'),`**

Ask the push service to wake the device rather than batch the message.
Appropriate because nothing is pushed here that is not worth an
interruption; the registry decides what qualifies, not this setting.

**`'timeout' => (int) env('WEBPUSH_TIMEOUT', 10),`**

Fail fast. A push service that is slow is a push service that is having a
bad day, and this runs inside a queued job that other notifications are
waiting behind.

## `config/agreements.php`

A version that starts with `provisoire`, or is empty, marks a text that isn't final. `app:verify-production-safety` refuses it, and also refuses `AGREEMENTS_REQUIRED=false`.

## `config/retention.php`

The periods approved for #322 on 2026-12-27. `docs/environment.md` explains each one.
