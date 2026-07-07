# Performance Findings

<!-- AUDIT-STATUS: COMPLETE -->

Audit target: drim-home (Laravel 13, PHP 8.4, PostgreSQL, Sanctum, Reverb).
Scope: performance only, read-only. Findings appended incrementally as confirmed.
Severity: Critical=outage/corruption in normal use; High=guaranteed degradation at modest scale; Medium=grows with data; Low=hygiene.

---

## HIGH-1 — N+1 on `currency` + `country` in every listing list response

- Severity: High
- Location: `app/Http/Resources/V1/MarketActivityResource.php:21`; feeding queries `app/Services/Listing/ListingService.php:92` (search) and `app/Http/Controllers/Api/V1/Listing/ListingController.php:110` (myListings).
- Problem: `MarketActivityResource::toArray()` calls `$this->resource->loadMissing(['currency', 'country'])` per item. The list queries eager-load `property.*` and `user` but NOT `currency` / `country`. On a collection each resource item lazily fires 2 queries (`currencies`, `countries`), so a 15-row page = ~30 extra queries; a 100-row page = ~200. `GET /v1/listings` is the highest-traffic public endpoint (every guest browse + geo-fenced search).
- Scale assumption: market_activities grows with listings; every browse/search request pays 2×perPage extra round-trips regardless of table size.
- Fix (quick-win): add `currency` and `country` to the eager loads. In `ListingService::search()` line 92 change to `->with(['property.propertyType', 'property.location', 'property.amenities', 'property.media', 'user', 'currency', 'country'])`; add `'currency', 'country'` to `ListingController::myListings()` line 110 `with([...])`. Then the `loadMissing` in the resource becomes a no-op. (country/currency are also small reference tables — see caching finding.)
- Acceptance criteria: `GET /v1/listings?per_page=50` issues a constant number of queries independent of row count (verify with Telescope/`DB::listen` or a query-count test); no `select * from currencies where id = ?` / `countries` per row.

## HIGH-2 — Missing index on hot-path filter columns for listing search (PostgreSQL)

- Severity: High
- Location: query in `app/Services/Listing/ListingService.php:90-144` (search) and `156-239` (mapPins); schema `database/migrations/2026_03_29_200028_create_market_activities_table.php` + `2026_04_27_100002_add_country_currency_visit_fee_to_market_activities.php:21`.
- Problem: the default browse/search always runs `WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC` (geo-fence applies to every guest + non-admin user). On PostgreSQL, `foreignId()->constrained()` creates the FK but does NOT create an index (unlike MySQL/InnoDB). `market_activities.country_id` is therefore unindexed, and there is no composite index matching `(country_id, status, created_at)`. Existing indexes are single-column `status` (low selectivity — most rows are active), `type`, `price`, and composite `(property_id, status, type)` which does not serve the country+status+recency access path. Result: sequential scan + sort on every browse as the table grows.
- Scale assumption: market_activities is a core growing table; at 10k+ listings the geo-fenced browse degrades to a seq scan + filesort on each request.
- Fix (structural — new migration): add `CREATE INDEX ON market_activities (country_id, status, created_at DESC)` (Laravel: `$table->index(['country_id', 'status', 'created_at'])`). Also index `country_id` alone is covered by the composite leading column. Consider `(country_id, status, price)` if price sort is common. mapPins additionally joins `locations` and filters `whereBetween(lat/long)` — see MED index finding for spatial columns.
- Acceptance criteria: `EXPLAIN` of the geo-fenced active-listing query uses an index scan (not `Seq Scan on market_activities`) and avoids an explicit sort node for the default `created_at DESC` order.

## MED-1 — `conversation_participants.user_id` unindexed; drives the conversation-list lookup

- Severity: Medium
- Location: `app/Services/Chat/ChatService.php:98` (`listConversations` `whereHas('participants', ... where user_id = ?)`); schema `database/migrations/2026_04_05_222415_create_conversation_participants_table.php:22`.
- Problem: the only index is `unique(['conversation_id', 'user_id'])`. Postgres does not auto-index FK columns, so there is no index leading with `user_id`. Finding "all conversations for this user" (`WHERE EXISTS (SELECT 1 FROM conversation_participants WHERE conversation_id = conversations.id AND user_id = ?)`) cannot use the composite unique index to enumerate the user's rows and falls back to scanning `conversation_participants`. `ensureParticipant()` (line 236, filters `conversation_id + user_id`) is fine — it is served by the composite's leading column.
- Scale assumption: conversation_participants grows at ~2 rows per conversation; the chat inbox list degrades as total platform conversations grow, not just the user's own.
- Fix (structural — new migration): `$table->index(['user_id', 'conversation_id'])` (or `index('user_id')`). Optionally add `conversations.updated_at` index since the list does `latest('updated_at')`.
- Acceptance criteria: `EXPLAIN` of `listConversations` uses an index to locate the user's participant rows (no `Seq Scan on conversation_participants`).

## MED-2 — Referral-pair idempotency has no unique constraint (check-then-insert race)

- Severity: Medium
- Location: `app/Services/Subscription/GrantService.php:99-141` (`issueReferralPair`); schema `database/migrations/2026_05_16_165614_create_user_grants_table.php`.
- Problem: referral idempotency is enforced only by SELECT-then-INSERT (`existingInvitee`, `existingInviter` checks) with no surrounding transaction/lock and no DB unique index on the referral tuple. Two concurrent referral events for the same pair can both pass the existence check and insert duplicate grants (double free-plan days). Focus item #2 flags "referral pairs" as an idempotency column — there is no `unique` on `(invitee) source=referral` nor `(inviter, referred_user_id) source=referral`. `campaign_id` grants elsewhere use the same check-then-insert pattern (`issueForCampaign` line 174) and are similarly unprotected.
- Scale assumption: rare but real under concurrent event delivery / retried listeners; each duplicate is a monetizable free grant.
- Fix (structural — new migration + code): add partial unique indexes, e.g. Postgres `CREATE UNIQUE INDEX ON user_grants (user_id) WHERE source = 'referral'` (one referral redemption per invitee) and `CREATE UNIQUE INDEX ON user_grants (user_id, referred_user_id) WHERE source = 'referral'`; and `unique(user_id, campaign_id)` for campaign grants. Wrap issuance in a transaction and rely on the constraint (catch unique-violation → return existing). This is primarily correctness but the unique index also speeds the idempotency lookups.
- Acceptance criteria: concurrent duplicate referral issuance results in exactly one grant per role (constraint rejects the second); idempotency lookups hit an index.

## MED-3 — Scheduled scans load entire growing tables into memory (no chunking)

- Severity: Medium
- Location: `app/Services/Visit/VisitConfirmationService.php:50-54` (`processOverdue`); `app/Console/Commands/CheckExpiringSubscriptions.php:34-43`.
- Problem: both scheduled jobs use `->get()` and then `foreach`. `processOverdue()` pulls every SCHEDULED visit past its grace cutoff into memory, then penalises each in its own `lockForUpdate` transaction that also calls `recompute()` and dispatches a synchronous `VisitNoShow` notification. `CheckExpiringSubscriptions` pulls every active subscription ending in the window and dispatches a synchronous event (notification insert) per row. A backlog (job paused, spike in bookings) makes the result set — and peak memory — unbounded; one slow notification listener stalls the whole loop.
- Scale assumption: visits and user_subscriptions are core growing tables; overdue/expiring batches scale with daily volume and with any processing gap.
- Fix (structural): replace `->get()->foreach` with `->chunkById(200, ...)` (safe here because each row's status transitions out of the scanned set). Make the per-row notification listeners `ShouldQueue` so the scan just enqueues work. For `processOverdue`, the `VisitNoShow` dispatch currently fires inside the `lockForUpdate` transaction (`VisitConfirmationService.php:108`) — move the event dispatch to after commit (or queue it) so a slow listener does not extend the row lock.
- Acceptance criteria: memory stays flat regardless of batch size (chunked); scheduled command runtime is dominated by DB work, not synchronous notification I/O; no notification write occurs while a visit row lock is held.

## MED-4 — Admin dashboard overview runs ~12 live aggregates uncached; some hit unindexed scans

- Severity: Medium
- Location: `app/Services/Admin/AdminMetricsService.php:33-120`.
- Problem: `overview()` runs a dozen COUNT/aggregate queries on every dashboard hit with no caching (the class docblock acknowledges this). Several are full scans that grow with the largest tables: `User::count()` (Postgres COUNT is not O(1)); `new_last_7_days` / `new_last_30_days` filter `users.created_at` with no index on that column (`database/migrations/0001_01_01_000000_create_users_table.php` has none); `subscriptions.active` counts `user_subscriptions WHERE status = 'active'` but the only usable index is `(user_id, status)` (status is not the leading column) so it degrades to a scan.
- Scale assumption: admin-only (low request rate) but every widget scans users/subscriptions/payments; visible slowdown once those tables reach tens of thousands of rows.
- Fix: (quick-win) wrap the whole snapshot in a short-TTL cache — `Cache::remember('admin.metrics.overview', 60, fn () => ...)`, invalidation = natural TTL expiry (dashboard tolerates ~1 min staleness). (structural) add `index('created_at')` on users and a `(status)` or `(status, ends_at)` index on user_subscriptions to serve the active-count and expiring-window queries.
- Acceptance criteria: repeated dashboard loads within the TTL issue zero DB aggregate queries; `EXPLAIN` of the new-users and active-subscription counts uses an index.

## MED-5 — Admin user search uses leading-wildcard ILIKE on four columns (full scan of the largest table)

- Severity: Medium
- Location: `app/Http/Controllers/Api/V1/Admin/AdminUserController.php:32-39`.
- Problem: search runs `WHERE first_name ILIKE '%term%' OR last_name ILIKE '%term%' OR email ILIKE '%term%' OR phone ILIKE '%term%'`. Leading `%` defeats any b-tree index, forcing a sequential scan of `users` (the biggest table) plus per-row lower-casing across four columns on every admin search keystroke.
- Scale assumption: admin-only traffic, but `users` grows fastest; search latency climbs linearly with user count.
- Fix (structural): add a Postgres `pg_trgm` GIN index on the searched columns (`CREATE EXTENSION IF NOT EXISTS pg_trgm; CREATE INDEX users_search_trgm ON users USING gin ((first_name || ' ' || last_name || ' ' || email) gin_trgm_ops)`), or a `tsvector` full-text column, so ILIKE/similarity can use an index. Quick-win interim: require a minimum query length and prefer prefix (`term%`) matching on email/phone which can use a plain index.
- Acceptance criteria: `EXPLAIN` of admin user search uses an index (GIN/trigram) rather than `Seq Scan on users` for representative search terms.

## HIGH-1 addendum — the same currency/country N+1 fires on every list embedding a listing

- The `loadMissing(['currency','country'])` in `MarketActivityResource.php:21` is not unique to `/v1/listings`. Every endpoint that embeds `MarketActivityResource` in a collection and does not eager-load currency/country pays 2 queries per row:
  - `ListingService::search()` — `/v1/listings` (public browse) — `ListingService.php:92`
  - `ListingController::myListings()` — `/v1/my-listings` — `ListingController.php:110`
  - `VisitService::listForUser()` — `/v1/visits` — loads `marketActivity.property` but not currency/country — `VisitService.php:186`
  - `ChatService::listConversations()` — `/v1/conversations` — loads `marketActivity` (no currency/country) — `ChatService.php:99`
  - `SavedListingController::index()` — `/v1/saved-listings` — loads `marketActivity.property.*` only — `SavedListingController.php:27`
- Cleanest structural fix: stop unconditionally reading `currency`/`country` in the resource — gate them behind `whenLoaded('currency')` / `whenLoaded('country')` and add `'currency','country'` to the `with([...])` of each of the 5 queries above. That makes the omission explicit and kills the lazy path everywhere at once.
- Acceptance criteria: a query-count assertion on each of the 5 list endpoints shows constant queries vs row count.

## LOW-1 — Reference-data endpoints re-query tiny static tables every request (cache candidates)

- Severity: Low
- Location: `app/Http/Controllers/Api/V1/Listing/PropertyTypeController.php:19`; `app/Http/Controllers/Api/V1/Listing/AmenityController.php:19-23`; country lookups in `app/Services/Country/CountryInferenceService.php:131,152` (per guest browse).
- Problem: property types, amenity categories/amenities, and country ISO lookups are read on hot public paths (search filters, listing forms, every geo-fenced guest browse) but are effectively static seeded data with no admin write endpoint. Each request pays a small query. Unlike `PlatformSettingService` (which already caches with `rememberForever` + `flush()`), these have no cache layer.
- Scale assumption: tables are tiny, so per-query cost is low; value is eliminating a fixed query on very high-frequency endpoints.
- Fix (quick-win): `Cache::rememberForever('ref.property_types', ...)` / `'ref.amenities'` / `'ref.country.'.$iso`; invalidation trigger = the seeder / any future admin edit to these tables calls `Cache::forget(...)`. Since there is currently no runtime write path, a deploy-time cache clear suffices.
- Acceptance criteria: repeat calls to `/v1/property-types` and `/v1/amenities` issue zero DB queries after warm-up.

## LOW-2 — Location tree recomputes per-node listing counts on every public request

- Severity: Low
- Location: `app/Http/Controllers/Api/V1/Listing/LocationController.php:63-81` (`tree`).
- Problem: `/v1/locations/tree` runs a join+group-by aggregate over `market_activities`×`properties` and loads the full `locations` table on every call to bubble up active-listing counts. The hierarchy is public and likely rendered on landing/search pages (high frequency); the aggregate grows with `market_activities`.
- Scale assumption: called on most page loads; the count query scans active listings each time.
- Fix (quick-win): cache the assembled tree for a short TTL — `Cache::remember('locations.tree', 300, ...)`; invalidation trigger = listing publish/archive/delete (`ListingService::publish/archive/delete`) and location edits call `Cache::forget('locations.tree')`, or accept 5-minute staleness on counts. The `(country_id, status, ...)` index from HIGH-2 plus a `properties.location_id` index also speed the underlying aggregate.
- Acceptance criteria: warm `/v1/locations/tree` serves from cache with no aggregate query; count staleness bounded by the chosen TTL/invalidation.

## LOW-3 — Index hygiene: dead escrow index on visits + a better scan index for the scheduler

- Severity: Low
- Location: `database/migrations/2026_04_05_161240_create_visits_table.php:24-36` (`escrow_status`, `escrow_deadline_at`, `auto_released_at`, `currency` columns + `index(['status','escrow_deadline_at'])`); scan at `app/Services/Visit/VisitConfirmationService.php:50-54`.
- Problem: post-pivot (escrow dismantled) the escrow columns and the `(status, escrow_deadline_at)` composite index are dead — pure write overhead on every visit insert/update, and the index does not serve the actual overdue scan, which filters `status = 'scheduled' AND scheduled_at <= cutoff`. That scan currently leans on the single-column `(scheduled_at)` index and filters status afterward.
- Scale assumption: minor per-write overhead; the scheduler scan is a background job so latency is non-user-facing.
- Fix (structural, low priority): drop the unused escrow columns + `(status, escrow_deadline_at)` index; add `index(['status','scheduled_at'])` to serve `processOverdue()` precisely.
- Acceptance criteria: `EXPLAIN` of the overdue scan uses `(status, scheduled_at)`; visit writes no longer maintain the escrow index.

## INFO-1 — FeatureGateService caches per-request only (acceptable); cross-request caching is intentionally avoided

- Severity: Info
- Location: `app/Services/Subscription/FeatureGateService.php` (singleton, in-memory `resolutionCache`/`paidPlanCache`/`featureCache`).
- Observation: plan resolution runs 2-4 indexed queries (subscriptions + grants joins) per request that checks a gate, memoized within the request via the container singleton and flushed on subscription activation (`SubscriptionService.php:76`). Cross-request caching is deliberately not done because effective-plan resolution is time-sensitive (grants/subscriptions expire on a timestamp and flip into a grace window), which would make a keyed cache hard to invalidate correctly. The supporting indexes exist: `user_subscriptions(user_id, status)`, `user_grants(user_id, expires_at)`. No action required; documented so a future "add caching here" instinct accounts for the time-based expiry constraint. If this ever becomes hot, cache keyed by `{user}:{audience}` with TTL = min(ends_at, grace_until) − now.
- Acceptance criteria: n/a (informational).

## LOW-4 — Map endpoint executes its full multi-join query twice per request

- Severity: Low
- Location: `app/Services/Listing/ListingService.php:236-239` (`mapPins`).
- Problem: `mapPins()` runs `$query->count()` and then `$query->limit(500)->get()` — the same 4-table join (`market_activities`×`properties`×`locations`×`property_types`×`currencies` + media left-join) plus all viewport/amenity filters is planned and executed twice, only to compute the `bounds_limited` flag and `total`. `/v1/listings/map` is a high-frequency public endpoint (fires on every pan/zoom).
- Scale assumption: cost scales with viewport result size and doubles the join work per map interaction.
- Fix (quick-win): fetch `limit(pinCap + 1)`, set `bounds_limited = $rows->count() > pinCap`, and only run the separate `count()` when an exact total is actually needed by the UI (or drop exact total in favor of "500+"). Depends on HIGH-2's `(country_id, status, ...)` index to keep the single execution cheap.
- Acceptance criteria: a normal map request issues one execution of the listing join, not two; `bounds_limited` still correct at the 500-pin boundary.
