# Production Changelog

Deployment-relevant changes: migrations to run, env vars needed, breaking changes, security patches.

---

## [2026-12-27] Personal data is erased at the end of its period (#322, part 1)

### TL;DR

**Three migrations, nine new variables, and data that can't come back.** Stop the queue workers, deploy the code, run `php artisan migrate` and `php artisan config:cache`, then start the workers. A worker still running the old code would mark new photos as unreadable. For the same reason, going back to the old code also needs `php artisan migrate:rollback`.

- One migration drops the positions stored with photos for good.
- Run `php artisan data:erase-expired --dry-run`, read the counts, and only then set `RETENTION_ENABLED=true`.
- `app:verify-production-safety` fails until it is on.
- Backups keep erased data until they expire themselves.

---

## [2026-12-26] A record of what people agree to (#302, step 1)

### TL;DR

**One migration, four new variables.** Run `php artisan migrate` and `php artisan config:cache`.

- `app:verify-production-safety` now fails until `AGREEMENTS_REQUIRED=true` and the three versions `AGREEMENT_TERMS_VERSION`, `AGREEMENT_PRIVACY_VERSION`, `AGREEMENT_IDENTITY_VERSION` name final texts.
- Turn the rule on only with a client app that has the agreement screens, otherwise nobody can sign up.

---

## [2026-12-26] Two email fixes after the promotion rehearsal (#319, #320)

### TL;DR

No migration, no new variable. Run `php artisan view:cache` and `php artisan queue:restart`. Emails use `FRONTEND_URL` for the link on the name at the top.

---

## [2026-12-26] The reminder opens the choice page (#301, step 4)

### TL;DR

**Deploy the client app first.** The button in the reminder email opens a page that older versions of the client app don't have. Then run `php artisan queue:restart`.

---

## [2026-12-26] Admins create promotions (#301, step 2)

### TL;DR

**Three migrations, two optional variables.** Run `php artisan migrate`, `php artisan config:cache` and `php artisan queue:restart`.

- The scheduler must run: `promotions:give` starts promotions every hour.
- New variables, with a default: `SUBSCRIPTION_PROMOTION_BATCH`, `SUBSCRIPTION_PROMOTION_MAX_DAYS`.
- Going back to the previous version is safe only while no promotion exists: the old code doesn't know the type `promotion`.

---

## [2026-12-26] A removed listing can be saved again (#312)

No migration and no new variable.

---

## [2026-12-26] A fair end for promotions and subscriptions (#301, step 1)

### TL;DR

**Two migrations, five optional variables.** Run `php artisan migrate`, `php artisan config:cache` and `php artisan queue:restart`.

- Agents get new emails. The scheduler, the queue worker and the mailer must be running.
- New variables, all with a default: `SUBSCRIPTION_REMINDER_DAYS`, `SUBSCRIPTION_END_NOTICE_DAYS`, `SUBSCRIPTION_SWEEP_TIME`, `SUBSCRIPTION_REMINDER_TIME`, `SUBSCRIPTION_TIMEZONE`.
- Going back to the previous version is safe: only columns and a table are added.

---

## [2026-12-25] Editing and revoking wait for a publish in progress (#307, #308)

No migration and no new variable. An edit sent while the same listing goes live is refused with `CONTENT_IS_PUBLISHED`.

---

## [2026-12-25] Photos of drafts stay private until publication (#306)

### TL;DR

**No migration, no new variable.** Every first publication now moves its photos, so they appear a few seconds after the text.

- Only new uploads are covered. A server that already holds drafts with photos: archive or publish them once, or their photos stay public.

---

## [2026-12-25] Photo files are hidden, shown and deleted in the background (#303)

### TL;DR

**One migration. The queue worker and the scheduler must be running,** or photos of hidden listings stay public. Run `php artisan migrate`, `php artisan config:cache` and `php artisan queue:restart`.

- `QUEUE_CONNECTION` must be `database`. `app:verify-production-safety` now refuses `sync`, and any queue with `after_commit` off.
- A republished listing shows its photos a few seconds later than its text.
- The log warning "Photo files were still waiting to be hidden or shown" means storage was failing: check R2.
- `php artisan queue:retry` restarts a file deletion that failed for a whole day (`php artisan queue:failed` lists them).

---

## [2026-12-25] File storage is ready for Cloudflare R2 (#300, #182, #178)

### TL;DR

**No migration. New variables, and three R2 buckets to create before the first deployment.** `docs/environment.md` explains each one.

- Create a public, a private and an identity bucket, with one API token per bucket, limited to it.
- Connect a domain to the public bucket only.
- Set the five `*_DISK` variables, `R2_ENDPOINT`, `R2_PUBLIC_URL`, and for each bucket its name and key. `app:verify-production-safety` fails until they are right.
- A server that already holds uploads: move `storage/app/public/properties` and `storage/app/public/avatars` to `storage/app/private`.

---

## [2026-12-25] Admins need a second sign-in step (#295)

### TL;DR

**One migration, two new packages.** Run `composer install --no-dev`, `php artisan migrate`, `php artisan config:cache` and `php artisan route:cache`.

- **Every admin must turn on the second step at their next sign-in.** Until then, no admin route answers them.
- New optional variables: `TWO_FACTOR_RATE_LIMIT_PER_MINUTE` (5), `TWO_FACTOR_RATE_LIMIT_PER_HOUR` (20), `TWO_FACTOR_CONFIRMED_MINUTES` (480), `TWO_FACTOR_ISSUER`.
- **Keep `APP_KEY`.** Changing it without `APP_PREVIOUS_KEYS` locks every admin out until a reset.
- Set `zend.exception_ignore_args = On` in the server's `php.ini`, PHP's advice for production. Error logs then never hold the values passed to functions.
- A superadmin who lost the phone and the codes: `php artisan two-factor:reset <email>` on the server.

---

## [2026-12-25] Opening an identity document is logged (#294)

### TL;DR

**No migration, no new variable.** `verification_audit_logs` now also gets a line for each identity document an admin opens, so it grows faster.

---

## [2026-12-25] Admin identity queue: longest wait first, and one request on its own (#291)

### TL;DR

**No migration, no new variable.** One new admin route: run `php artisan route:cache` again. The admin list of identity requests now starts with the longest wait.

---

## [2026-12-25] Emailed links and social sign-in no longer share one limit (#288)

### TL;DR

**No migration.** Two new optional variables: `EMAILED_LINK_RATE_LIMIT_PER_MINUTE` (10) and `SOCIAL_RATE_LIMIT_PER_MINUTE` (10). Run `php artisan config:cache` and `php artisan route:cache` again.

---

## [2026-12-25] Backend support for the agent listing screens (#202, #220)

### TL;DR

**Two migrations:** run `php artisan migrate` before the new code takes traffic, and restart the queue workers. One adds a nullable column to `media`. The other renames the "Room" property type and adds "Chambre moderne".

- **The queue worker is now needed to publish.** A listing can't go live until its photos are prepared.
- New optional variable: `OWN_MEDIA_RATE_LIMIT_PER_MINUTE` (300).
- Files of photos deleted before this release stay on the disk. Nothing is live yet, so there is no clean-up step.

---

## [2026-12-25] Private channels accept API tokens (#256)

### TL;DR

**No migration, no new variable.** The channel authorisation address moves from `/broadcasting/auth` to `/api/v1/broadcasting/auth`. Run `php artisan route:cache` again if routes are cached.

- An Echo client must set `authEndpoint` to the new address and send its token.

---

## [2026-12-25] Names and phone can be edited (#275)

### TL;DR

**No migration, no new variable.** Release it before the client's account page, which needs it. A public listing can show an agent's old name for up to a minute (`CATALOGUE_CACHE_TTL`).

---

## [2026-12-24] Device identity for sign-in tokens (#272)

### TL;DR

**One migration:** run `php artisan migrate` before the new code takes traffic, because sign-in writes the new column. It adds a nullable column and doesn't rewrite the table.

- `TRUSTED_PROXIES` must contain the Nuxt server's address, as the rate limits already require. Without it, devices are told apart by name, as before.
- Nobody is signed out by the release. Older tokens keep working until they expire.
- Older tokens have no device id. Each person's next password sign-in through the client therefore raises one new-device alert, and their old session stays in the sessions list until it expires (30 days at most) or they end it.

---

## [2026-12-24] API home page (#269)

### TL;DR

**No migration, no new variable, no Node on the server.** `/` shows the new page, and its files are in `public/home/`.

- The page's main button goes to `FRONTEND_URL`.
- Swagger stays closed: keep installing with `composer install --no-dev`. The production setting now closes its routes too, as a second protection.

---

## [2026-12-24] SECURITY: PHP 8.4.29 and package updates (#263)

### TL;DR

**Upgrade PHP to 8.4.29 first, then run `composer install --no-dev`.** No migration, no environment change.

1. Upgrade PHP to 8.4.29, or 8.5.14 on the 8.5 line. Composer refuses every 8.3 release.
2. Run `composer install --no-dev`. Laravel goes from 13.38 to **13.49**, Symfony from 8.1 to **8.2** and Reverb from 1.10 to **1.15**.
3. Run `php artisan app:verify-production-safety`.
4. Restart PHP-FPM, the queue workers and Reverb, so none keeps the old code in memory.

---

## [2026-12-24] Valkey replaces Redis

### TL;DR

**No migration and no variable is renamed.** Install Valkey 9.1.5 where the notes below say Redis, and keep the `REDIS_*` settings pointing at it.

- Production still needs two instances: the cache's with `maxmemory` and `allkeys-lru`, the rate limiter's with `noeviction`. `app:verify-production-safety` checks both the same way.
- Development and CI already run on Valkey 9.1.5 and PostgreSQL 16.16.
- **Check `FRONTEND_URL` in each server's `.env`:** it must come above `GOOGLE_REDIRECT_URI`, `FACEBOOK_REDIRECT_URI` and `APPLE_REDIRECT_URI`, or social sign-in gets the literal text `${FRONTEND_URL}`.

---

## [2026-10-22] SECURITY: dependency update (#251)

### TL;DR

**`composer install --no-dev` picks it up. No migration, no env change.**

- Laravel goes from 13.19 to **13.38**.
- Fixed: a ReDoS that any request's `Cache-Control` header could trigger (symfony/http-foundation 8.1.9), a commonmark DoS (2.10.4), a phpseclib private-key leak (3.0.57), and Laravel's debug-page XSS (13.30+).
- `composer audit` is clean.

**Restart PHP-FPM, the queue workers and Reverb after deploying,** so no long-running process keeps the old framework in memory.

---

## [2026-10-22] Composer now requires PHP 8.4.27 or later

### TL;DR

**Upgrade PHP before running `composer install`.** On anything older, `composer install` refuses to run, and an app whose autoloader was built for this floor won't boot.

- This applies to every machine: test and production servers, and developers' PCs.
- 8.3 is no longer accepted at all.
- The steps are in the 2026-10-22 SECURITY entry below.
- No migration, no env change.

---

## [2026-10-22] SECURITY: PHP must be 8.4.27 or later (php2shell, CVE-2026-109618, CVE-2026-109619) (#248)

### TL;DR

**Upgrade PHP on every server before deploying.** `app:verify-production-safety` now fails the deploy on a PHP without these fixes.

### Why

Two critical vulnerabilities in PHP itself, fixed on 2026-10-21 and exploited in the wild, let anyone run code on the server without signing in (CVSS v4.0 9.2). The PHP project lists no complete mitigation; only upgrading fixes them.

### What to do on each VPS (test and production)

1. Upgrade PHP to **8.4.27 or later** (8.3.36 and 8.5.12 are the fixed releases of the neighbouring versions). With Ondřej Surý's packages:
   ```
   sudo apt update && sudo apt install --only-upgrade 'php8.4*'
   php -v
   ```
   `php -v` must show 8.4.27 or later.
2. Restart PHP-FPM so the workers load the new build: `sudo systemctl restart php8.4-fpm`. Also restart the queue workers and anything else that keeps PHP running, such as Reverb and Horizon or Supervisor programs; they keep the old binary until they restart.
3. Deploy as usual. Check 10 prints `[PASS] PHP 8.4.x has the security fixes this guard knows of.`

### Notes

- **A distribution's own PHP with a backported fix is refused,** because its version number stays below the fixed release. Use upstream version numbers.
- **Upgrading to a new minor version** (such as 8.6) means adding it to `App\Services\Security\PhpSecurityFloor::FIXED_RELEASES` first. Until then the guard fails on purpose.

---

## [2026-10-21] Phase C2, neighbourhoods: 97 Douala neighbourhoods, agent areas as references (#167)

### TL;DR

**Four migrations, one seeder run, in a set order. API contract change: agent sign-up and profile updates take neighbourhood uuids. Deploy together with the C2 client.**

### Deploy order (test VPS and production VPS)

The conversion migration (`000004`) refuses to run until the full list is seeded. Converting agents' areas against the old 13 would turn most of them into proposals for good. So:

1. Run the first three migrations only:
   ```
   php artisan migrate --force \
     --path=database/migrations/2026_10_21_000001_add_aliases_to_locations_table.php \
     --path=database/migrations/2026_10_21_000002_apply_reviewed_douala_neighbourhoods.php \
     --path=database/migrations/2026_10_21_000003_add_zone_proposals_to_profiles_table.php
   ```
   - `000002` renames Makepe → "Makepe Missoke" and Ndokotti → "Ndokoti" **in place**, so the same rows and every property pointing at them are unaffected. It also moves nine positions.
   - It stops with a clear message if a neighbourhood called "Makepe Missoke" or "Ndokoti" already exists. That only happens if the new seeder ran first.
2. `php artisan db:seed --class=LocationSeeder --force`: adds the rest of the 97, create-only.
3. `php artisan migrate --force`: runs `000004`, which turns agents' typed areas into references. Names it can't match are kept as proposals, for an admin to add (#226).

If you run a plain `migrate` first, `000004` stops with a message once the first three have run. Seed, then migrate again.

### API changes

- **Agent sign-up (`POST auth/register/agent`) and `PATCH profile`:** `zone_coverage` is a list of neighbourhood **uuids** (from `GET locations/tree`). The new `zone_proposals` (strings, at most 5) holds places the list lacks. Sign-up needs at least one of the two. A client still sending names gets `422`, which is why this ships with the C2 client.
- **Responses:**
  - the public agent profile's `zone_coverage` is still a list of names;
  - `auth/me` adds `zones` (`[{id, name}]`) and `zone_proposals` for agents, both null for anyone else;
  - the profile adds the same two fields;
  - location tree nodes add `aliases`.

### Notes

- Names and positions © OpenStreetMap contributors, Open Database License (ODbL).
- `down()` on `000002` and `000004` restores the old names, positions and typed areas.

---

## [2026-10-20] Photo changes during a publish (#243)

### TL;DR

**No migration, no env var, no API contract change.** A photo upload, delete or cover change that lands while its listing is being published now waits for the publish. If the listing went live, it's refused with the same `403 CONTENT_IS_PUBLISHED` an agent gets on a live listing. A live listing can no longer end up with fewer photos than the publish gate requires.

---

## [2026-10-20] Role double-click and stale trust score (#238)

### TL;DR

**No migration, no env var, no API contract change.**

- An admin double-clicking "assign role" no longer gets a 500. The role is assigned once, as before.
- A trust score recomputed while a no-show, dispute or report is being counted now includes it. Before, it could miss it until the next recompute.

---

## [2026-10-20] Five low races closed (#237), and the scheduler's locks move off the evicting cache (#231)

### TL;DR

**One migration (a partial unique index, built CONCURRENTLY, with a probe that refuses to build over duplicates). No env var, no API contract change.** Depends on the limiter's Redis instance from #201, which production already requires.

### Pre-deployment checklist

1. **Probe** (the migration runs the same query and stops if it finds rows):
   ```sql
   SELECT user_id, COUNT(*) FROM identity_verifications
    WHERE status = 'pending' AND deleted_at IS NULL
 GROUP BY user_id HAVING COUNT(*) > 1;
   ```
   Any row means a user already has two verifications under review. Decide one in the admin queue first.
2. `php artisan migrate --force`. The index builds without blocking writes.
3. **Deploy outside the scheduled window** (02:00–09:00 UTC). The scheduler's overlap locks move from the cache's Redis to the limiter's. A command running during the deploy holds its lock on the old store, so a second copy started at that moment wouldn't see it. Every command runs daily, so avoiding the window is enough.
4. `php artisan config:cache`, then restart PHP-FPM and the queue workers.

### What changes for users

- Two identity submissions at once: the second gets `422 VERIFICATION_PENDING`.
- A double-submitted review: the second gets `422 REVIEW_ALREADY_SUBMITTED`.
- Both of these used to return 500s.
- Photos uploaded to one property in parallel now queue up, so only one becomes the cover.
- A double-tapped "Continue with Google" signs the person in from both taps.

---

## [2026-10-20] Four race conditions closed (#233–#236)

### TL;DR

**No migration, no env var, no API contract change.** Four races found by the pre-launch inventory (`plan/audit/race-condition-findings.md`, epic #239) are closed.

### What changes for users

- **Login:** the 10-failure lockout now holds under a parallel burst. One visible difference: every attempt counts until a success clears the count, as failures always did.
- **Visits:** a cancel or dispute that loses a race to another change now gets `422 VISIT_NOT_CANCELLABLE` / `VISIT_NOT_DISPUTABLE`, where before it silently overwrote that change.
- **Identity review:** when two admins decide one item at once, the second gets `422 VERIFICATION_NOT_PENDING`, and only the first decision's email or grant goes out.
- **Publishing:** one agent's publishes run one at a time, so the quota holds and the nightly sweep never finds an agent the race put over the limit.

### Notes

- **Relies on the rate limiter's store incrementing atomically.** It does on Redis, which production has used since #201.
- Merges cleanly beside #228, which changes `AuthService::register` only.

---

## [2026-10-20] Slow-query tracking (#229)

### TL;DR

**No migration, and no env var required. A new log file, and PostgreSQL settings for the database's own slow-statement log.** Lazy loading now throws in every environment except production, **the test VPS included**.

### Why

Until now nothing recorded a slow query or an N+1. The app now writes `storage/logs/slow-queries-YYYY-MM-DD.log`. PostgreSQL's settings below cover what Laravel can't see: migrations, a `psql` session, a report run by hand.

### Pre-deployment checklist (test VPS and production VPS)

1. **Env, optional.** `SLOW_QUERY_THRESHOLD_MS=250`, `QUERY_BUDGET_MS=1000` and `LOG_SLOW_QUERIES_DAYS=14` are the defaults; set them only to change them.
2. `php artisan config:cache`, then restart PHP-FPM and the queue workers. The provider is new, and a worker keeps the old code until it restarts.
3. **The log** rotates daily and keeps 14 files, with the same ownership as `laravel.log`. Every entry names its `origin`: the job, the route template, or the command.
4. **PostgreSQL's slow-statement log.** Needs PostgreSQL 13+ (`SELECT version();`). As a superuser:
   ```sql
   ALTER SYSTEM SET log_min_duration_statement = '250ms';
   ALTER SYSTEM SET log_parameter_max_length = 0;
   SELECT pg_reload_conf();
   ```
   **Do not skip the second line.** PDO sends values separately from the SQL, and without it PostgreSQL writes each slow statement's values (emails, phone numbers) beside it, which is the personal data the app's own log leaves out.
5. **pg_stat_statements**, totals per query across every call. It normalises queries, so it holds no values.
   - Add `pg_stat_statements` to `shared_preload_libraries` in `postgresql.conf`, keeping any existing entries, and restart PostgreSQL.
   - In the app's database, as a superuser: `CREATE EXTENSION IF NOT EXISTS pg_stat_statements;`
   - It is not a migration, because creating it needs a superuser and the app's role must not be one.
   - To read it:
     ```sql
     SELECT calls, round(total_exec_time) AS total_ms, round(mean_exec_time, 1) AS mean_ms, query
     FROM pg_stat_statements ORDER BY total_exec_time DESC LIMIT 20;
     ```

### Notes

- **Lazy loading throws outside production**, so a path the suite doesn't cover can return a 500 on the test VPS where it used to run N+1 queries. Catching that is QA's job. The exception names the model and relation, and the fix is an eager load.
- In production a lazy load is logged once per model and relation per request or job, and the page still works.
- The cost is one addition in memory per query. Nothing is written unless a threshold is crossed.

---

## [2026-10-20] Phase C2, account hardening (#225, #224, #223)

### TL;DR

**One data migration that refuses to run if two stored addresses differ only by case, three env values, and email links that point at client pages shipping with the C2 client release.**

### Pre-deployment checklist (test VPS and production VPS)

1. **Probe for case-duplicates before migrating:** `SELECT lower(trim(email)) AS address, count(*) FROM users GROUP BY 1 HAVING count(*) > 1;`
   - If it returns rows, decide for each pair which account stays, and merge or rename. It's a human decision: listings, visits and trust scores hang off each account.
   - The migration aborts and names the pairs if any remain. It changes nothing in that case.
2. `php artisan migrate`: lowercases and trims `users.email` and `users.pending_email`. No index, no lock beyond the update.
3. **Set:**
   - `APP_LOCALE=fr`: messages, form errors and account emails in French;
   - `APP_NAME=DrymHome`: the emails sign off with it and are sent from it;
   - `ACCOUNT_RATE_LIMIT_PER_IP_PER_MINUTE`: the per-IP ceiling over sign-in, sign-up and password recovery, default 100. Tune it from real traffic: it caps a client that drops cookies, while devices behind one address each get their own budget.
4. `php artisan config:cache`, then restart PHP-FPM and **the queue workers**. The account emails are queued, and a worker started before the deploy keeps the old copy.

### Deploy together with the client

The account emails now link to `/email-confirme`, `/email-modifie` and `/nouveau-mot-de-passe` on `FRONTEND_URL`. **Those pages ship with the Phase C2 client release.** Deploying this backend alone sends confirmation and reset links to pages that don't exist yet.

### Notes

- Behaviour for an existing account is unchanged, except that its address now matches whatever its case.
- Two simultaneous sign-ups for one address now answer 422, "Cette adresse e-mail est déjà utilisée.", instead of a 500.

---

## [2026-10-18] The rate limiter gets its own Redis instance (#201)

### TL;DR

**No migration. A second Redis instance per server, new env vars, and a deploy check that refuses to pass without them.** Settles the Phase C1 prerequisite "resolve #201 before going live".

### Why

The cache's Redis instance must have a memory cap with eviction, or catalogue entries fill it. Eviction applies per **instance**, not per database. Counters kept beside the cache would be evicted under pressure, and anyone flooding the cache with distinct searches could reset their own limits.

### Pre-deployment checklist (test VPS and production VPS)

1. **Run a second Redis for the limiter**, on port 6380. On Ubuntu:
   - `sudo cp /etc/redis/redis.conf /etc/redis/redis-limiter.conf`, then set in the copy: `port 6380`, `bind 127.0.0.1 -::1`, `requirepass <a long random secret>`, `maxmemory 64mb`, `maxmemory-policy noeviction`, and its own `pidfile /run/redis/redis-limiter.pid`, `logfile /var/log/redis/redis-limiter.log` and `dbfilename limiter.rdb`.
   - Create a systemd unit `redis-limiter.service` from `redis-server.service`, pointing at the new config. `sudo systemctl enable --now redis-limiter`.
   - The counters expire within a minute or two and are tiny; 64 MB is ample, and `noeviction` means a full instance refuses writes rather than silently dropping limits.
2. **Cap the cache's instance** (port 6379): `maxmemory <size, e.g. 256mb>` and `maxmemory-policy allkeys-lru`. Restart it.
3. **Set** `REDIS_LIMITER_HOST=127.0.0.1`, `REDIS_LIMITER_PORT=6380`, `REDIS_LIMITER_PASSWORD=<the secret>`, `REDIS_LIMITER_DB=0`. Leave `CACHE_LIMITER_STORE` unset (it defaults to `limiter`).
4. `php artisan config:cache`, restart PHP-FPM and the queue workers.
5. `php artisan app:verify-production-safety`: check 9 must print `[PASS] The rate limiter has its own Redis instance, which never evicts.` It fails if the limiter shares the cache's store or instance, or if its instance evicts. It warns if it cannot read the policy (`CONFIG GET` disabled) and if the cache's instance has no `maxmemory`.

### Notes

- Behaviour is unchanged for visitors: same limits, same headers.
- If the limiter's instance goes down, throttled routes fail, as they would if the single Redis went down today.

---

## [2026-10-17] Phase C1, demo photos

### TL;DR

**One additive migration (nullable column, metadata-only on PostgreSQL), no env var.**

### Pre-deployment checklist

1. `php artisan migrate`: adds `media.pool_key` (nullable, no index, no rewrite).
2. `php artisan app:verify-production-safety` now also fails if any media row carries a `pool_key`. That means demo data has reached the database.

### Notes

- `demo:photos` and `demo:seed` are dev-only and refuse to run in production. The 12 MB of demo photos ship in the repository but are never served in production.

---

## [2026-10-16] Phase C1, visitor and cache

### TL;DR

**No migration. New PHP extension, new env vars, Redis required.** Public read routes are now rate limited.

### Pre-deployment checklist

1. Install Redis 8 and `php8.4-redis` on the server. Without the extension the app cannot boot with `CACHE_STORE=redis`.
2. Set:
   - `CACHE_STORE=redis` and the `REDIS_*` connection variables.
   - `TRUSTED_PROXIES`: the Nuxt server's address and any reverse proxy in front of Laravel, comma-separated. **Never `*`.** A reverse proxy listed here must append to `X-Forwarded-For` (nginx: `$proxy_add_x_forwarded_for`) and must not pass a visitor's own `X-Device-Id` through: only the Nuxt server may set it.
   - `API_RATE_LIMIT_PER_MINUTE=60`, `PUBLIC_RATE_LIMIT_PER_MINUTE=120`, `API_RATE_LIMIT_PER_IP_PER_MINUTE=1000` and `SENSITIVE_RATE_LIMIT_PER_MINUTE=5`. These are the defaults; tune the ceiling from real traffic.
   - `CATALOGUE_CACHE_TTL=60` and `CATALOGUE_REFERENCE_CACHE_TTL=3600` (the defaults).
3. Give the rate limiter its own non-evicting Redis instance: settled by #201, see its entry above for the steps.
4. `php artisan config:cache`, then restart PHP-FPM and the queue workers.

### API changes

- Every public `GET` (reference data, plans, listings, map, agents, reviews, trust scores) carries `X-RateLimit-*` headers and can answer 429.
- Public catalogue responses may be up to 60 s old, for agent name, avatar and trust score only. Every listing write shows on the next request.

### Notes

- A Redis error while emptying the catalogue cache is **reported, not fatal**: the write it follows (a suspension's photo takedown and audit row included) still completes, and the affected entries go stale for at most 60 s. Watch the error tracker for these reports; repeated ones mean Redis is unhealthy.

---

## [2026-10-10] Phase B Stage 2 prerequisites

### TL;DR

**Additive. No migration, no env var, no deploy step.**

### API changes

- `GET /listings` and `GET /listings/map` accept `max_price` (and `/listings` `max_bedrooms`) without the matching minimum (#185). They returned 422 before. A maximum below a supplied minimum is still 422.

### Seeders

- Reference rows (locations, property types, amenity categories, amenities) that a seeder **creates from now on** get a deterministic uuid derived from their natural key (#193). Rows that already exist on QA and production keep the uuid they have; nothing is rewritten.
- `DemoContentSeeder` copy is French (#189). It is dev-only and refuses to run in production.

---

## [2026-10-06] Phase B Stage 1: listing payload and indexes

### TL;DR

**One index migration (CONCURRENTLY, non-blocking), two breaking response changes, no env vars.** `GET /listings/map` drops `primary_image_url` for `image`, and `MediaResource.url` is `null` for processed images. The other response changes are additive. Listing payloads gain an agent trust score and a photo count, and the feed returns fewer media. Reference seeders now create the location tree and amenities.

### Pre-deployment checklist

- [ ] **Check `locations` on QA and production first.** `LocationSeeder` now runs in the base seed and keys on name within a parent; if an admin already built a location tree with different names, a second Cameroon tree would be added.
- [ ] Run migrations. `2026_10_06_134052_phase_b_feed_indexes` uses `CREATE INDEX CONCURRENTLY` outside a transaction, so it does not lock `market_activities` or `media`.
- [ ] Run `php artisan db:seed --force` to create the location tree and amenities.
- [ ] **Never run `demo:seed` or `DemoContentSeeder` in production.** Both refuse, but do not rely on it.
- [ ] Dev databases that ran an earlier build of this branch hold an index under its old name — `migrate:fresh` locally.

### API changes

- Listings in `GET /listings`, `GET /agents/{user}/listings` and `GET /listings/{id}`: `user.trust` is `{score: "92.50"}` or `null` when the agent has no score yet.
- Feed tiles: `property.media` holds at most three images, cover first; `property.media_count` counts visible images; `property.amenities` is no longer included (the detail endpoint still has it).
- `GET /listings/{id}`: `user.profile` is now included; the gallery is ordered cover-first and excludes concealed media.
- Every sort has an `id` tiebreaker, so pagination over equal values is stable.
- **Breaking — `GET /listings/map`:** `primary_image_url` is removed. Each pin now has `image` — the same `MediaResource` shape as feed tiles (`variants`, `width`, `height`, …), or `null` when the listing has no visible image. No client consumed the old field. Render from `image.variants`; `image.url` is `null` once processed (#172).
- **`GET /listings/map` pin `id` is the listing UUID** (#170). It was an integer cast of the UUID, so most pins shared `id: 0`; pins can now be keyed by `id`.
- **`GET /listings/map` ordering** (#173): newest first (`created_at DESC, id DESC`, the feed's default), so when more than 500 listings match, `meta.bounds_limited` is true and the pins returned are the 500 newest. Previously the 500 were whichever the query plan reached first.
- **Breaking, every endpoint that returns media — `MediaResource.url`** (#172): `url` is now `null` for a processed image, because the upload it pointed at is deleted after processing; only `variants` are servable. Videos and images still waiting for the queue keep their `url`. The key is always present (`string | null`). It reaches every response that embeds media: `POST /properties/{property}/media` and `POST /media/{medium}/primary` (the only direct `MediaController` responses; there is no media list endpoint), the `media` of listing and property payloads (`MarketActivityResource`, `PropertyResource`: feed tiles and listing detail), map pins (`ListingService::mapPins()`), and avatars (`ProfileResource`, `PublicUserResource`). No client consumed it yet.
- A renter's own visit view now carries `renter.trust` — already public via `GET /trust-scores/{user}`, so nothing new is exposed.

## [2026-09-20] My plan shows only real entitlements (#141)

### TL;DR

**Response shape change, no migration, no env vars.** `GET /subscriptions/current` described a plan with every seeded feature, most of which gate nothing. It now uses the same shape as `GET /plans`.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else to run.
- [ ] Client: read `effective_plan.entitlements` / `paid_plan.entitlements`; `features` and `description` are gone from this endpoint.

### API change

| Endpoint | Change |
|---|---|
| `GET /subscriptions/current` | `effective_plan` and `paid_plan` carry `entitlements` (enforced only) instead of `features`, and no `description` |
| `GET /admin/plans` | Unchanged — admins still see every feature, because that is what they configure |

## [2026-09-20] Agents can mark a listing rented or sold (#53)

### TL;DR

**Additive, plus two stricter refusals. No migration, no env vars.** `POST /listings/{id}/conclude` marks a live listing `rented` (rental) or `sold` (sale) — the status is chosen from the listing's type. The photos come off the public disk and the plan slot is freed.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else to run.
- [ ] Client: My listings gets a *Mark rented / Mark sold* action on live listings, and should handle the two new refusals below.

### API changes

| Endpoint | Change |
|---|---|
| `POST /listings/{id}/conclude` | **New.** Owner-only; live listings only (`422 LISTING_NOT_CONCLUDABLE`) |
| `POST /listings/{id}/publish` | Refuses a listing that is already live: `422 LISTING_ALREADY_ACTIVE`. Publishing from archived, rented or sold still works |
| `POST /listings/{id}/archive` | Refuses one already archived: `422 LISTING_ALREADY_ARCHIVED` |

## [2026-09-19] Avatars are uploaded, not linked (#135)

### TL;DR

**One migration, breaking API change, no env vars.** `profiles.avatar_url` is replaced by `profiles.avatar_media_id`. Avatars are uploaded through the media pipeline like listing photos. Externally hosted avatar URLs are no longer accepted or rendered — they were fetched by every profile viewer's browser, which makes them a tracking pixel and lets the image change after moderation.

### Pre-deployment checklist

- [ ] `php artisan migrate`: adds `avatar_media_id` (indexed, `nullOnDelete`) and **drops `avatar_url`**. Pre-launch, so the old external values are dropped with the column; there is nothing worth migrating, and re-uploading is the only way to get an image onto our own disk.
- [ ] **A queue worker must be running** for avatars to gain their derivatives, as for listing photos.
- [ ] Client: the profile form uploads a file to `POST /profile/avatar`; `avatar_url` is gone from every payload.

### API changes

| Endpoint | Change |
|---|---|
| `POST /profile/avatar` | **New.** multipart `avatar`; jpg/png/webp, max 5MB. Returns the profile |
| `DELETE /profile/avatar` | **New.** Removes the avatar and its files |
| `PATCH /profile` | `avatar_url` no longer accepted (silently ignored) |
| `GET /profile`, `/auth/me`, any public user payload | `avatar_url` → `avatar`: a media object with `url` and derivative `variants`, or `null` |

## [2026-09-19] Public agent profile endpoints (#134)

### TL;DR

**Additive, no migration, no env vars.** Two public routes for the agent profile screen. Both answer **404** unless the user is an agent currently cleared to publish.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else to run.

### New routes

| Method | Path | Auth | Returns |
|---|---|---|---|
| GET | `/api/v1/agents/{user}` | public | agency, zones, years of experience, bio, avatar, `trust` (null when they have no score), `live_listings_count`. No contact details |
| GET | `/api/v1/agents/{user}/listings` | public | that agent's live listings, paginated, geo-fenced like `GET /listings` |

**404 cases:** not an agent, identity not yet approved, publishing revoked or frozen. The client must handle a profile link that worked yesterday returning 404 today.

## [2026-09-19] `/auth/me` returns account state (#133)

### TL;DR

**Additive, no migration, no env vars.** The owner's own user payload (`/auth/me`, login, register, social callback) gains `has_password`, `pending_email` and, for agents, `publishing: {enabled, enabled_at, status}`, where `status` is `enabled`, `awaiting_identity` or `suspended`. None of it appears in any public or cross-user payload.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else to run.

## [2026-09-19] New public endpoint: `GET /api/v1/plans` (#132)

### TL;DR

**Additive. No migration, no env vars.** A public, read-only list of the plans on sale for the pricing page. Deploy after, or together with, #130 (#139): it lists whatever is `is_active`, and #130 is what takes the unenforced plans off sale.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else to run.

### New route

| Method | Path | Auth | Returns |
|---|---|---|---|
| GET | `/api/v1/plans` | public | active plans, optional `?audience=agent\|renter`; each with `id` (UUID for `subscribe`), price, currency, billing period, enforced `entitlements` |

## [2026-09-19] Only plans with a real feature are sold (#130)

### TL;DR

**One data migration, no schema change, no env vars.** Agent Premium, Renter Explorer and Renter Premium come off sale, because none of them unlocks anything beyond a cheaper plan. Promotional trials for agents now grant **Agent Pro**, which gives the same unlimited listings. **Renter trials are switched off, including the live referral campaign.**

### Pre-deployment checklist

- [ ] `php artisan migrate`: runs `sell_only_enforced_plans`. Row updates only, instant.
- [ ] Running `db:seed` is optional. It no longer puts plans back on sale, and it also re-points the agent campaigns at Pro.
- [ ] Check that nobody holds a grant or subscription on the three hidden plans: `select plan_id, count(*) from user_grants group by plan_id;` (same for `user_subscriptions`). Existing ones keep working until they expire. Pre-launch, expected none.

### Behaviour changes

| What | Before | After |
|---|---|---|
| `POST /subscriptions/{plan}/subscribe` for Agent Premium, Renter Explorer, Renter Premium | accepted | `422 PLAN_NOT_AVAILABLE` |
| Agent signup trial, identity bonus, referral, launch promo | granted Agent Premium | grant Agent Pro |
| Renter signup trial, identity bonus, referral, launch promo | granted Renter Premium | switched off, nothing granted |

### Turning something back on

When a plan gets its first real feature, put it back on sale with a migration or an admin action. The seeders will not do it. A renter campaign can be switched back on from the admin campaigns API, and it will survive re-seeding.

## [2026-09-19] Visits: accepting is separate from attending (#129, #50)

### TL;DR

**Breaking API change for the visit flow. No migration, no env vars.** Agents now accept requests with a new endpoint. `confirm` means "I attended" and only works once the visit time has arrived. Bookings must include a time. The nightly visit job now also expires requests that were never answered, with no trust penalty. This fixes a trust-score bug: agents could never be recorded as no-shows.

### Pre-deployment checklist

- [ ] Deploy code. No migrations, no config changes.
- [ ] **Client must ship with this.** The agent's "accept" button calls `POST /visits/{id}/accept`, not `/confirm`, and every booking sends `scheduled_at`. The round-2 wireframes are already drawn this way, and no client is deployed yet.
- [ ] Nothing new to schedule: `visits:process-confirmations` (02:00 UTC) does both jobs.

### API changes

| Endpoint | Change |
|---|---|
| `POST /visits/{id}/accept` | **New.** Agent only; `PENDING` → `SCHEDULED`. `403` for anyone else; `422 VISIT_NOT_ACCEPTABLE` if not pending; `422 VISIT_TIME_PASSED` once the visit time has passed |
| `POST /visits/{id}/confirm` | Attendance only. `SCHEDULED` visits only (`422 VISIT_NOT_CONFIRMABLE` on `PENDING`), and not before `scheduled_at` (`422 VISIT_NOT_STARTED`) |
| `POST /visits` | `scheduled_at` is now **required** (`422` validation error without it) |

### Data already in the database

Before this fix, accepting stamped `agent_confirmed_at`. Any `SCHEDULED` visit accepted before this deploy will still read as "agent attended", and the sweep won't penalise that agent. Pre-launch, so nothing real is expected. On a database with test data, clear the stamp on accepted visits that haven't happened yet, or just leave them to age out. Requests with no `scheduled_at` from before this change never expire. Cancel them if any exist.

## [2026-09-19] Listings need at least 3 photos to publish (#131)

### TL;DR

**New publish rule, no migration.** Publishing a listing with fewer than 3 photos returns `422 LISTING_TOO_FEW_PHOTOS`, with `meta.required` and `meta.current`. Video doesn't count, and photos still processing do. Live listings aren't affected. **Deploy after #142 (#143)**: this rule reads a platform setting, and before #142 those reads failed with a 500 on the production cache store.

### Pre-deployment checklist

- [ ] `php artisan db:seed --class=PlatformSettingSeeder`: registers the new admin-tunable setting `media.min_photos_to_publish`. Safe to re-run; it never overwrites an override. Without it the rule still applies at the config default, but admins can't tune it.
- [ ] Optional env: `MEDIA_MIN_PHOTOS_TO_PUBLISH` (default `3`; `0` disables).
- [ ] Client: the listing editor should read `meta` from the refusal to tell the agent how many photos to add.

### API change

| Endpoint | Change |
|---|---|
| `POST /listings/{id}/publish` | New refusal `422 LISTING_TOO_FEW_PHOTOS` with `meta: {required, current}` |
| `GET /admin/settings` | Lists 7 settings; `media.min_photos_to_publish` is new |

## [2026-09-19] Fix: platform settings broke after the first read (#142)

### TL;DR

**Bug fix, no migration, no env vars, no config change.** With the `database` cache store, every `platform_setting()` read after the first failed with a 500. That covers visit booking, the pending-visit cap, the nightly visit sweep, the subscription grace window and verification attempts. The settings cache now holds plain data.

### Pre-deployment checklist

- [ ] Deploy code. The cache key changed (`platform_settings` → `platform_settings.v2`), so a stale entry from before the fix is never read and **no `cache:clear` is needed**.
- [ ] Optional tidy-up: `php artisan cache:forget platform_settings` removes the orphaned old entry. It was cached forever, so it won't expire on its own.

## [2026-09-16] S3 filesystem adapter installed

### TL;DR

**New Composer dependency, no behaviour change.** Media still uses the local disks. This makes S3-compatible storage (Cloudflare R2 or similar) usable when it's configured later; before this, pointing a media disk at an `s3` driver would have failed on the first upload.

### Pre-deployment checklist

- [ ] Confirm the server's PHP has `simplexml`: `php -m | grep -i simplexml` (the AWS SDK requires it; standard builds include it)
- [ ] Deploy code. `composer install` picks up the new packages from the lock file.
- [ ] No migrations, no new env vars, no config changes

### What changed

| Package | Change |
|---|---|
| `league/flysystem-aws-s3-v3` | added (3.35.3) |
| `aws/aws-sdk-php` | added (3.395.4), plus `aws/aws-crt-php`, `mtdowling/jmespath.php`, `symfony/filesystem` |
| `league/flysystem`, `league/flysystem-local`, `league/mime-type-detection`, `symfony/process`, two Symfony polyfills | minor/patch upgrades |

`composer audit`: no advisories.

### Not yet done

No S3 disk is configured. Moving media to object storage later means adding the disk to `config/filesystems.php`, setting its credentials, and changing `MEDIA_DERIVATIVES_DISK`. `plan/media-pipeline.md` has the R2 example. Which provider to use is still undecided.

## [2026-09-02] Index migrations no longer lock their tables (pre-launch rework)

### TL;DR

**No schema change.** The same ten indexes, built without locking the table. Two things are new for operators: the Wave-1 migration now **refuses to run** if duplicate rows exist, and the deploy guard gained a check for indexes left broken by a failed build.

### Pre-deployment checklist

- [ ] Deploy code. Nothing to configure.
- [ ] `php artisan migrate` — unchanged command; these migrations are already applied on every existing environment, so this is a no-op there
- [ ] `php artisan app:verify-production-safety` — now includes check 7, invalid indexes
- [ ] ⚠️ **If production is being built from imported or restored data rather than empty**, read "If the migration refuses to run" below *before* the deploy window

### What changed

Three migrations built their indexes with a plain `CREATE INDEX`, which holds an `ACCESS EXCLUSIVE` lock on the table for the whole build — every read and write to that table blocks until it finishes:

| Migration | Tables affected |
|---|---|
| `2026_07_07_120000_add_wave1_concurrency_constraints` | `user_grants`, `identity_verifications`, `visits`, `media`, `conversations` |
| `2026_07_26_153457_add_search_index_to_market_activities` | `market_activities` — every listing on the platform |
| `2026_07_26_160632_add_participant_lookup_indexes_to_conversations` | `conversation_participants`, `conversations` |

All three now build `CONCURRENTLY`, outside a transaction. **The indexes themselves are identical** — same names, columns and predicates — so an environment that already ran them sees no difference at all.

### ⚠️ If the migration refuses to run

The Wave-1 migration now checks for rows that already violate its seven unique invariants, **before building anything**, and stops with a report like:

```
Cannot build the Wave-1 unique indexes: existing rows already violate them.

  media_one_primary_per_parent_unique
    3 group(s): more than one primary image on the same parent record
    App\Models\Property/41 (x2), App\Models\Property/88 (x2), ...

Nothing has been changed.
```

**Nothing has been changed when you see this.** Resolve the listed groups, then run the migration again.

It deliberately does not clean up for you. Deciding which duplicate grant to void, or which of two live visits to cancel, affects a real person's account — that is not a call a migration should make unattended.

Why this matters more than it looks: a concurrent unique build validates existing rows at the *end* of its work, and these migrations cannot run in a transaction. Without the up-front check, one bad row aborts the run after the earlier indexes have already been committed — a half-migrated schema at the worst possible moment.

### New: check 7 in the deploy guard

`php artisan app:verify-production-safety` now fails if any index is marked invalid.

A failed `CREATE INDEX CONCURRENTLY` leaves its index behind in a broken state: **the planner never uses it, but every write still maintains it** — you pay the cost and get none of the benefit. Worse, re-running the migration reports success without rebuilding it, because `IF NOT EXISTS` sees the broken one.

If check 7 fails, drop the named index and re-run its migration:

```sql
DROP INDEX CONCURRENTLY <name>;
```

The check reports `[WARN]` rather than `[FAIL]` when the database is unreachable — it will not claim to have passed.

### Rollback

`down()` now uses `DROP INDEX CONCURRENTLY`. Same indexes removed, no lock.

### Deploy steps

Deploy and migrate as usual. If you are migrating onto anything other than an empty database, run the Wave-1 migration first and keep the checklist above to hand.

---

## [2026-09-02] Admin dashboard and user search are now indexed (#33, #34)

### TL;DR

**Two migrations, both `CONCURRENTLY` — safe to run on a live database.** One of them installs the `pg_trgm` extension, which is the only step that can fail on a restricted database user. No env vars, no config.

### Pre-deployment checklist

- [ ] **Confirm the application's database user can `CREATE EXTENSION pg_trgm`.** It is a *trusted* extension on PostgreSQL 13+, so the database **owner** needs no superuser rights — but a user that merely has write access is not enough. Verify with `SELECT rolname FROM pg_roles WHERE oid = (SELECT datdba FROM pg_database WHERE datname = current_database());`
- [ ] If that user is not the owner, have a DBA run `CREATE EXTENSION IF NOT EXISTS pg_trgm;` once, **before** deploying. The migration is `IF NOT EXISTS`, so it then succeeds unchanged.
- [ ] `php artisan migrate` — both migrations build indexes `CONCURRENTLY` and run outside a transaction
- [ ] Nothing to restart, nothing to seed

### What changes

**Admin dashboard** (`GET /admin/metrics/overview`) is cached for **60 seconds**. It was running about a dozen aggregate queries on every load, several of them sequential scans of the biggest tables.

⚠️ **The numbers can be up to a minute old, and `generated_at` tells you exactly how old.** It is the time the snapshot was taken, not the time it was served. **The dashboard should display it** — otherwise an admin reads a stale count as live.

There is no cache busting on admin actions, deliberately. Clearing a moderation queue will not move the dashboard tile for up to a minute; the live lists (`GET /admin/verifications`, `GET /admin/reports`, the disputes list) are unaffected and are where queues are actually worked.

**Admin user search** (`GET /admin/users?search=`) is now served by a trigram index instead of scanning the whole `users` table. Two behaviour changes come with it:

| Before | Now |
|---|---|
| `jane doe` matched nothing (each column searched separately) | matches a user whose first and last names are stored separately |
| `50%` matched every user (`%` read as a wildcard) | matches the literal text `50%` |

Results are otherwise the same: still case-insensitive, still an infix match across first name, last name, email and phone.

ℹ️ Trigram indexes need **three characters** to work from. One- and two-character searches still return correct results, just without index acceleration. Not worth blocking; worth knowing if someone reports a slow single-letter search.

### One payload shape change

`subscriptions.by_audience` now always lists **every** audience, with an explicit `0` where there are no subscriptions:

```json
"by_audience": { "agent": 0, "renter": 0 }
```

Previously an audience with no active subscriptions was simply absent, and with none at all the value encoded as `[]` rather than `{}`. A client that reads a missing key as zero keeps working; one that switched on the JSON type no longer has to.

### New indexes

| Index | Table | Serves |
|---|---|---|
| `users_search_trgm_index` | `users` | admin user search (GIN, trigram) |
| `users_created_at_index` | `users` | dashboard new-user counts **and** the admin directory's ordering |
| `user_subscriptions_status_ends_at_index` | `user_subscriptions` | active / expiring subscription counts |

### Rollback

`php artisan migrate:rollback` drops the three indexes. **The `pg_trgm` extension is left installed** — it is shared and cheap to keep, and dropping it would cascade into anything else that has adopted it.

### Deploy steps

Check the extension permission, migrate, deploy. Then make sure the dashboard renders `generated_at`.

---

## [2026-08-28] Listings — live content is now read-only (#102)

### TL;DR

**No migration.** **Behaviour change agents will notice:** a published listing, its property and its photos cannot be edited or deleted while live. Unpublish → edit → publish again.

### Pre-deployment checklist

- [ ] Deploy code. No migration, no configuration.
- [ ] **Tell agents before they hit it** — this is the one change in recent releases that alters their daily workflow
- [ ] Frontend should handle the new `403` code `CONTENT_IS_PUBLISHED` with an "Unpublish to edit" prompt rather than a generic error

### What changes

A listing that is `ACTIVE` cannot be edited or deleted. Neither can its **property** (title, rooms, location, amenities) or its **photos** — attaching, deleting, or changing which is primary.

Affected endpoints, all returning `403` with `code: CONTENT_IS_PUBLISHED`:

| Endpoint | When |
|---|---|
| `PUT /listings/{listing}` | listing is ACTIVE |
| `DELETE /listings/{listing}` | listing is ACTIVE |
| `PUT /properties/{property}` | **any** listing on it is ACTIVE |
| `DELETE /properties/{property}` | same |
| `POST /properties/{property}/media` | same |
| `POST /media/{medium}/primary` | same |
| `DELETE /media/{medium}` | same |

Ownership failures still return a **bare 403 with no code** — telling a stranger that content is "live and cannot be changed" would confirm it exists.

### Why

Nothing re-ran when a published listing was edited — not the publishing clearance, not the quota. So the content renters saw could drift without limit from what was live when they found it.

Under Pure SaaS the visit fee is cash, agent to renter, with no escrow to reverse. Publish something attractive, collect bookings, swap in the bait: the renter's only protection is that what they booked is what they turn up to.

The lock is not really the point. Routing every change through unpublish → publish means each one is re-authorised rather than silently written.

### ⚠️ New: the unpublish response can carry a warning

`POST /listings/{listing}/archive` now returns a `meta` block when the agent is **still at or above their allowance afterwards**:

```json
"meta": { "republish_blocked": true, "message": "Your plan allows 2 active listings and you still have 3. …" }
```

This matters. Agents above the allowance are grandfathered — nothing sweeps them — but because a live listing can only be changed by unpublishing it, republishing then runs the quota check and **that slot is gone for good**.

That convergence is intended and gentle: driven by the agent's own choices, at their own pace. It stops being either if they discover it afterwards. **The frontend must surface this warning before or alongside the unpublish action**, or the agent experiences it as the platform confiscating a listing.

### New admin field

`AdminUserResource` gains `listing_allowance: { limit, active, over_limit }` for agents (`null` for everyone else). Derived on read, never stored — a flag column would drift the moment a quota changed or a subscription lapsed.

`over_limit` is how an admin spots a grandfathered agent.

### ⚠️ Cost worth knowing before agents report it

**Price changes now cost a publish cycle.** Dropping a price is frequent and legitimate, and it now requires unpublish → edit → publish — which for an over-limit agent fires the ratchet on a harmless edit.

Keeping `price` editable in place was considered and rejected: a whitelist of "safe" fields rots as fields are added, and the next person adding one would not know the list was a security boundary. **Revisit if agents complain** — it is a real friction, accepted knowingly.

Also: the listing leaves search during the edit. Seconds in practice, but in-flight renter interest is lost.

### Deploy steps

Deploy. Then tell your agents.

## [2026-08-28] Seeding is now safe to run on a configured environment (#105 closed)

### TL;DR

**No migration. No API change.** `db:seed` stops reverting operator configuration. If you have ever avoided seeding a live environment for fear of what it would overwrite, that fear is now resolved.

### Pre-deployment checklist

- [ ] Deploy code
- [ ] `php artisan db:seed --class=PromotionalCampaignSeeder` is now safe on any environment
- [ ] Nothing else

### What was wrong

`PromotionalCampaignSeeder` used `updateOrCreate`, which rewrites the **entire row** — including the four columns `PATCH /admin/campaigns/{campaign}` edits: `is_active`, `starts_at`, `ends_at`, `config`.

The failure that mattered: **`launch-promo-*` ships inactive and is started by flipping `is_active`.** So any deploy that seeded **switched a running promotional campaign back off**, silently. No error, no log line. The symptom would appear weeks later as a drop in conversions with no obvious cause.

Two more it would have undone: a shortened trial window (`config`), and a scheduled campaign's start/end dates.

### What changes

| Columns | Owner | Behaviour |
|---|---|---|
| `slug`, `name`, `type`, `plan_id` | seeder | corrected on every run |
| `is_active`, `starts_at`, `ends_at`, `config` | admin | written **on create only** |

Fresh installs are unaffected — no row exists, so the seeded defaults apply exactly as before.

### ⚠️ One consequence to know

**Changing a seeded campaign default no longer reaches environments that already have the row.** If a config knob needs to change on a live environment, do it through `PATCH /admin/campaigns/{campaign}` — which is audited, where a seeder rewrite is not.

That trade is deliberate: an operator's tuning surviving a deploy matters more than a new default arriving automatically.

### The rest of the seeders were audited

Twelve seeders use `updateOrCreate`. The rule only applies where an admin can edit the same column, and every remaining one is correct:

- `PlatformSettingSeeder` — already wrote only `value_type` and `description`, never the admin's `value`
- `PlanSeeder` and `NotificationTypeSeeder` — fixed earlier in #101 and #121
- Currency, Country, PaymentGateway, PropertyType, Amenity, Location, Role, Feature — **no admin editor exists**, so `updateOrCreate` remains the correct shipping mechanism for reference-data corrections

**#105 closes rather than shrinking.**

### Deploy steps

Deploy, seed if you want to. That is the whole change.

---

## [2026-08-28] Notifications — channels are now admin-configurable per type

### TL;DR

**No migration. No API break.** One new editable field on an existing admin endpoint, and a seeder that stops reverting operator configuration. No user-visible change on deploy.

### Pre-deployment checklist

- [ ] Deploy code
- [ ] `php artisan db:seed --class=NotificationTypeSeeder` — safe, and now non-destructive
- [ ] Optionally enable push on the types that warrant it (below)

### What changes

`NotificationType.default_channels` now **decides** where a notification goes. It has existed since Phase 12.5, was returned by the API, and was read by nothing.

`PATCH /api/v1/admin/notification-types/{type}` accepts it:

```json
{ "default_channels": ["database", "webpush"] }
```

Allowed values: `database`, `mail`, `webpush`. Anything else is a `422` — storing an unimplemented channel would produce a type that looks configured and sends nothing.

**Enabling push on a notification type is now a config change, not a deploy.** Nothing is enabled by default, so this release changes no behaviour.

### ⚠️ Some notifications are deliberately out of reach

Publishing revoked, listings unpublished, password reset, email verification and the other account-critical mails declare their own channels and are **absent from the registry**. They cannot be reconfigured or silenced, by design — an event that stops an agent trading, or that is the only way back into an account, must not be switchable off.

Adding a registry row matching one of their keys does nothing. A test enforces it.

### ⚠️ Seeder behaviour change (part of #105)

`NotificationTypeSeeder` used to rewrite `is_active` and `default_channels` on every run. **Any deploy that seeded silently reverted an admin muting a noisy type** — no error, no log line.

Now: `name` and `category` are still corrected on every run; `is_active` and `default_channels` are written **on create only**. Existing configuration survives seeding.

Consequence: changing a seeded channel default no longer reaches existing environments. Apply it through the admin endpoint instead, which is audited.

**Still outstanding:** `PromotionalCampaignSeeder` has the same defect and is the business-affecting one — a deploy that seeds switches off a running promotional campaign.

### Suggested first use

The types whose value decays fastest, once VAPID keys are set and users have subscribed:

| Type | Why |
|---|---|
| `subscription_expiring` | fires 3 days out; the last moment an agent can act before the quota sweep |
| `visit_no_show` | a permanent trust-score change they should hear about now |
| `dispute_resolved`, `report_resolved` | outcomes people are waiting on |
| `login_from_new_device` | security notice; value is proportional to speed |

### Deploy steps

Deploy, run the seeder, leave channels as they are until you decide to enable push.

## [2026-08-28] Payments — gateways are now pluggable; PayUnit available but off

### TL;DR

**No migration.** **No API change.** Behaviour for CinetPay is unchanged *except* one deliberate tightening (below). PayUnit is present and **inactive** — enabling it is a two-step operational decision.

### Pre-deployment checklist

- [ ] Deploy code. No migration.
- [ ] `php artisan db:seed --class=PaymentGatewaySeeder` to add the PayUnit row (inactive). Safe to re-run.
- [ ] Set the PayUnit env vars **only if** you intend to enable it (below)
- [ ] Nothing else. CinetPay keeps working exactly as before.

### ⚠️ One behaviour change: a completed payment must now report a matching amount

Previously, if CinetPay said `ACCEPTED` but returned **no amount**, the payment was accepted on the status alone. It now requires an amount that matches what was charged; a mismatch or a missing amount marks the payment `FAILED` and logs at `critical`.

This closes a real hole rather than adding caution. It surfaced while integrating PayUnit, whose sandbox reports `transaction_status: SUCCESS` on a transaction that has only been **initialised** — nobody paid it, the amount is null, the gateway is null, and the message says "payment in progress". Trusting the status word alone would activate subscriptions for abandoned checkouts.

Expect no change in practice: CinetPay returns an amount on real completions. If `critical` amount-mismatch logs appear, they are worth reading — that is the fraud signal doing its job.

### Enabling PayUnit — two deliberate steps

Adding the row does **not** route anything to it. Both are required:

1. `UPDATE payment_gateways SET is_active = true WHERE code = 'payunit';`
2. Repoint the `country_currency_gateway` pivot for the (country, currency) tuples that should use it, setting `is_default`

Separated on purpose: activating a gateway and routing traffic to it are different decisions, and doing them in one step means a deploy can move real money to a new provider.

```
PAYMENT_PROVIDER=cinetpay          # fallback when routing yields no driver
PAYUNIT_BASE_URL=https://gateway.payunit.net
PAYUNIT_MODE=test                  # test | live
PAYUNIT_API_USER=
PAYUNIT_API_PASSWORD=
PAYUNIT_APPLICATION_TOKEN=         # differs per mode — sandbox and live are not interchangeable
```

⚠️ **The application token is mode-specific.** Changing `PAYUNIT_MODE` without changing the token produces auth failures that look exactly like bad credentials.

### Verified against the sandbox

Cameroon providers are live and XAF-denominated: **`CM_MTNMOMO`** (MTN MoMo) and **`CM_ORANGE`** (Orange Money), plus `WORLD_VISA` for cards. KYC still under review did not block sandbox transactions.

There is **no separate providers endpoint** — the available list comes back inside the `initialize` response, scoped to the country and currency requested.

### Webhooks

PayUnit publishes no signature or verification header. This does not weaken anything: the callback is treated as an untrusted *ping* — only the transaction reference is read from it, and the outcome comes from an authenticated status query. A forged callback causes one redundant lookup and nothing else.

⚠️ **PayUnit cannot reach a `.test` domain**, so the callback leg cannot be exercised locally. Use a tunnel or the test VPS. The initialize → redirect → verify path works fine locally, because verification does not depend on the callback arriving.

### Deploy steps

Deploy code, run the gateway seeder. Leave PayUnit inactive until you decide to switch.

---

## [2026-08-28] Notifications — Web Push channel added (#115)

### TL;DR

**One migration.** **New dependency** (`minishlink/web-push`). **New env vars, and nothing pushes until they are set.** No behaviour changes for existing notifications.

### Pre-deployment checklist

- [ ] `composer install --no-dev`
- [ ] `php artisan migrate` — creates `push_subscriptions` (indexes built `CONCURRENTLY`)
- [ ] **Generate a VAPID keypair per environment**: `php artisan webpush:vapid`, then set the three env vars it prints
- [ ] Give the **public** key to the frontend — it is what the browser subscribes against
- [ ] Confirm `ext-openssl` is present (it now appears explicitly in the CI extension list)

### ⚠️ The VAPID keypair is effectively permanent

Replacing it **invalidates every existing subscription silently**. Browsers keep their old endpoints, the push service rejects the new signature, and users stop receiving notifications with nothing anywhere to indicate why.

Treat it like a signing secret, not a rotatable credential. The `webpush:vapid` command warns and requires confirmation if keys already exist.

### New endpoints

| Method | Path | Notes |
|---|---|---|
| `POST` | `/api/v1/push-subscriptions` | body: `endpoint`, `public_key`, `auth_token` |
| `DELETE` | `/api/v1/push-subscriptions` | body: `endpoint` |

Both authenticated and behind `verified.email`. `DELETE` returns `204` whether or not the endpoint existed — a `404` for someone else's endpoint would confirm that device exists to a caller who does not own it.

Registration is keyed on the **endpoint**, so a browser re-subscribing after a service worker update updates its row instead of adding one, and a shared device follows whoever signed in last.

### Nothing pushes yet

This ships the channel, not its adoption. **No shipped notification currently sends via push** — wiring specific types is the next slice, so this deploy changes no user-visible behaviour.

An environment with no VAPID keys degrades to *no push* rather than erroring: the channel checks configuration before constructing anything, so mail and in-app delivery are unaffected.

### iOS, verified 2026-08

Push works on iOS **16.4+**, but only for sites the user has added to the Home Screen — there is no install prompt. iOS **18.4+** additionally supports Declarative Web Push, which this implementation emits, so notifications render without a service worker. The EU's DMA restriction on PWAs does not apply to Cameroon.

### Deploy steps

`composer install --no-dev` → `php artisan migrate` → `php artisan webpush:vapid` → set the env vars → hand the public key to the frontend.

---

## [2026-08-28] Listings — photo quality is now checked at publish

### TL;DR

**One migration** (index built `CONCURRENTLY`). **New failure modes on an existing endpoint**: `POST /listings/{listing}/publish` can now refuse for photo reasons. Fully switchable by env.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds nullable `media.perceptual_hash` and `media.sharpness` plus a partial index
- [ ] Confirm the queue worker is running (signals are computed there)
- [ ] **Decide whether to backfill.** Existing photos have no signals and are therefore never refused — see below
- [ ] Optionally soften or disable the gates for the first weeks (env vars below)

### What changes

Publishing a listing now checks its photos:

| Refusal | Default threshold | Code |
|---|---|---|
| Photo too small | long edge < **800px** | `LISTING_PHOTO_TOO_SMALL` |
| Photo too blurred | sharpness < **12.0** | `LISTING_PHOTO_TOO_BLURRED` |
| Two photos are the same image | Hamming distance ≤ **6** of 64 | `LISTING_PHOTO_DUPLICATE` |

All return `422`, and **every message names the offending photo's uuid** so the agent can act on it.

### Configuration

```
MEDIA_GATES_ENABLED=true
MEDIA_GATE_MIN_LONG_EDGE=800
MEDIA_GATE_MIN_SHARPNESS=12.0
MEDIA_GATE_DUPLICATE_DISTANCE=6
```

Setting `MEDIA_GATES_ENABLED=false` disables all three without a deploy.

### ⚠️ Existing photos are exempt until reprocessed

Signals are computed by the pipeline, and photos processed before this release have none. **A missing signal is never treated as a failure** — an agent is not blocked because a worker is behind, and an old listing does not become unpublishable overnight.

To apply the gates to existing media, reprocess it (the command is in the #114 entry). Doing that will make some currently-publishable listings refuse to republish, so it is a deliberate decision rather than a default.

### Tuning the blur threshold

`media.sharpness` is **unitless and content-dependent** — a photo of a blank wall scores low while being perfectly in focus. The default of 12.0 is deliberately low: interiors here are often dim, and a heuristic that rejects dim rooms rejects honest listings. A false positive costs an agent their listing; a false negative costs one soft photo.

Before raising it, look at the real distribution:

```sql
SELECT width, height, ROUND(sharpness::numeric, 1) AS sharpness
  FROM media
 WHERE type = 'image' AND sharpness IS NOT NULL
 ORDER BY sharpness ASC
 LIMIT 50;
```

Inspect the lowest-scoring images by eye before deciding the floor is too generous.

### For the frontend

Three new `422` codes on the publish action, each carrying a message that already names the photo. Surface them against the specific photo rather than as a generic listing error — the uuid in the message is there to be matched against the media list.

**A listing with no photos still publishes.** A minimum photo count is a product decision and is not taken here.

### Deploy steps

`php artisan migrate`, deploy code. No backfill required; reprocess only if the gates should apply retroactively.

---

## [2026-08-28] Media — enforcement now removes the photos too (#113)

### TL;DR

**One migration** (index built `CONCURRENTLY`). No env change, no API break. Closes a `sev:high` gap where **taking a listing down left its photos publicly served forever**.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds nullable `media.concealed_at` plus a partial index
- [ ] Confirm the queue worker is running (already required by #114)
- [ ] Confirm `MEDIA_ORIGINALS_DISK` points at a **private** disk — concealed derivatives are parked there
- [ ] Nothing to backfill: existing live listings are unaffected

### What was wrong

Media was served straight off the `public` disk with no authorization in the path. Every enforcement route removed the listing from search and left the photos serving at their original URLs:

| Action | Listing became | Images |
|---|---|---|
| Admin revoked publishing with take-down | `DRAFT` | still served |
| Upheld report froze publishing | frozen | still served |
| Quota sweep unpublished | `DRAFT` | still served |
| Account banned | `ARCHIVED` | still served |

URLs are uuid-based so not enumerable — but that is obscurity, not access control. Anyone who saw the listing before it was pulled, **including whoever reported it**, kept working links.

### What happens now

When nothing visible points at a photo any more, its derivatives are **moved** to `concealed/m/{uuid}/…` on the private disk and `media.concealed_at` is set. Publishing the listing again moves them back — byte-identical, no re-encode.

**Moved rather than deleted on purpose:** restoring a wrongly-suspected agent costs a file move, not a re-encode of their whole catalogue. That is what keeps `restore()` cheap enough to actually use.

### ⚠️ Behaviour worth knowing: photos survive while a sibling listing is live

Photos belong to the **property**, and a property can carry more than one listing — the same flat listed for rent and for sale. A photo is concealed only when **no** listing on that property is still `ACTIVE`.

So archiving one of two listings on a property changes nothing visually, which is correct: the other listing is live and needs its images.

### Unchanged: an upheld report does not hide anything

`freeze_publishing` (#96) stops an agent publishing **more**; it leaves existing listings live, which is `revoke()`'s documented default — most investigations end in nothing, and lost visibility cannot be given back. Photos therefore stay up. Taking them down is still the explicit `take_down_listings` action on `POST /admin/agents/{user}/publishing/revoke`.

### API

`MediaResource.variants` returns an **empty map** for a concealed photo. Returning URLs that 404 would be worse — a client cannot tell "temporarily broken" from "deliberately withdrawn", and would retry.

`url`, `width` and `height` are unchanged. No field was removed.

### Deploy steps

`php artisan migrate`, deploy code. No backfill, no configuration change.

---

## [2026-08-27] Media — uploads are now processed, and photos stop leaking GPS (#114)

### TL;DR

**One migration** (index-safe, uses `CONCURRENTLY`). **A queue worker becomes load-bearing for images.** **New dependency:** `intervention/image`. Also patches a **high-severity Guzzle CVE** that was already present.

### Pre-deployment checklist

- [ ] `composer install --no-dev` — brings `intervention/image` and the security bumps
- [ ] `php artisan migrate` — adds nullable columns to `media` plus two indexes, built `CONCURRENTLY`
- [ ] **Confirm the queue worker is running.** Without one, uploads are never processed: the raw file stays on the public disk with EXIF intact and no derivatives exist
- [ ] Confirm `gd` is present with WebP support (it is in the CI list and ships with PHP)
- [ ] Decide the disks — see below
- [ ] Backfill existing media (below). **This is what actually closes the leak on existing photos.**

### Security fix included

`composer audit` found 12 pre-existing advisories, one high: **CVE-2026-69246** — a noncanonical host can bypass Guzzle's host-based checks. Guzzle is used for Socialite's OAuth calls and the payment client, both talking to third-party hosts.

Patched: `guzzlehttp/guzzle` 7.13.2 → 7.15.5, plus `psr7` and `promises`, and `league/commonmark` 2.8.2 → 2.10.0. `composer audit` is now clean.

### What changes at runtime

Uploading a listing photo now queues `ProcessMediaUpload`, which:

1. reads the GPS out of EXIF into `media.exif_lat` / `exif_long`
2. writes derivatives at 400/800/1600px in WebP and progressive JPEG to `m/{uuid}/{width}.{ext}`
3. re-encodes a metadata-free original onto the **private** disk
4. **deletes the raw upload from the public disk**

Step 4 is the moment the leak closes. Until the job runs, the untouched file is still public — on a working queue that window is seconds; with no worker it is forever.

### ⚠️ Existing photos are not fixed until you backfill

Every photo uploaded before this deploy still sits on the public disk with its EXIF. Reprocessing is idempotent and safe to re-run:

```bash
php artisan tinker --execute '
App\Models\Media::query()
    ->where("type", "image")
    ->whereNull("processed_at")
    ->chunkById(200, fn ($rows) => $rows->each(
        fn ($m) => App\Jobs\ProcessMediaUpload::dispatch($m)
    ));
'
```

Track the backlog with `SELECT COUNT(*) FROM media WHERE processed_at IS NULL AND type = 'image';` — the new partial index serves exactly that query.

### Configuration

```
MEDIA_IMAGE_DRIVER=gd                 # gd (default) | imagick
MEDIA_ORIGINALS_DISK=local            # private, never web-reachable
MEDIA_DERIVATIVES_DISK=public         # or an S3-compatible disk
MEDIA_MAX_SOURCE_PIXELS=50000000
```

**GD is the default on purpose.** Imagick is faster on large files but is not installed locally or in CI, so it is an opt-in for hosts that have it, not a requirement.

For **Cloudflare R2** (egress-free, S3-compatible) the disk config is in `plan/media-pipeline.md`. On an image feed, egress is the bill and storage is noise — roughly **$45/month on S3 versus $0** at 500 GB of image traffic. R2 does not require the Workers Paid plan.

### API change — additive only

`MediaResource` gains `variants` (a `{width}.{format} => url` map), `width` and `height`. `url` is unchanged. An unprocessed row returns an empty `variants` map, which is the honest answer while the queue catches up.

Frontend should build its own `srcset` from `variants`, and use `width`/`height` to reserve layout space — without them a masonry feed reflows as each tile arrives.

`exif_lat` / `exif_long` are **never exposed**. They are an admin review signal, not a public field.

### Still open after this

- **#113 — take-down does not remove derivatives.** Originals are private now, but a revoked, frozen or swept listing still serves its photos. Next slice.
- **No publish-time quality gates yet** — minimum resolution, blur, near-duplicate detection.

### Deploy steps

`composer install --no-dev` → `php artisan migrate` → confirm the worker → backfill.

## [2026-08-27] Subscriptions — lapsed rows now become EXPIRED; the "active" metric is corrected (#51)

### TL;DR

**No migration. No env change. No API change.** One new scheduled command, and a **corrected admin metric** — the "active subscriptions" figure will drop on deploy, because it was over-counting.

### Pre-deployment checklist

- [ ] Deploy code. No `php artisan migrate`.
- [ ] Confirm cron runs `schedule:run` (already required by the #101 quota sweep).
- [ ] **Expect the admin "active subscriptions" number to fall.** That is the fix, not a regression — see below.
- [ ] Optionally run `php artisan subscriptions:expire-lapsed` once by hand to backfill historical rows immediately rather than waiting for 03:00.

### What runs

| Command | Schedule |
|---|---|
| `subscriptions:expire-lapsed` | daily **03:00 UTC**, `withoutOverlapping()` |

Flips `user_subscriptions` rows that are `ACTIVE` with `ends_at` in the past to `EXPIRED`. **`CANCELLED` rows are left untouched** — cancellation is a deliberate act with its own timestamp, and overwriting it with "expired" would erase the difference between *someone left* and *time ran out*.

### This changes no one's access

Entitlement has always been time-based: every resolver requires `ends_at > now`, and the grace window is computed from `ends_at` plus `subscription.grace_days` **without reading `status` at all**. So this is bookkeeping — the column stops lying, and nothing about who can do what moves. A regression test pins that a user inside their grace window keeps full entitlements after the sweep runs.

### ⚠️ The admin metric will show a smaller number

`AdminMetricsService` counted `status = ACTIVE` with **no date guard**, so every subscription ever sold counted as active forever. It now also requires `ends_at > now`.

On any environment with historical subscriptions, **"active subscriptions" will drop on deploy.** The new number is the true one. If anyone has been tracking that figure, tell them before they see it move.

Both guards are applied rather than relying on the sweep alone: the sweep runs once a day, so a status-only filter would still over-count between a subscription lapsing and the next 03:00 pass.

### For the frontend — unchanged guidance

**Keep reading entitlement from `GET /subscriptions/current`, not from `status`.** Two reasons survive this fix:

1. **Status is daily-accurate; entitlement is instant.** A plan lapsing at noon reads `ACTIVE` until 03:00 the next morning.
2. **Status cannot express grace.** The three states a user experiences are active / in-grace / lapsed, and grace has no column. A row marked `EXPIRED` may still be granting full paid entitlements.

### Deploy steps

Deploy code. Optionally run `subscriptions:expire-lapsed` once to backfill. Warn whoever reads the admin dashboard that the active-subscription count is about to become accurate.

---

## [2026-08-27] Listings — a nightly sweep now unpublishes over-limit agents (#101 slice 2)

### TL;DR

**No migration. No env change.** One **new scheduled command** that writes to `market_activities` and sends mail. ⚠️ **This is the first job that takes listings off the market without an admin action** — read the rollout note before the first run on populated data.

### Pre-deployment checklist

- [ ] Deploy code. No `php artisan migrate`.
- [ ] **A working scheduler is now load-bearing** — confirm `schedule:run` is in cron. Without it the quota is advisory and nothing is enforced.
- [ ] **A queue worker and working mail are required** — swept agents are emailed, and that mail is the only thing telling them where their listings went.
- [ ] **Dry-run before the first real pass** (see below).

### What runs

| Command | Schedule |
|---|---|
| `listings:enforce-quota` | daily **04:00 UTC**, `withoutOverlapping()` |

For every agent whose active listing count exceeds their current allowance, **all** their active listings return to `DRAFT` and they are emailed. Agents on an unlimited plan (`-1`) are never swept. Drafts and archived listings are untouched.

### Why all of them and not the excess

An agent with three live listings and an allowance of two loses all three. Deliberate: trimming means the platform decides which of an agent's listings deserves to survive, and it has no basis for that. The agent does — the mail points them at their listings to choose what goes back up.

Nothing is deleted. `DRAFT` means not visible, still owned, publishable again.

### ⚠️ Rollout note — check the blast radius first

This is a **new enforcement** of a rule that previously had no teeth, and slice 1 lowered the free allowance from 5 to 2. On any environment with real data, the first run could unpublish a lot at once.

Before enabling the schedule, count who is affected:

```sql
SELECT u.id, u.email, COUNT(*) AS active_listings
  FROM market_activities m
  JOIN users u ON u.id = m.user_id
 WHERE m.status = 'active' AND m.deleted_at IS NULL
 GROUP BY u.id, u.email
HAVING COUNT(*) > 2
 ORDER BY active_listings DESC;
```

Agents on a paid plan resolve to `-1` and are exempt, so this over-counts — but it bounds the worst case. Production is unlaunched, so this is currently expected to return nothing.

### Two causes, one condition

The sweep asks **"are you over your current limit?"**, not "has your plan expired". The over-limit state has two causes and both are covered:

1. a plan lapsed and its grace window closed, or
2. an admin lowered the allowance via `PATCH /admin/plans/{plan}/features/max_active_listings` (slice 1)

**So lowering an allowance in the admin API is now an action with delayed consequences** — agents above the new number are swept at the next 04:00 run. Worth knowing before tuning that value on a live platform.

### Behaviour change: listings are no longer permanently safe

Previously an agent who dropped to the free tier kept every live listing indefinitely and simply could not publish more. That is no longer true.

The immediate block still applies at request time, so there is a **window**: an agent whose grace closes at noon keeps their listings until 04:00 the next morning, while the API refuses new ones throughout.

### New warning in the expiry reminder

`subscription_expiring` notifications gain **`listings_at_risk`** (integer). Non-zero only for agents who would actually lose listings if the plan lapsed; `0` for everyone else, including all renters.

**For the frontend:** render the warning only when this is greater than zero, and state the number — these are listings that will be unpublished, not merely blocked. It fires three days ahead, which is the last point at which an agent can act before the sweep.

### Deploy steps

Deploy code. Verify cron runs `schedule:run` and that a queue worker is up. Run the count above; if it returns rows, decide whether to notify those agents before the first 04:00 pass.

---

## [2026-08-27] Moderation — upholding a report can now freeze an agent's publishing (#96)

### TL;DR

**No migration. No env change. No breaking change** — one optional field added to an existing admin endpoint, defaulting to the current behaviour.

### Pre-deployment checklist

- [ ] Deploy code. Nothing else.
- [ ] Mail must be working and a queue worker running — the frozen agent is notified. Same requirement the existing revoke endpoint already carries.

### What changed

`POST /api/v1/admin/reports/{report}/review` accepts an optional **`freeze_publishing`** (boolean, default `false`).

When `true` **and** the outcome is `upheld` **and** the report resolves to an agent, the agent's publishing rights are withdrawn — exactly as if an admin had called `POST /admin/agents/{user}/publishing/revoke`. The agent is emailed the reason, and an `agent.publishing_revoked` audit row is written carrying the `report_uuid` that caused it.

Reports against a **listing** resolve to the listing's owner, matching how the reputation penalty already worked.

**Omitting the field changes nothing.** Every existing caller behaves exactly as before.

### What it deliberately does not do

- **It never fires automatically.** There is no "freeze after N upheld reports" threshold, by design — that would let anyone able to file N reports stop a competitor from trading.
- **It does not take listings down.** Live listings stay visible. Pulling them remains available on the existing revoke endpoint via `take_down_listings`, which is the right place for it: most investigations end in nothing, and lost visibility cannot be given back.

### New validation — two ways to get a 422

| Request | Result |
|---|---|
| `freeze_publishing` with `status: dismissed` | `422` — *"Publishing can only be frozen on an upheld report."* |
| `freeze_publishing` against a non-agent | `422` — *"Publishing can only be frozen when the report resolves to an agent."* |

Both are refused rather than ignored, and **nothing is written** — the report stays `PENDING` so the admin can correct and resubmit. An ignored flag would leave the admin believing someone had been stopped from trading, with nothing anywhere to contradict them.

### For the admin frontend

The report-review screen gains one checkbox, and it should be presented as a deliberate escalation rather than a default. The two 422s above are real states worth rendering: the checkbox should be disabled when the outcome is "dismissed", and hidden entirely when the report's target is not an agent.

### Deploy steps

Deploy code. No migration, no configuration.

## [2026-08-27] Config — FRONTEND_URL is now deploy-checked; set CORS_ALLOWED_ORIGINS explicitly

### TL;DR

**No migration. No code behaviour change.** One new deploy check that can **fail a deploy** on a config value that previously passed silently. Action required on any environment that has more than one frontend origin.

### Pre-deployment checklist

- [ ] **`FRONTEND_URL` must be exactly one absolute origin** — scheme + host, no path, no comma. A trailing slash is fine.
- [ ] **Set `CORS_ALLOWED_ORIGINS` explicitly** to every frontend origin, comma-separated. It falls back to `FRONTEND_URL` when unset, which silently allows only one app.
- [ ] Run `php artisan app:verify-production-safety` — it now exits non-zero if `FRONTEND_URL` is malformed.

```
FRONTEND_URL=https://app.example.com
CORS_ALLOWED_ORIGINS="https://app.example.com,https://admin.example.com"
```

### Why this check exists

Six things read `FRONTEND_URL` and **only the CORS config splits it on commas.** The other five concatenate it as a string: the email-verification redirect, the email-change redirect, the password-reset link, the OAuth callback URIs, and the payment open-redirect allow-host.

So a value like `"https://app.example.com, https://admin.example.com"` produces a working CORS allow-list alongside:

- password-reset emails carrying an unclickable link
- OAuth callbacks that no longer match what is registered with Google, Facebook or Apple
- an open-redirect guard whose parsed host is `app.example.com, https` — which matches nothing, so **every** payment return falls back to a default that is itself malformed

None of that raises an error. The one check a human would run in a browser is the one that passes.

### Two frontend apps

`FRONTEND_URL` points at the **client** app, because it hosts the three auth pages (`/auth/email-verified`, `/auth/email-changed`, `/auth/reset-password`) and those are where every user-facing redirect lands — including for admins, who share one auth surface. If admin-specific redirect targets are ever needed, that is a new variable and a role branch in the redirect builders, not a second value in this one.

### Deploy steps

Set both variables as above, deploy code, run `php artisan app:verify-production-safety`.

## [2026-08-27] Plans — feature values become admin-editable; free agent allowance drops to 2 (#101 slice 1)

### TL;DR

**No migration.** No env var change. No breaking change to existing endpoints — new admin surface only. **The new default of 2 does NOT apply to an existing database** (see below); a fresh install gets it automatically.

### Pre-deployment checklist

- [ ] Deploy code. No `php artisan migrate` needed.
- [ ] **Decide whether existing environments should move to the new allowance** — this is a manual step, see below.
- [ ] Nothing to do about `db:seed`: re-seeding is now safe against admin-configured plan features (that is part of this change).

### New endpoints

| Method | Path | Notes |
|---|---|---|
| `GET` | `/api/v1/admin/plans` | every plan with currency + feature values |
| `PATCH` | `/api/v1/admin/plans/{plan}/features/{feature_slug}` | body `{"value": …}` |

Both `role:admin`. The write is audited as `plan_feature.updated`, with `{plan, feature, from, to}` in the metadata.

The submitted value is validated against the feature's declared `value_type` — `INT` features accept whole numbers `>= -1` (`-1` is the unlimited sentinel), `BOOL` accepts booleans, `STRING` accepts up to 1000 characters. Patching a feature the plan does not yet carry **creates** the entitlement rather than 404ing, which is how a feature is granted to a tier.

### Behaviour change: the free agent allowance

`agent-free.max_active_listings` is seeded at **2**, down from 5. `agent-pro` and `agent-premium` are unchanged (`-1`, unlimited).

### ⚠️ Existing databases keep 5 — on purpose

`PlanSeeder` no longer overwrites plan feature values that already exist; it only fills in missing ones. That fix is the point of this slice (see below), and its consequence is that **re-seeding an existing environment will not lower an existing `agent-free` row from 5 to 2.**

To move an existing environment to the new default, set it explicitly through the new endpoint:

```
PATCH /api/v1/admin/plans/{agent-free-uuid}/features/max_active_listings
{ "value": 2 }
```

That is the intended path — it is audited, and it is the same action an operator would take to tune the number later. Production is unlaunched, so no real agent is affected today.

### The seeder bug this fixes

`PlanSeeder` previously called `features()->sync()`, rewriting every plan's feature values on every run. Once those values became editable through the API, **any deploy that ran `db:seed` would have silently reverted an operator's configuration** — no error, no log line, discovered weeks later as "the quota changed by itself".

Same class of bug as #105 (`PromotionalCampaignSeeder`, `NotificationTypeSeeder`), which is still open and still business-affecting: a deploy that seeds switches a running promotional campaign back off.

**The rule:** a seeder must not write a column an admin can edit.

### Note for the admin frontend

`GET /admin/plans` returns `features` as a flat `slug => value` map per plan. Values are natively typed (`2`, `true`), not strings. Editing is one feature at a time — there is no bulk write.

### Deploy steps

Deploy code. Then, if this environment should use the new allowance, PATCH it as above.

---

## [2026-07-26] Security — agent signup split out, publishing now requires approval (epic #83 slice 3 / audit #25)

### TL;DR

**One migration.** **Breaking API change:** `POST /auth/register` no longer accepts a `role` field. **New endpoint** `POST /auth/register/agent`. **New gate:** agents cannot publish until an admin approves them.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds nullable `profiles.publishing_enabled_at`
- [ ] Any client sending `role` to `/auth/register` must move to `/auth/register/agent` (no frontend exists yet, so this is free today)
- [ ] **Decide what to do about existing agent accounts** — see below

### What this closes

Anyone could register as an agent by posting `"role": "agent"` to the public registration endpoint, and nothing stood between that and a live listing in front of renters. Renters must pass identity verification to *book* a visit; agents needed nothing to *list*. With visit fees paid in cash directly to the agent, there was no escrow to reverse.

### Behaviour change

- `POST /auth/register` is **renter-only**. A `role` field is ignored, not rejected.
- `POST /auth/register/agent` (new, `throttle:register`) creates an agent account. Additionally requires **`agency_name`** and **`zone_coverage`** (non-empty array).
- Agent accounts start **unable to publish**. They can create properties, draft listings and upload media — everything except making a listing visible to renters.
- `POST /listings/{listing}/publish` returns **`403 AGENT_NOT_APPROVED`** until cleared.

Clearance is granted by an admin approving the agent's identity — **that wiring lands in slice 4 (#80)**. Until then the only way to set it is directly: `profiles.publishing_enabled_at = now()`.

### ⚠️ Existing agent accounts

The column defaults to null, so **every existing agent becomes unable to publish on deploy**, and there is no backfill. That is intentional — default-deny is the point of the change — but on the test VPS or any seeded environment it will look like a regression. If those accounts should keep publishing, set `publishing_enabled_at` for them explicitly as a one-off after migrating.

Production is unlaunched, so no real agent is affected.

### Deploy steps

`php artisan migrate`, then deploy code. Then decide on existing agent rows (above).

---

## [2026-07-26] Auth — email address changes, staged and reversible (epic #83 slice 2b)

### TL;DR

**One migration.** No env var change. No breaking change to existing endpoints — this is new surface only. Depends on slice 2's mail configuration and slice 1's queue worker.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds nullable `users.pending_email`
- [ ] SPA serves a page at `/auth/email-changed` reading `?status=success|cancelled|invalid|unavailable`
- [ ] Mail working (same requirement as slice 2 — two more mails join the flow)

### What it does

`POST /auth/email/change` (authenticated, `throttle:sensitive`, requires the current password) stages a new address in `pending_email`. **`users.email` is not touched.** Two mails go out: a confirmation to the new address, and a warning with a cancel link to the current one. The change lands only when the new address confirms.

**Two new public endpoints**, both signature-checked and redirecting to the SPA: `/auth/email/change/confirm/{id}/{hash}` and `/auth/email/change/cancel/{id}/{hash}`.

### Why it is built this way

Writing the new address immediately would let anyone holding a session move the account's login identity and lock the owner out silently. Staging it means the owner is warned at an address they still control, and can cancel it themselves.

### Known limitation

**Social-only accounts cannot change their email** — they have no password to re-authenticate with, and they get `422 EMAIL_CHANGE_REQUIRES_PASSWORD`. Support should expect this. Unblocking it needs a set-a-password flow for social accounts, not yet built.

### Operational notes

- Links expire after `auth.verification.expire` (60 min default). Cancelling invalidates any outstanding confirm link immediately.
- If someone else registers the pending address before it is confirmed, the confirm redirect reports `status=unavailable` and the account keeps its current address.
- Confirming sets `email_verified_at` — proving control of the new mailbox *is* verification. Identity verification (KYC) is deliberately untouched, so an agent does not lose publishing rights over a mailbox change.

### Deploy steps

`php artisan migrate`, then deploy code. The column is inert until the new endpoints are used.

---

## [2026-07-26] Auth — email verification is now required (epic #83 slice 2)

### TL;DR

**No migration** (`email_verified_at` already existed). **Mail must now actually work** — this is the platform's first outbound email, and registration is useless without it. **Breaking for API clients:** authenticated endpoints now return `403 EMAIL_VERIFICATION_REQUIRED` until the address is confirmed.

### Pre-deployment checklist

- [ ] `MAIL_MAILER` set to a real transport (**not `log`**) with working credentials, on every environment that serves users
- [ ] `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` set to real sender identity
- [ ] **`FRONTEND_URL` points at the SPA**, not at the API. Verification redirects land on `FRONTEND_URL/auth/email-verified?status=…`; if it points at the API domain the user is bounced somewhere with no page to show them
- [ ] Queue worker running (from slice 1) — the verification mail is queued, so **with no worker nobody can ever confirm an address and no account can be used**
- [ ] SPA serves a page at `/auth/email-verified` reading `?status=success|already-verified|invalid`

### Behaviour change

Accounts registered with email + password start **unconfirmed** and are locked out of the platform until they click the emailed link. Social logins are unaffected — the provider has already proved the address, and those accounts continue to be created verified.

Three endpoints stay reachable while unconfirmed, so an account is never stranded: `GET /auth/me`, the session/logout routes, and `POST /auth/email/resend` (rate-limited at `throttle:sensitive`, 5/min).

**New public endpoint:** `GET /api/v1/auth/email/verify/{id}/{hash}` — no auth, temporary signature checked in the handler, `throttle:10,1`. It redirects rather than returning JSON, because it is opened from a mail client.

### Existing accounts

Every existing row has `email_verified_at` set, so nobody is locked out by this deploy. Only accounts created from now on need to confirm.

### Failure modes to watch

- **Mail silently not sending** (`MAIL_MAILER=log`) — registrations succeed, nobody can log in past the gate, and there is no error. Send a test registration through after deploying and confirm the mail arrives.
- **Link expiry** is 60 minutes by default (`auth.verification.expire`). Users who come back later must use resend.

### Deploy steps

Set the mail env vars → deploy code → confirm the worker is running → register a throwaway account and click the link end to end. No migration.

---

## [2026-07-26] Infrastructure — notifications are now queued; **a worker is REQUIRED** (audit #32 / epic #83 slice 1)

### TL;DR

**No migration. No env var change. No API contract change.** One new operational requirement, and it is a hard one: **the deployment must run `php artisan queue:work` from now on, or users stop receiving notifications.**

### ⚠️ This supersedes a promise made in this log

The entries dated **2026-05-24** and **2026-07-26** (chat index / bounded scans) both state that notifications are synchronous and that **no queue worker is required**. As of this deploy that is **no longer true**. Do not follow those entries when provisioning an environment — they are kept for history, not for guidance.

The change is safe to make now because the worker is part of the deployment; it was correctly refused twice before, when it was not.

### Pre-deployment checklist

- [ ] A supervised `php artisan queue:work` process exists on every environment that serves users (local, test VPS, production VPS)
- [ ] `QUEUE_CONNECTION=database` is set (already the default in `.env.example`)
- [ ] `php artisan queue:restart` is part of the deploy script, **after** the code is in place
- [ ] Someone or something watches the `failed_jobs` table

### Why the worker is not optional

Notification delivery no longer happens inside the request that triggers it — it is pushed to the `jobs` table for a worker to process. With no worker running, jobs accumulate in that table and **are never delivered**. There is no error, no exception, and no failed HTTP response: the user simply never receives the notification. This is a silent failure by construction, which is why it is called out this loudly.

### Worker configuration

Run under a process supervisor (systemd or Supervisor) so it restarts on crash and on boot:

```
php artisan queue:work --queue=default --tries=3 --max-time=3600
```

`--max-time=3600` recycles the process hourly, which bounds any memory growth from a long-lived PHP process.

**`queue:restart` must run on every deploy.** A worker holds the application in memory, so without it the old code keeps processing jobs indefinitely after a release.

### Retry and failure behaviour

Each notification attempts delivery **3 times**, waiting 10s, then 60s, then 300s between attempts. After the third failure the job is written to `failed_jobs` with its exception. Inspect with `php artisan queue:failed`, replay with `php artisan queue:retry <id>` (or `all`).

Jobs are now dispatched **after** the surrounding database transaction commits (`after_commit` on the `database` connection). This prevents a worker from processing a job whose subject row has not been committed yet.

### Rollback

Revert the code. Any jobs already queued but not yet processed will remain in the `jobs` table; drain them by running a worker on the old code before rolling back further, or accept the loss of those notifications (all are informational — none carry money or state changes).

### Deploy steps

Deploy code → `php artisan queue:restart` → confirm the worker is running (`php artisan queue:monitor default`). No migration.

---

## [2026-07-26] Performance — chat inbox index + bounded scheduled scans (audit #31 / #32)

### TL;DR

**One migration to run.** No env vars, no API contract change, no client change. Notifications remain synchronous — **still no queue worker required**.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds `conversation_participants_user_id_conversation_id_index` and `conversations_updated_at_index`

### ⚠️ Index-build lock — third occurrence, review these together

This migration issues plain `CREATE INDEX` statements, **not `CONCURRENTLY`**, so each takes an `ACCESS EXCLUSIVE` lock on its table for the duration of the build.

Harmless on the current unlaunched database. **This is now the third migration carrying this caveat** — the Wave-1 concurrency migration (2026-07-07), the market_activities search index (2026-07-26), and this one. Before the first deploy onto populated data, all three should be reviewed as one piece of work and rewritten to build `CONCURRENTLY` outside a transaction.

### What was fixed

- **Chat inbox scanned an unindexed table.** Listing a user's conversations filtered `conversation_participants` by `user_id`, but the only index led with `conversation_id`, so the lookup scanned a table that grows with *total platform* conversations rather than with the user's own — the inbox got slower for everyone as the platform grew. On PostgreSQL a foreign key does not create an index.
- **Scheduled jobs read whole tables into memory.** `visits:process-confirmations` and `subscriptions:check-expiring` both loaded their entire result set before processing. A paused scheduler or a booking spike made peak memory unbounded. Both now read in bounded chunks of 200.
- **A visit row stayed locked while a notification was written.** The no-show event fired inside the row-locking transaction. It now fires after commit, so the lock is released before any listener runs.

### Operational notes

**No behaviour change to observe.** Both scheduled commands process exactly the same rows and emit the same output; only their memory profile and lock duration differ. `visits:process-confirmations` still reports the number of visits processed, and `subscriptions:check-expiring` still reports events dispatched.

**Notifications are still synchronous and still require no queue worker.** The audit recommended queueing the notification listeners; that was deliberately not done, because it would reverse the Phase 10 design decision recorded in this log on 2026-05-24 and silently stop notification delivery on any environment without a running worker. If a queue worker becomes part of the deployment, revisit it then — it is a deployment decision, not a code cleanup.

### Deploy steps

`php artisan migrate`, then deploy code. No ordering constraint — the indexes are inert until queried and the chunking works with or without them.

---

## [2026-07-26] Performance — listing browse N+1 removed, search index added (audit #29 / #30)

### TL;DR

**One migration to run.** No env vars, no API contract change, no client changes. Pure performance work — the last two `sev:high` findings from the 2026-07 audit.

### Pre-deployment checklist

- [ ] `php artisan migrate` — adds `market_activities_country_id_status_created_at_index`

### ⚠️ Index-build lock — read before deploying onto real data

`2026_07_26_153457_add_search_index_to_market_activities.php` issues a plain `CREATE INDEX`, **not `CREATE INDEX CONCURRENTLY`**, so it takes an `ACCESS EXCLUSIVE` lock on `market_activities` and blocks reads and writes to that table for the duration of the build.

Harmless on the current unlaunched database, where the table is empty and the build is instant. **This is the same caveat already recorded for the Wave-1 concurrency migration** — see the entry dated 2026-07-07. Before the first deploy onto a populated database, both should be reviewed together and rewritten to build `CONCURRENTLY` outside a transaction.

### What was fixed

- **N+1 on `currency` + `country`** — `MarketActivityResource` reads both on every item, but no list query eager-loaded them, so each row cost two extra queries. A 100-row page issued roughly 200 avoidable round-trips. Five list endpoints were affected: `/v1/listings`, `/v1/my-listings`, `/v1/visits`, `/v1/conversations`, `/v1/saved-listings`, plus the single-listing `show`. All now eager-load, and regression tests assert the query count no longer grows with row count.
- **Missing search index** — the geo-fenced browse (`status = 'active' AND country_id = ? ORDER BY created_at DESC`, applied to every guest and non-admin request) had no index to serve it. On PostgreSQL a foreign key does **not** create an index, so `country_id` was unindexed and the browse degraded to a sequential scan plus a sort as the table grew.

### Client impact

None. Response shapes are unchanged — `currency` and `country` were and remain unconditional on every listing payload. Both columns are `NOT NULL`, so these fields are guaranteed and were deliberately *not* moved behind conditional loading, which would have dropped them from the single-listing and mutation responses.

### Deploy steps

`php artisan migrate`, then deploy code. No ordering constraint between the two — the eager loads work with or without the index, and the index is inert until queried.

---

## [2026-07-26] Security — CORS tightened, tokens prefixed, deploy guard extended (audit #26 / #27 / #28)

### TL;DR

**One new env var is effectively required: `CORS_ALLOWED_ORIGINS`.** No migrations. The deploy guard now fails on two more conditions, so a deploy that previously passed may now be blocked — deliberately.

### ⚠️ Action required before the next deploy

| Variable | Required | Notes |
|---|---|---|
| `CORS_ALLOWED_ORIGINS` | Strongly recommended | Comma-separated real frontend origins, e.g. `https://app.drymhome.com,https://admin.drymhome.com`. Falls back to `FRONTEND_URL` if unset. **The deploy guard rejects `localhost`, `127.0.0.1`, `::1` and `*` here.** |
| `REVERB_APP_SECRET` | **Yes** | Must not be the `.env.example` placeholder `drim-home-secret`, and must not be empty. Generate with `php -r "echo bin2hex(random_bytes(32));"`. **The deploy guard now blocks on this.** |
| `SANCTUM_TOKEN_PREFIX` | No | Defaults to `drymh_` in config. Override only to re-brand. |

Run `php artisan app:verify-production-safety` before deploying — it now performs five checks and exits non-zero on any failure.

### Client impact — CORS is no longer permissive

`allowed_methods` and `allowed_headers` were wildcards, which made the API echo back whatever the browser requested. They are now fixed lists:

- **Methods:** `GET, HEAD, POST, PUT, PATCH, DELETE`
- **Headers:** `Accept, Authorization, Content-Type, X-Requested-With, X-XSRF-TOKEN`

**If the frontend ever sends a request header outside that list, the browser will block the call at preflight.** The resulting console error does not point back at the backend, so this is worth remembering when adding tracing, locale or feature-flag headers — the header must be added to `config/cors.php` as well.

Origins are now env-driven. `http://localhost:3001` is no longer allowed by default; developers who need it should set `CORS_ALLOWED_ORIGINS` locally (`.env.example` ships both localhost ports).

### Tokens now carry a prefix

Every newly issued Sanctum token starts with `drymh_` after the `<id>|` separator, so a leaked token is recognisable to secret scanners.

**No client change and no forced re-login.** The prefix is hashed into the stored digest and re-hashed on lookup, so tokens issued before this change keep working. Clients must continue to treat the token as an opaque string — do not parse or validate the prefix.

Abilities remain wildcard, deliberately: these are first-party SPA tokens and authorization is enforced by policies and middleware. Nothing to change client-side.

### What was actually at risk

Nothing exploitable in the shipped system. All three findings are `sev:info` and close hazards that require a *future* mistake to become real:

- A token pasted into a log, a support ticket or a public repo was indistinguishable from any other random string — no scanner could flag it.
- A credentialed CORS surface advertised verbs and headers the API does not serve, and hardcoded developer origins sat in a file that ships to production.
- `.env.example` carries a publicly-known Reverb signing secret; deployed verbatim, broadcast auth responses could be forged.

### Deploy steps

Code only. No migrations. Set `CORS_ALLOWED_ORIGINS` and a real `REVERB_APP_SECRET`, then run `php artisan app:verify-production-safety` and confirm it exits `0`.

---

## [2026-07-24] Security — login hardening: timing leak closed, brute-force budgets added (audit #23 / #24)

### TL;DR

Login no longer reveals whether an email is registered via response timing, and authentication now has real brute-force budgets. **New 429 responses on `/auth/login` and `/auth/register`.** No migrations, no env vars.

### ⚠️ Client impact — new 429s clients must handle

| Endpoint | Limit | Response |
|---|---|---|
| `POST /auth/login` | 5/min per (email + IP) | 429 + `Retry-After` |
| `POST /auth/login` | 20/min per IP | 429 + `Retry-After` |
| `POST /auth/login` | 10 **failed** attempts per 15 min per account | 422-shaped validation error with status **429**, message carries the seconds remaining |
| `POST /auth/register` | 5/min per IP | 429 + `Retry-After` |

The per-account limit returns a validation-shaped body (`errors.email`) with a **429** status, not the standard throttle body — it comes from `ValidationException::withMessages(...)->status(429)`. Clients should surface the message text, which already contains the wait time.

Previously the whole auth group shared one 10/min per-IP limit, so any client that retried login aggressively will now hit a tighter cap.

### What was fixed

- **Timing enumeration** — an unknown email skipped the bcrypt compare entirely and answered faster than a registered one, letting an attacker enumerate accounts despite identical response bodies. Login now always performs a full-cost hash comparison. Social-only accounts (no password set) leaked the same way and are covered.
- **Brute force** — the old per-IP-only cap permitted ~600 attempts/hour and was bypassed entirely by distributed sources.

### Operational note — a targeted account can be slowed

The per-account counter is what stops credential stuffing spread across many IPs. The tradeoff: someone who knows a user's email can spend that account's 10-failure budget and delay the real user by up to 15 minutes.

It is a **backoff, not a lockout** — it expires on its own, requires no admin action, and a successful login clears the counter immediately. If support reports a user locked out with the correct password, the cause is an exhausted budget; it clears within 15 minutes. Tune via `MAX_FAILED_LOGINS` / `FAILED_LOGIN_DECAY_SECONDS` in `AuthService`.

Counters are cache-backed. Production already uses a shared cache store, so budgets apply across app instances.

### Deploy steps

Code only. No migrations, no env vars.

---

## [2026-07-24] Security — profile moderation status is no longer mass-assignable (audit #22)

### TL;DR

`profiles.status` and `profiles.country_id` are removed from the model's mass-assignable set. No migrations, no env vars, no API contract change.

### What was at risk

**Nothing was exploitable in the shipped API.** `UpdateProfileRequest` never accepted either key, so `validated()` never carried them into `fill()`. This closes a *latent* privilege-escalation surface: with the columns mass-assignable, any future code path that filled a Profile from less-filtered input would have let a user set their own `status` back to `ACTIVE` and self-lift a suspension, or change `country_id` to move between listing geo-fence scopes.

Rated low precisely because it required a future mistake to become real. It's worth fixing now because the mistake it invites is silent.

### Client impact

None. No endpoint accepted these fields before, and none does now.

### Operational note

The two columns are now written only through explicit privileged paths:

- `UserModerationService::suspend()` / `reactivate()` — the admin moderation endpoints
- `AuthService::register()` and `SocialAuthService` — account creation

If a future admin tool or data importer needs to set either column, it must use `forceFill`/`forceCreate` deliberately rather than relying on mass assignment. That is the point of the change.

### Deploy steps

Code only. No migrations, no env vars.

---

## [2026-07-24] Security — typing indicator now requires participation (audit #20 / #21)

### TL;DR

`POST /conversations/{conversation}/typing` now returns **403** for callers who aren't participants in that conversation. No migrations, no env vars, no route or response-shape change.

### What was exposed

A non-participant could fire a typing indicator into a conversation they had no part in. Bounds:

- **No data disclosure.** The endpoint returns `{"status":"ok"}` and nothing else; broadcast *delivery* was already gated by `routes/channels.php`, so only genuine participants ever received the event.
- What it did allow: spoofing a "someone is typing" indicator at real participants, and using the response to confirm a conversation UUID exists (an existence oracle).
- Required authentication and a valid conversation UUID.

### Client impact

Legitimate clients are unaffected — participants still get `{"status":"ok"}` for both the `started=true` (default) and `started=false` calls. Only non-participants see the new 403. Note this also now applies to a user who has **left** a conversation: their soft-deleted participant row means `ensureParticipant` refuses them, consistent with every other conversation endpoint.

### Deploy steps

Code only. No migrations, no env vars.

---

## [2026-07-24] Security — IDOR fix in conversation creation (audit #19 / QUAL-1)

### TL;DR

`POST /conversations` no longer discloses an existing visit conversation to users who aren't a party to that visit. No migrations, no env vars, no response-shape change.

### What was exposed

When a conversation already existed for a visit, any **authenticated** user who supplied that visit's UUID received the conversation object with both participants' user data and the latest message body. Preconditions and bounds:

- Required a valid session **and** knowledge of a non-enumerable visit UUID — not a public or unauthenticated hole.
- Disclosed the conversation **envelope** only: participant identities plus the newest message. Reading the thread was still blocked by the participant check on the messages endpoint.
- Only the `visit_id` path was affected. The `market_activity_id` path was always scoped correctly.

Since the embedded users are serialised with `PublicUserResource` (the 2026-05-25 PII change), the exposed user objects carry no email or phone.

### Client impact

A non-party calling `POST /conversations` with someone else's `visit_id` now receives **403** instead of 201. Legitimate parties are unaffected: both renter and agent still get the existing conversation returned when one exists, and no duplicate row is created.

### Deploy steps

Code only. No migrations, no env vars.

---

## [2026-07-07] Wave 1 — concurrency / data-integrity backstops

*(merged to `main` 2026-07-24 as `c1ced5b`; PR #64)*

### TL;DR

One migration adds **7 PostgreSQL partial unique indexes** that make duplicate grants, duplicate KYC approvals, double-booked visits, multiple primary media and duplicate visit-conversations impossible at the database level. Service code above them now locks and re-checks. No env vars, no API contract change.

### ⚠️ Read before deploying to a populated database

`database/migrations/2026_07_07_120000_add_wave1_concurrency_constraints.php` issues plain `CREATE UNIQUE INDEX` statements with **no pre-deduplication pass**. Two consequences on a database that already has data:

1. **If any existing rows violate a new constraint, the statement fails** and the migration aborts partway — earlier indexes created, later ones not. Postgres will not silently drop the offenders.
2. The builds are **not `CONCURRENTLY`**, so each takes an `ACCESS EXCLUSIVE` lock and blocks writes to that table for the duration.

Neither matters on an empty/unlaunched database. Before a deploy onto real data, run a duplicate check for each invariant first (grants per user+campaign, `document_number_hash` among approved verifications, non-terminal visits per renter+listing, primary media per parent, conversations per visit), clean up any hits, and consider rewriting the migration to use `CONCURRENTLY` outside a transaction.

### The 7 invariants

| Index | Rule |
|---|---|
| `user_grants_user_campaign_unique` | one grant per (user, campaign) for campaign-driven sources; excludes referral + null-campaign manual grants |
| `user_grants_referral_invitee_unique` | an invitee redeems at most one referral code, lifetime |
| `user_grants_referral_inviter_pair_unique` | each (inviter, invitee) pair rewards the inviter once |
| `identity_verifications_approved_document_unique` | one identity document → at most one approved verification |
| `visits_renter_listing_active_unique` | a renter holds at most one non-terminal visit per listing |
| `media_one_primary_per_parent_unique` | at most one primary media item per parent |
| `conversations_visit_unique` | one conversation per visit |

All are partial and exclude soft-deleted rows (`media` has no soft deletes).

### Client impact

Requests that previously slipped a duplicate through under a race now get the normal domain rejection (**422** with a machine `code`) instead of creating a second row. No new status codes, no response-shape change.

### Deploy steps

`composer install` → run the duplicate check above → `php artisan migrate`. Rollback drops all 7 indexes (`down()` is `DROP INDEX IF EXISTS`).

---

## [2026-07-07] Wave 0 — dependency refresh (security patches)

*(merged to `main` 2026-07-24 as `0f5b72f`; PR #63)*

### TL;DR

Batched dependency upgrade clearing **all 24 outstanding `composer audit` advisories across 12 packages → 0**. No application code, no migrations, no env vars, no API change.

### Security patches included

- **`dedoc/scramble` RCE** — `CVE-2026-44262` (installed 0.13.17). The most serious of the set.
- **Laravel framework pre-auth CRLF** — `CVE-2026-48019` (13.3.0 → 13.19).
- symfony 8.0 → 8.1 (http-kernel HEAD method-filter bypass; mime/mailer CRLF + SMTP/header injection; routing/http-foundation/yaml/idn assorted).
- guzzle + psr7 (CRLF, host confusion, proxy downgrade), phpseclib (OID-decode DoS, AIA SSRF).

### Also changed

The two wildcard `*` version constraints (reverb, scramble) are now pinned, so installed versions are reproducible across environments.

### Deploy steps

`composer install` (lockfile changed). Nothing else.

---

## [2026-05-25] Post-audit #4 — Rate limiting

### TL;DR

API throttling added beyond `/auth`. Authenticated requests are capped at **60/min per user**; identity-verification and report submissions at **5/min per user**; the public CinetPay webhook at **60/min per IP**. Over-limit requests get **429** with the standard `Retry-After` / `X-RateLimit-*` headers. No migrations, no env vars.

### Client impact

- Clients should honour `429` + `Retry-After` (back off and retry) on the throttled endpoints. Normal usage stays well under these caps.
- `X-RateLimit-Limit` / `X-RateLimit-Remaining` headers are now present on responses from the authenticated group and the webhook.

### Notes

- Cache-backed limiter. Production already uses a shared cache store, so limits apply across app instances.
- Public browse/reference GET endpoints remain unthrottled for now (deliberate — read-only).

### Nothing to deploy beyond the code

No migrations, no env vars.

---

## [2026-05-25] Post-audit #3 — PII chat-only fix

### TL;DR

Embedded user objects in API responses no longer include contact PII. Anywhere one user is shown to another — listings, agent reviews, trust scores, visits, chat messages — the embedded user now carries only `id`, `first_name`, `last_name`, `roles`, `profile`, `created_at`. Email/phone/verification timestamps/social provider remain **only** on the caller's own record (`/api/user`, `/auth/me`, login/register, social callback) and the admin user view. No migrations, no env vars.

### ⚠️ Breaking API change (response shape)

Frontend code that read `email`/`phone`/`phone_code`/`email_verified_at`/`phone_verified_at`/`social_provider` from an **embedded** user must stop:

- `listing.user.*` and `listing.property.owner.*` (public)
- `review.reviewer.*` / `review.agent.*` (public + cross-user)
- `trustScore.user.*` (public)
- `visit.renter.*` / `visit.agent.*` (cross-user)
- `message.sender.*`, conversation `participants[].user.*` (cross-user)
- `report.reporter.*`, `auditLog.admin.*`, `verification.user.*` (admin)

Those fields are still present on the **self** payloads (`/api/user`, `/api/v1/auth/me`, `/api/v1/auth/login`, `/api/v1/auth/register`, social callback) and in the admin user-detail/list views (`AdminUserResource`). Contact between users is exchanged in-app via chat by design.

### Nothing to deploy beyond the code

No migrations, no env vars.

---

## [2026-05-25] Post-audit #2 — Auth & error standardization

### TL;DR

Error responses for client-side mistakes changed status codes. Domain-rule violations that used to return **500** now return **422** with a machine-readable `code`; authorization failures consistently return **403**; invalid/replayed OAuth callback state now returns **403** instead of 500. No migrations, no env vars.

### ⚠️ Breaking API change (status codes)

Frontend clients that branched on HTTP status for these flows must update:

- **500 → 422** for business-rule rejections: visit booking (inactive listing, own listing, duplicate, cross-country), visit cancel/confirm/dispute on a bad state, verification resubmit (already verified / pending / cooldown / max attempts / duplicate document), admin verification & report review on non-pending, dispute resolution on non-DISPUTED, self/own-listing reports, conversation on own listing, editing a non-text message. Each 422 body now includes `{ "message", "code" }`.
- **500 → 403** for authorization: cancelling/confirming a visit you're not party to, disputing as the agent, editing/deleting another user's message, acting on a conversation you're not a participant in, reviewing a visit you didn't rent.
- **500 → 403** for OAuth: `POST /auth/social/{provider}/callback` with a malformed, tampered, expired, or replayed `state` now returns 403 (`code: INVALID_OAUTH_STATE`).

Inline `Forbidden.` 403 bodies are now Laravel's standard `This action is unauthorized.` (status unchanged at 403).

### Nothing to deploy beyond the code

No migrations, no env vars. Genuine server errors (misconfiguration, unseeded reference data) still return 500 by design.

---

## [2026-05-25] Post-audit #1 — Profile update feature

### TL;DR

Users can now view and edit their own profile (`GET`/`PATCH /api/v1/profile`). Completing a profile (bio + avatar + business phone) now fires the previously-dormant `ProfileCompleted` event, which sends a notification and checks for a `profile_completed` grant campaign (none seeded yet → no grant issued).

### Migrations to run

```
php artisan migrate
```

Adds a nullable `profiles.profile_completed_at` timestamp (additive, no backfill, safe on existing rows).

### New endpoints (auth:sanctum + active)

- `GET /api/v1/profile` — own profile.
- `PATCH /api/v1/profile` — partial update of editable fields (`username`, `active_name`, `business_*`, `agency_name`, `zone_coverage`, `years_experience`, `bio`, `avatar_url`, `tz`).

### Notes

- No env vars. No breaking changes. `status`, `country_id`, and `referral_code` are intentionally not editable through this endpoint.
- Avatar **upload** (binary) is not included — `avatar_url` accepts a URL string for now.

---

## [2026-05-25] Phase 12.7 — Cross-module e2e wrap (Phase 12 closes)

### TL;DR

Test-only sub-phase: three integration tests verifying that admin actions from Phase 12 modules take effect across subsystems (suspension blocks auth; launch-promo flip changes grant/gate resolution; a muted type suppresses a real notification). **No production code, no migrations, no env vars, no API changes.**

### Nothing to deploy

This sub-phase ships only `tests/Feature/Admin/AdminCrossModuleE2ETest.php`. It closes **Phase 12 (Admin Dashboard)** — the last backend mini-phase. The backend is now feature-complete; next is the separate Nuxt admin UI + frontend integration.

---

## [2026-05-25] Phase 12.6 — Slim platform_settings

### TL;DR

Six operational limits (subscription grace, visit no-show grace, concurrent-pending cap, max booking horizon, KYC attempts + cooldown) can now be tuned at runtime via an admin API instead of a deploy. A value sits as a DB override on top of the existing config default; clear it to revert. Trust weights and security/infra config are intentionally NOT exposed.

### Migrations to run

```
php artisan migrate
```

One new table: `platform_settings`.

### Seeder to run

```
php artisan db:seed --class=PlatformSettingSeeder
```

Registers the 6 tunable keys (idempotent — `updateOrCreate` on `key`; never clobbers an existing override). **Required** so `GET /admin/settings` lists them. Each is seeded with `value = null` ⇒ the app uses the config default until an admin sets an override, so behaviour is unchanged on deploy.

### No new env vars

### New endpoints (all `auth:sanctum` + `role:admin`)

- `GET /api/v1/admin/settings` — the registry: each key with its current override `value`, `effective_value`, `is_overridden`, `value_type`, `description`.
- `PATCH /api/v1/admin/settings/{key}` — body `{value}`. Validated against the key's type; `value: null` clears the override and reverts to config. Audited (`setting.updated`).

### Behavioural change

None on deploy (all overrides start null → config defaults in force). Once an admin sets an override, the corresponding limit changes immediately (read cache is busted on write). The keys mirror config dot-paths, e.g. `PATCH /api/v1/admin/settings/visits.max_concurrent_pending {"value": 5}`.

---

## [2026-05-25] Phase 12.5 — Notification config + preferences

### TL;DR

Notification types are now a configurable registry: admins can globally disable a type, and users can mute the ones they don't want (except security-critical ones). The Phase 10 listeners now check these preferences before delivering.

### Migrations to run

```
php artisan migrate
```

Two new tables: `notification_types`, `user_notification_preferences`.

### Seeder to run

```
php artisan db:seed --class=NotificationTypeSeeder
```

Registers the 8 shipped notification types (idempotent — `updateOrCreate` on `key`). **Required**: an unseeded type still delivers (the gate is permissive for unknown types), but the admin/user preference UIs need the rows.

### No new env vars

### New endpoints

- **User:** `GET /api/v1/notification-preferences`, `PUT /api/v1/notification-preferences/{key}` (`{is_muted}`). Critical types (e.g. `login_from_new_device`) return 422 `NOTIFICATION_TYPE_NOT_MUTABLE`.
- **Admin:** `GET /api/v1/admin/notification-types`, `PATCH /api/v1/admin/notification-types/{uuid}` (`is_active`, `name`, `description`, `category`).

### Behavioural change

In-app notification delivery now respects type `is_active` + per-user mute. With the seeder run and defaults intact (all active, none muted), behaviour is unchanged from Phase 10.

---

## [2026-05-25] Phase 12.4 — Trial-grant config API

### TL;DR

Admins can now manage promotional campaigns (edit-only) and issue manual grants via API — no more tinker for flipping the launch promo. Builds on existing Phase 11 grant machinery.

### No migrations, no env vars, no breaking changes

### New endpoints (all `auth:sanctum` + `role:admin`)

- `GET /api/v1/admin/campaigns` · `GET /api/v1/admin/campaigns/{uuid}` — list/detail with grant counts.
- `PATCH /api/v1/admin/campaigns/{uuid}` — body may include `is_active`, `starts_at`, `ends_at`, and a `config` merge-patch (`{config: {days_from_signup: 45}}` etc.). Type/plan/slug are not editable. **This replaces the tinker step for activating the launch promo.**
- `POST /api/v1/admin/grants` — `{user: <uuid>, plan: <uuid>, days, reason}`. Issues a manual comp grant; reason is required (audited).
- `GET /api/v1/admin/users/{uuid}/grants` — a user's grant history.

### Ops note

Launch-promo activation is now: `PATCH /admin/campaigns/{launch-promo-agent uuid}` with `{ "is_active": true, "ends_at": "<date>" }` (and the renter one) — instead of editing the DB by hand.

---

## [2026-05-24] Phase 12.3 — Dashboard metrics overview

### TL;DR

One read-only admin endpoint returning an aggregate dashboard snapshot.

### No migrations, no env vars, no breaking changes

### New endpoint

- **`GET /api/v1/admin/metrics/overview`** (`auth:sanctum` + `role:admin`) — `{ users, queues, subscriptions, grants, revenue, generated_at }`. Revenue counts only completed payments, grouped by currency (all-time + last 30 days). Computed live per request.

---

## [2026-05-24] Phase 12.2 — User management & moderation

### TL;DR

Admins can now list/search users and moderate accounts: suspend (immediate lockout), reactivate, and assign/strip roles. Builds on the 12.1 audit log + suspension enforcement.

### No migrations, no env vars

### New endpoints (all `auth:sanctum` + `role:admin`)

- `GET /api/v1/admin/users` — `?search=`, `?role=`, `?status=active|inactive|suspended`, `?verified=0|1`, `?per_page=`.
- `GET /api/v1/admin/users/{uuid}` — detail (roles, trust, subscriptions).
- `POST /api/v1/admin/users/{uuid}/suspend` — body `{reason?}`. Sets profile `suspended` + revokes the user's tokens immediately.
- `POST /api/v1/admin/users/{uuid}/reactivate`.
- `POST /api/v1/admin/users/{uuid}/roles` — body `{role: <role uuid>}`.
- `DELETE /api/v1/admin/users/{uuid}/roles/{role uuid}`.

### Guard responses (422)

`CANNOT_SUSPEND_SELF`, `CANNOT_STRIP_LAST_ADMIN`, `CANNOT_SELF_DEMOTE` — the system can never be left without an administrator, and admins can't self-suspend or self-demote.

### No breaking changes

---

## [2026-05-24] Phase 12.1 — Admin foundations: audit log + suspension enforcement

### TL;DR

Account suspension is now **enforced** (it previously wasn't), and an append-only admin audit trail exists with a read endpoint. First leg of the admin-API phase; no moderation actions yet.

### Migrations to run

```
php artisan migrate
```

One new table: `admin_audit_logs` (append-only; uuid, admin_id, action slug, nullable morph target, jsonb metadata). No backfill.

### No new env vars

### Behavioural change (security) — note for ops

- A new `EnsureActiveAccount` (`active`) middleware now guards **every** authenticated API route. Any account whose `profiles.status` is `suspended` receives `403 { code: "ACCOUNT_SUSPENDED" }` on all authenticated calls, even with a valid token. Setting a profile to `suspended` (currently only via direct DB edit; the admin endpoint lands in 12.2) immediately locks that user out.

### New endpoint

- **`GET /api/v1/admin/audit-logs`** (`auth:sanctum` + `role:admin`) — paginated, newest-first, optional `?action=` and `?admin_uuid=` filters.

### No breaking changes for active users

---

## [2026-05-24] Phase 10.3 — New-device login + no-show triggers. Phase 10 closes.

### TL;DR

Two more notification types now fire automatically: a **security notice on login from a new device**, and a **no-show notice** to the party penalised when a scheduled visit expires unconfirmed. No new endpoints — both hang off existing flows (`POST /auth/login` and the daily `visits:process-confirmations` command).

### No migrations, no env vars

### Behavioural notes

- **New-device detection rides on active Sanctum tokens.** A user who fully logs out of a device and logs back in on it will get another "new device" notice (the device's token was deleted on logout). This is intentional for launch — it favours more security signals over fewer. Only `POST /auth/login` triggers it; registration never does.
- **No-show** notifies only the penalised party. Fires synchronously inside the penalty transaction, so it only lands if the penalty itself commits.

### No breaking changes

---

## [2026-05-24] Phase 10.2 — Notification read/list API

### TL;DR

Three new authenticated endpoints to read and clear the in-app notifications written in 10.1.

### No migrations, no env vars

### New endpoints (all `auth:sanctum`)

- **`GET /api/v1/notifications`** — `?unread_only=0|1`, `?per_page=1..100` (default 15). Returns paginated `data`/`links`/`meta` + top-level `unread_count`. Each item: `{ id, type, data, is_read, read_at, created_at }` where `type` is a stable slug (`subscription_expiring`, `dispute_resolved`, `report_resolved`, `identity_verified`, `profile_completed`, `review_milestone`).
- **`POST /api/v1/notifications/{notification}/read`** — marks one read. `404` if the id isn't the caller's own.
- **`POST /api/v1/notifications/read-all`** — marks all unread read; returns `marked_read` count.

### No breaking changes

---

## [2026-05-24] Phase 10.1 — Notification infrastructure + event listeners

### TL;DR

Domain events that previously had no side effect (subscription expiring, dispute resolved, report resolved, identity verified, profile completed, review milestone) now create in-app notifications stored in a new `notifications` table. Dispatch side only — the read/list API arrives in 10.2.

### Migrations to run

```
php artisan migrate
```

One new table: `notifications` (Laravel's standard schema — uuid PK, morph `notifiable`, `data` jsonb, `read_at`) plus a composite index `(notifiable_id, notifiable_type, read_at, created_at)`. No data backfill.

### No new env vars

In-app only at launch; no mail/SMS configuration required.

### No new endpoints

Listeners run on existing flows (admin dispute/report resolution, identity approval, review submission) and the daily `subscriptions:check-expiring` command. Notifications are written synchronously — **no queue worker required** for them to appear.

### Behavioural note

`IdentityVerified` / `ProfileCompleted` / `ReviewSubmitted` now fire a second listener each (alongside the existing grant-issuing listener). No change to grant behaviour; the new listener only writes a notification row.

---

## [2026-05-17] Phase 9.3 — User-submitted reports + admin review

### TL;DR

Users can flag scam agents / abusive renters / fake listings via `POST /api/v1/reports`. Admins triage via `GET /admin/reports` and resolve via `POST /admin/reports/{uuid}/review`. Upheld reports increment `reports_against` on the target user (or listing owner) and trigger a trust-score recompute. Phase 9 closes here.

### Migrations to run

```
php artisan migrate
```

One new table: `reports` — polymorphic on `reportable_type/id`, unique on `(reporter_id, reportable_type, reportable_id)` for idempotency. No data backfill.

### No new env vars

### New endpoints

**`POST /api/v1/reports`** — `auth:sanctum`.
- Body: `{ "target_type": "user" | "listing", "target_id": "uuid", "reason": ReportReason, "details"?: "..." }`.
- `reason` values: `scam` / `fake_listing` / `misleading` / `inappropriate` / `harassment` / `other`.
- `details` is free-text, max 2000 chars.
- `201 Created` with the report resource.
- `422` on bad target_type / reason / missing field.
- `404 REPORT_TARGET_NOT_FOUND` if the target UUID doesn't resolve.
- `500` (via `RuntimeException`) if you try to report yourself or your own listing. Phase 12's UI will wrap this into a friendlier message.
- **Idempotent**: re-submitting against the same target returns the existing row (the frontend can safely retry without dedupe logic).

**`GET /api/v1/admin/reports?status=pending&per_page=15`** — `auth:sanctum` + `role:admin`.
- Paginated list, default filter `status=pending`. Other values: `upheld` / `dismissed` / `withdrawn`.

**`POST /api/v1/admin/reports/{report_uuid}/review`** — `auth:sanctum` + `role:admin`.
- Body: `{ "status": "upheld" | "dismissed", "notes"?: "..." }`. `notes` max 2000 chars.
- `200 OK` with the updated report resource.
- `422` on invalid status (only `upheld` and `dismissed` are accepted — you cannot review-to-pending).
- `500` if the report has already been reviewed.

### Reputation effect

- **Upheld** → target user (or listing owner)'s `trust_scores.reports_against++`. Trust score recomputes immediately. Existing weight: `-3` per upheld report.
- **Dismissed** → audit row stamped (reviewer, notes, timestamp), no reputation effect. Chronic spam reporters are handled via the existing admin role-strip path — there's no separate "reporter accuracy" counter today.
- Resolution is final (no edit flow). Manual reversal: edit `reports.status` directly in DB, then re-run the recompute.

### Frontend integration notes

- The submit endpoint is idempotent — a "Report this user / listing" CTA can be safely retried. Show a "Report submitted" confirmation regardless of whether the row was newly created.
- `details` is the field where users explain the issue; `reason` is the dropdown for categorization. Surface both on admin triage; both fields are required-ish (reason mandatory, details optional but strongly encouraged).
- `ReportResource` hides `reviewer` / `reviewed_at` / `resolution_notes` from non-admin viewers — admin identities stay private to prevent retaliation.

---

## [2026-05-17] Phase 9.2 — Admin dispute resolution

### TL;DR

Admins can now resolve DISPUTED visits via `POST /api/v1/admin/visits/{visit_uuid}/resolve-dispute`. Symmetric reputation outcomes — upheld punishes the agent, dismissed punishes the renter. Audit trail in new `visit_dispute_resolutions` table.

### Migrations to run

```
php artisan migrate
```

One new table: `visit_dispute_resolutions` (visit_id, admin_id, outcome, notes, resolved_at). Unique on `visit_id` enforces one resolution per visit ever. No data backfill.

### No new env vars

### New endpoint

**`POST /api/v1/admin/visits/{visit_uuid}/resolve-dispute`** — requires `auth:sanctum` + `role:admin`.

- Body: `{ "outcome": "upheld" | "dismissed", "notes"?: "..." }` (notes max 2000 chars).
- `200 OK` with the updated VisitResource.
- `422` on invalid outcome value.
- `500` when visit isn't DISPUTED (already resolved / never disputed). Phase 12's admin UI will wrap this into a friendlier message — backend stays minimal for now.

### Outcome rules (for support / fraud investigations)

| Outcome | Visit final state | Reputation effect |
|---------|-------------------|-------------------|
| `upheld` | `CANCELLED` | `agent.disputes_lost++` (renter's claim was legitimate) |
| `dismissed` | `COMPLETED` | `renter.reports_against++` (false dispute → same counter as a third-party report) |

Resolution is final — no edit flow, no decision reversal. Manual reversal requires direct DB editing + trust recompute. Phase 12 admin dashboard will add a UI for support-driven reversals if launch data shows we need it.

### Frontend integration notes

- Surface `notes` on the moderator-facing list/detail views. Both parties' UIs do NOT see notes (private admin rationale). Phase 10 notifications will deliver the outcome + a short user-facing message; notes stay admin-only.
- The visit moves to CANCELLED or COMPLETED on resolution — refresh the visit list/detail when an admin acts.

---

## [2026-05-17] Phase 9.1 — No-show penalty mechanic

### TL;DR

Daily 02:00 UTC scheduled command (`visits:process-confirmations`) scans SCHEDULED visits past `scheduled_at + VISIT_CONFIRMATION_GRACE_HOURS` (default 24h) and applies a trust-score penalty to whichever party didn't confirm. Visit transitions to EXPIRED. The `no_show_count` field on `VisitResource` (published as hard-zero since Phase 14) now reflects real data.

### Migrations to run

```
php artisan migrate
```

One additive migration: `add_no_show_count_to_trust_scores_table` — adds `no_show_count` unsigned integer default 0 to `trust_scores`. Reversible. No data backfill.

### New env var

- **`VISIT_CONFIRMATION_GRACE_HOURS`** — integer, default `24`. Hours past `scheduled_at` a SCHEDULED visit can sit unresolved before the platform treats it as a no-show. Tune per environment if launch metrics show users need more leeway (e.g. test/staging: shorten to a few hours for QA; production: leave at 24).

### New scheduled job

`visits:process-confirmations` runs daily at 02:00 UTC (lowest-traffic window). Cron just needs `php artisan schedule:run` every minute as usual. The command is idempotent — overlapping runs are no-ops thanks to `withoutOverlapping` + per-visit row locks.

### Behavior change — VisitResource shape

`renter.no_show_count` on `VisitResource` now reflects real data. Frontend shape is unchanged; the value is just no longer always `0`. If your frontend hard-coded "0 is fine" anywhere, audit it now.

### Trust-score weight

New entry in `config/trust.php`:

```php
'weights' => [
    // ... existing ...
    'no_show' => -4,
],
```

Penalty is lighter than `disputes_lost` (`-5`) because a single no-show is forgivable; the weight compounds across repeat offenders. Tunable if launch data shows the calibration is off.

### Penalty rules (for support / fraud investigations)

| Renter confirmed | Agent confirmed | Penalty target |
|------------------|-----------------|----------------|
| ✅ | ❌ | Agent |
| ❌ | ✅ | Renter |
| ❌ | ❌ | Renter (booked the slot) |
| ✅ | ✅ | n/a — visit marked COMPLETED before scan reaches it |

A penalised visit is permanent (`status=EXPIRED`); the count is also permanent (no auto-decay yet). Manual reversal requires a support intervention: zero the relevant `trust_scores.no_show_count` and re-run recompute. Phase 12 admin dashboard will add a UI for this.

---

## [2026-05-17] Phase 11.5 — CinetPay direct subscription charge flow

### TL;DR

Users can now pay for a plan. `POST /api/v1/subscriptions/{plan_uuid}/subscribe` initializes a CinetPay charge and returns a redirect URL. CinetPay calls back to `POST /api/v1/payments/webhook` with a signed payload; we verify, reconcile, and activate `user_subscriptions` idempotently on `cinetpay_ref`. A daily 09:00 UTC scheduled command dispatches a `SubscriptionExpiring` event 3 days before expiry (Phase 10 will turn that into a notification).

### Migrations to run

```
php artisan migrate
```

One new table: `payment_transactions` — greenfield, subscription-shaped. The old table was dropped in Phase 14; this is not a re-add of the old schema (no `wallet_id`, no `visit_id`, no `idempotency_key`).

### Required env vars (existing, but worth re-confirming on deploy)

- `CINETPAY_API_KEY`
- `CINETPAY_SITE_ID`
- `CINETPAY_SECRET_KEY` — **required for webhook signature verification**. The endpoint logs an error and returns 403 when this is empty or the signature doesn't match.
- `CINETPAY_BASE_URL` — defaults to `https://api-checkout.cinetpay.com/v2`. Override to the sandbox URL on test/staging.
- `FRONTEND_URL` — used as the default return URL after the charge completes. Caller-supplied `return_url` must share the same host or it is dropped (open-redirect defense).

### New endpoints

- **`POST /api/v1/subscriptions/{plan_uuid}/subscribe`** — auth:sanctum.
  - Body: `{ "return_url"?: "https://app.example.test/subscriptions/success" }` — optional; foreign hosts are silently replaced with `FRONTEND_URL + /subscriptions`.
  - `202 Accepted` on success: `{ "data": { "payment_url": "...", "payment_transaction_id": "uuid" } }` — frontend redirects the user to `payment_url`.
  - `422 PLAN_NOT_AVAILABLE` — plan exists but is_active=false.
  - `422 PLAN_NOT_PURCHASABLE` — plan price <= 0 (free plans).
  - `422 PROFILE_COUNTRY_REQUIRED` — user has no profile or no country_id. Frontend should send the user back through onboarding.
  - `422 NO_GATEWAY_CONFIGURED` — `(country, currency)` tuple has no active gateway. Operational alert worthy.
  - `502 PAYMENT_INITIALIZATION_FAILED` — CinetPay rejected the request. The `payment_transactions` row is flipped to `FAILED` and the upstream payload is preserved in `gateway_response` for debugging.
- **`POST /api/v1/payments/webhook`** — public, named `api.v1.payments.webhook`. CinetPay must be configured to POST notifications here.
  - Requires `X-CinetPay-Signature` header — HMAC-SHA256 of the raw request body keyed by `CINETPAY_SECRET_KEY`.
  - `403` on invalid signature, missing signature, or empty secret key configuration.
  - `200 OK` for everything else, including unknown transaction IDs (so CinetPay's retry policy doesn't spam us).
  - Idempotent: a webhook for an already-`COMPLETED` payment is a no-op; a successful webhook creates at most one `user_subscriptions` row (unique-constrained on `cinetpay_ref`).
  - Amount mismatch (recorded amount ≠ gateway-reported amount) is treated as a fraud signal: payment flipped to `FAILED`, no subscription created, `Log::critical` written. Wire a critical-log alert if you have one.

### New scheduled job

`subscriptions:check-expiring` runs daily at 09:00 UTC. Scans `user_subscriptions` with `status=active` and `ends_at` in the next 3 days, dispatches a `SubscriptionExpiring` event per row. The event has no listener yet — Phase 10 will wire delivery — so for now this is a recorded event without an externalized side effect. The schedule line is in `routes/console.php`; cron just needs `php artisan schedule:run` every minute as usual.

### Frontend integration notes

- After `subscribe` returns `payment_url`, do a full-page redirect (not an in-iframe load). CinetPay's checkout page sets cookies and runs interactive flows.
- Use the configured `FRONTEND_URL` host for `return_url`; passing a foreign host is silently dropped, not 422'd, so debugging mis-configured environments only shows up in the response payload.
- After the user returns from CinetPay, the subscription may or may not be active yet depending on whether the webhook has landed. Poll `GET /subscriptions/current` for ~5–10 seconds before falling back to a "we'll email you when payment confirms" message.
- The `payment_transaction_id` returned by `subscribe` is the UUID of our internal row; useful for support cases ("my payment didn't go through, here's the ID").

---

## [2026-05-16] Phase 11.4 — Soft paywall signals + `/subscriptions/current`

### TL;DR

Backend half of the soft paywall. After a paid subscription or grant expires, users keep their features for `SUBSCRIPTION_GRACE_DAYS` (default 7) more days. The new `GET /api/v1/subscriptions/current?audience=renter|agent` endpoint returns the state the frontend needs to render the "your trial is ending" banner without anything being hard-locked yet.

### New env var

- **`SUBSCRIPTION_GRACE_DAYS`** — integer, default `7`. Window in days during which `FeatureGateService` still answers feature checks as if the expired plan were active. Tune per environment if launch metrics show the window is too short (users churn) or too long (revenue loss).

### New endpoint

- **`GET /api/v1/subscriptions/current?audience={renter|agent}`** — requires `auth:sanctum`. `audience` is required; invalid values 422.
- Response shape:
  ```json
  {
    "data": {
      "audience": {"value": "renter", "label": "Renter"},
      "effective_plan": { /* PlanResource — null if no plan and not in grace */ },
      "effective_until": "2026-06-15T12:00:00+00:00",
      "is_in_grace_period": false,
      "grace_until": null,
      "paid_plan": { /* PlanResource — null if access comes from a grant or grace */ }
    }
  }
  ```
- `effective_plan` is the plan currently granting access (active sub, active grant, OR most-recently-expired record inside the grace window).
- `effective_until` is `ends_at`/`expires_at` while active, `grace_until` while in grace.
- `is_in_grace_period=true` is the frontend's signal to render the upgrade banner.
- `paid_plan` is non-null *only* when there is a currently active paid subscription — distinguishes "Premium because they paid" from "Premium because of a launch grant".

### Frontend integration notes

- Render the upgrade banner whenever `is_in_grace_period` is true, regardless of audience.
- `effective_plan` being null means feature gates should hard-block (no active plan, no grace coverage). Treat the no-plan and post-grace states identically from the UX perspective.
- The endpoint is per-audience; for users active in both renter and agent flows, call twice (or cache the responses keyed by audience).

### No migrations

Schema unchanged from 11.3. The grace logic is computed at query time against existing `user_subscriptions.ends_at` and `user_grants.expires_at` columns.

### Behavior change — `can()`/`limit()` during grace

`FeatureGateService::can()` and `limit()` now return as if the plan were active during the grace window. Anything that called the gate service directly (no callers outside the service today, but the surface area is now public-shaped for 11.5+) needs to be aware that "yes" can mean "yes, but in grace" — query `isInGracePeriod()` if the caller needs to distinguish.

---

## [2026-05-15] Phase 14 — Concurrent-booking throttle (final Phase 14 commit)

### TL;DR

A renter can hold at most `VISIT_MAX_CONCURRENT_PENDING` visits in PENDING or SCHEDULED state at once. Default is 3. Trying to book past this returns `429 TOO_MANY_PENDING_VISITS`. Third and final agent-protection mitigation replacing escrow's role — Phase 14 is now complete.

### New env var

- **`VISIT_MAX_CONCURRENT_PENDING`** — integer, default `3`. Cap on concurrent pending+scheduled visits per renter. Configurable per environment if launch metrics show 3 is too tight or too loose.

### API change (new error response)

- **`POST /api/v1/visits`** — when the renter already holds at-or-above the threshold:
  - HTTP `429 Too Many Requests`
  - `{message: "You have too many pending visit requests (limit: 3). Resolve one before booking another.", code: "TOO_MANY_PENDING_VISITS"}`
  - Slot is freed when an existing visit transitions to CANCELLED, COMPLETED, EXPIRED, or DISPUTED.

### Frontend integration notes

- Branch on `code === 'TOO_MANY_PENDING_VISITS'` rather than parsing the message — the threshold number is interpolated into the message and may change per environment.
- Recommended UX: surface a list of the renter's existing pending visits with a "cancel" CTA, then allow retry.

### No migrations, no scheduled-job changes

### Test suite

321 → 327 tests / 806 assertions, all green. Six new throttle tests cover the threshold, the count of SCHEDULED visits, slot reopening on cancel + complete, and per-renter scoping.

### Why

Escrow's economic friction implicitly discouraged renters from spamming agents with bookings they wouldn't follow through on. Without escrow, a cap on concurrent pending requests serves the same purpose at zero cost to the renter (still gets generous headroom) and zero risk to the agent (won't get drowned in fake requests from one user). KYC gate + trust signals + this throttle together replace escrow's three implicit protections.

### Phase 14 status

Complete. Next mini-phase: Phase 11 — Subscriptions + Feature Gating + Trial System (launch revenue floor).

---

## [2026-05-15] Phase 14 — Renter trust signals on agent's visit view

### TL;DR

When an agent fetches a visit (single or list), the response now includes `renter.trust_score`, `renter.completed_visits_count`, `renter.no_show_count`, and `renter.identity_verified` so the agent can evaluate the renter before confirming. The renter never sees this enriched shape on their own visit responses. Second of three agent-protection mitigations replacing escrow's pre-screening role.

### API change (additive — backward-compatible for renters; new fields for agents)

- **`GET /api/v1/visits/{uuid}`** (agent view) — `data.renter` now includes:
  - `trust_score` — decimal:2 string (e.g. `"72.50"`) or `null` if the renter has no trust record yet. Matches the format used by `GET /api/v1/trust-scores/{user}`.
  - `completed_visits_count` — integer.
  - `no_show_count` — integer. Always `0` until Phase 9's no-show mechanic lands; the field is wired now so the contract is stable across phases.
  - `identity_verified` — boolean.
- **`GET /api/v1/visits/{uuid}`** (renter view) — `data.renter` shape unchanged. The four trust-signal keys are absent.
- **`GET /api/v1/visits` and `GET /api/v1/visits?role=agent`** — same enrichment per row when the authenticated user is the visit's `agent_id`.

### No migrations, no env vars, no scheduled-job changes

### Eager-loading

The controller now eager-loads `renter.trustScore`, `renter.latestVerification`, and a `completed_visits_count` subquery on every visit fetch — regardless of viewer. Resource layer decides exposure. One extra JOIN and one subquery per request; negligible at expected scale.

### Test suite

317 → 321 tests / 795 assertions, all green. Four new tests cover both perspectives (agent sees signals; renter does not; list endpoint; null trust_score for new renters).

### Why

With escrow gone, agents need other ways to evaluate incoming visit requests. The renter's reputation (trust score, completed-visits history, ID verification status) becomes the primary signal. The renter is intentionally not shown their own score to keep the signal tamper-resistant (the public `/api/v1/trust-scores/{user}` endpoint still exists for any user to look up another user's score, but the renter's visit lifecycle never reminds them of their number).

---

## [2026-05-15] Phase 14 — KYC gate on visit booking

### TL;DR

`POST /api/v1/visits` now requires the renter to have an APPROVED identity verification. Unverified or pending-verification users get a `403` with `{message: "Identity verification required.", code: "IDENTITY_VERIFICATION_REQUIRED"}`. This is the first of three agent-protection mitigations replacing escrow's role (trust signals + concurrent-booking throttle come next).

### API change (breaking — frontend coordination required)

- **`POST /api/v1/visits`** — gated by `verified.id` middleware. Renters without an `APPROVED` IdentityVerification record receive:
  - HTTP `403`
  - `{message: "Identity verification required.", code: "IDENTITY_VERIFICATION_REQUIRED"}`
  - Frontend should branch on the `code` field (machine-parsable) rather than the human-readable `message`. Recommended UX: redirect the renter to the verification flow with a return-after-success destination back to the booking screen.

### Middleware change (additive — backward-compatible)

The existing `EnsureIdVerified` middleware (alias `verified.id`) now adds a `code: IDENTITY_VERIFICATION_REQUIRED` field to its 403 response body. The `message` text is unchanged, so existing consumers that key on `message` keep working. Other routes already using this middleware (`POST /api/v1/reviews`) inherit the new code field automatically.

### No migrations, no env vars, no scheduled-job changes

### Test suite

315 → 317 tests / 777 assertions, all green. Two new gate tests added (unverified renter → 403, pending-verification renter → 403).

### Why

Replaces escrow's deterrent against fake-renter scams. With no platform-held funds to dispute, the friction shifts to "you can't book a visit until you've proven who you are." Synergy with the upcoming trial-grant system (Phase 11): verifying ID will also unlock an action-earned grant, so the gate becomes an upgrade incentive rather than just a tax.

---

## [2026-05-15] Phase 14 — Drop wallet/escrow schema

### TL;DR

Five reversible migrations remove the orphaned financial tables and visit columns left behind by the previous commit. After this commit, `php artisan migrate:fresh` returns a clean schema with zero wallet/escrow remnants. Pair this with `83efc3b` + `c74fbce` for the full "dismantle financial stack" deploy unit — do not deploy the previous two without this one.

### Migrations to run (in order; all reversible)

1. `2026_05_15_120547_drop_escrow_columns_and_currency_from_visits` — drops `visits.escrow_status`, `escrow_deadline_at`, `currency_id` columns + the `[status, escrow_deadline_at]` index + the FK constraint on `currency_id`.
2. `2026_05_15_120548_drop_payment_transactions_table` — drops the whole table. Phase 11 will introduce a fresh `payment_transactions` schema sized for subscription charges.
3. `2026_05_15_120549_drop_wallet_transactions_table` — drops the append-only ledger table.
4. `2026_05_15_120550_drop_wallets_table` — drops the wallets table. Order matters: must run after the two FK-dependent tables above are dropped.
5. `2026_05_15_120551_drop_currency_visit_fee_bounds_table` — drops the platform fee-bounds enforcement table.

### Data loss

All four dropped tables and the three dropped columns. Pre-launch — no production data to migrate.

### Removed seeders

- `CurrencyVisitFeeBoundSeeder` (table is gone). Dropped from `DatabaseSeeder::run()` and from the auto-seed list in `tests/Pest.php`.

### Removed validation rule (frontend behavior change)

- `App\Rules\WithinVisitFeeBounds` is gone. `POST /api/v1/listings` and `PUT /api/v1/listings/{listing}` now accept any non-negative numeric `visit_fee`. Frontend can drop any "fee must be between X and Y" copy — replace with informational hint text if desired (visit_fee is now settled off-platform).

### Test suite

315 tests / 772 assertions, all green (down from 321 — 6 fee-bounds-validation tests removed along with the rule).

### Reversibility

Each migration's `down()` recreates the table/column with its cumulative pre-drop schema. `php artisan migrate:rollback --step=5` was exercised locally and rolls back cleanly. Be aware: the recreated tables come back empty (no data backup), so rollback is structurally reversible but not data-preserving.

### Deploy notes

Safe to deploy together with `83efc3b` + `c74fbce` as one unit. After deploy, run `php artisan schedule:list` and confirm only `geoip:update` remains scheduled.

---

## [2026-05-15] Phase 14 — Financial stack dismantled

### TL;DR

The wallet, escrow, and booking-payment infrastructure is now gone from the codebase. Visit booking is pure scheduling — no funds move through the platform. The database tables (`wallets`, `wallet_transactions`, `payment_transactions`, `currency_visit_fee_bounds`, plus several `visits` columns) are NOT yet dropped; they'll be removed in the next migration commit. Routes, queues, env vars, and API shapes have changed materially — frontend and ops coordination required before deploying.

### No migrations in this commit

Schema drops land in the next Phase 14 commit (Task #2: "Drop wallet/escrow schema"). Until then the tables sit unused.

### Removed env vars

- `VISIT_ESCROW_DEADLINE_HOURS` — escrow deadline no longer exists
- `VISIT_PAYMENT_TIMEOUT_MINUTES` — gateway booking timeout no longer applies (no gateway booking)

### Removed routes (breaking — frontend must drop these calls)

- `GET /api/v1/wallet/balance`
- `GET /api/v1/wallet/transactions`
- `POST /api/v1/wallet/top-up`
- `POST /api/v1/wallet/withdraw`
- `POST /api/v1/payments/webhook` (the CinetPay webhook — Phase 11 will reintroduce a new webhook for subscription charges)

### Changed API shapes (breaking — frontend coordination required)

- **`POST /api/v1/visits` request**: the optional `payment_method` and `return_url` fields are dropped. Sending them is now an unprocessable-entity validation error (Laravel rejects unknown fields only when explicitly validated, but the schema reduction means they're silently ignored — clients should stop sending them to keep the diff clean).
- **`POST /api/v1/visits` response**: envelope is now `{ data: <visit>, message }` again. The `data.payment` block and the inner `data.visit` nesting from Phase 5.6 are gone.
- **`VisitResource`**: drops `escrow_status` and `escrow_deadline_at` fields.
- **`GET /user`**: no longer eager-loads `wallet` (the relationship is gone).

### Removed scheduled jobs

- `escrow:process-deadlines` (15-minute cadence)
- `visits:cancel-abandoned-payments` (5-minute cadence)

`routes/console.php` keeps only `geoip:update` (Tuesdays at 03:00). Confirm via `php artisan schedule:list` after deploy.

### Removed enums and constants

PHP enums removed (only relevant if any external integration references their string values via API): `WalletTransactionType`, `EscrowStatus`, `BookingPaymentMethod`, `PaymentMethod`, `PaymentStatus`. `VisitStatus::AWAITING_PAYMENT` case removed; any UI translation key for it can be deleted.

### Test suite shrinkage

378 tests → 321 tests (57 wallet/escrow tests removed). All 321 green at `php artisan test --compact`.

### Why

See `plan/context.md` 2026-05-15 entry. The platform no longer touches transactional money — visit fees move directly between renter and agent off-platform; the agent-protection role previously played by escrow is replaced by KYC + trust signals + concurrent-booking throttle in the next three commits.

### Deploy notes

This commit alone is **not** production-deployable — the schema still has orphan tables (`wallets`, `wallet_transactions`, `payment_transactions` etc.) that no code reads but the migration test would catch. Ship the schema-drop commit (next) together with this one.

---

## [2026-05-15] Phase 14 PREFACE — Strategic pivot to Pure SaaS

### TL;DR

No code changes in this commit. Documentation and memory updated to reflect that subsequent Phase 14 commits will **remove the wallet, escrow, and visit-fee processing infrastructure entirely** as part of a strategic pivot to a Pure SaaS architecture (the platform no longer touches transactional money). Heads-up so that anyone reviewing the upcoming PR diffs understands the why before they see the deletions.

### What's coming in subsequent Phase 14 commits

- **Code deletions**: `app/Services/Wallet/`, `app/Services/Visit/EscrowService.php`, `app/Services/Visit/BookingPaymentService.php`, `WalletController`, related models, enums, tests.
- **Schema changes**: `wallets`, `wallet_transactions`, `currency_visit_fee_bounds` tables dropped via reversible migrations. `visits` loses `escrow_status`, `escrow_deadline_at`, `currency_id` columns. `payment_transactions` loses `visit_id` FK and the `visit_booking`/`topup` purpose enum values (will be reintroduced in Phase 11 with `subscription_charge`).
- **Behavior changes**: visit booking no longer accepts a `payment_method`; no funds move; renter and agent coordinate the visit fee off-platform via mobile money. `visit_fee` field on `market_activities` becomes informational only.
- **New gates**: booking now requires `identity_verified=true` (returns `403 IDENTITY_VERIFICATION_REQUIRED` otherwise). New env var `VISIT_MAX_CONCURRENT_PENDING` (default 3) limits concurrent pending visits per renter.
- **Removed routes**: all `/api/v1/wallet/*` endpoints. `POST /api/v1/visits` response envelope drops the `payment` field — returns `{ data: { visit } }`.
- **Removed scheduled job**: `visits:cancel-abandoned-payments` (no more abandoned-payment state). `escrow:process-deadlines` renamed to `visits:process-confirmations` (still runs, but emits reputation events instead of refunds).
- **Trust signals**: `VisitResource` now exposes `renter.trust_score`, `renter.completed_visits_count`, `renter.no_show_count`, `renter.identity_verified` when serialized for the agent.

### No migrations to run for THIS commit

This is a docs-only commit. Migrations land in subsequent Phase 14 commits — full migration list will be in those entries.

### No new env vars for THIS commit

`VISIT_MAX_CONCURRENT_PENDING` will be introduced in Task #7 of Phase 14.

### Why

User consulted attorneys about Cameroonian regulatory risk. Even technically-compliant practices leave attack surface for bad-faith actors. Pivot to Pure SaaS makes the platform structurally incapable of being framed as a financial intermediary. See `plan/context.md` 2026-05-15 entry for full reasoning.

---

## [2026-05-14] Phase 5.6 — Booking via gateway

### TL;DR

Renters can now fund a visit booking directly through the payment gateway in a single user-perceived action (instead of "top up wallet, then book"). One additive migration. One new env var with a sensible default. Booking response shape changes — frontend coordination required. New scheduled job runs every 5 minutes.

### Migrations

In order:
- `2026_05_14_155520_add_purpose_and_visit_id_to_payment_transactions` — adds `purpose` (default 'topup') and nullable `visit_id` FK. Reversible. Existing rows get `purpose='topup'` automatically (column default).

### New env vars

- **`VISIT_PAYMENT_TIMEOUT_MINUTES`** — minutes a visit can sit in `awaiting_payment` before the cleanup job cancels it. Default 30. Should track the gateway session lifetime; CinetPay's checkout window is around 30 min.

### New scheduler entry

`visits:cancel-abandoned-payments` runs every 5 minutes via `routes/console.php` with `withoutOverlapping`. Fires on the existing scheduler infrastructure (already running for `escrow:process-deadlines` and `geoip:update`).

### Breaking API changes (frontend coordination required)

- **`POST /api/v1/visits` request** accepts a new optional field `payment_method` with values `wallet` (default) or `gateway`, plus an optional `return_url` (used only on the gateway path). Clients not sending `payment_method` keep working unchanged.
- **`POST /api/v1/visits` response** envelope shape changed:
  - **Before:** `{ data: <visit> }`
  - **After:**  `{ data: { visit: <visit>, payment: null | { url, transaction_uuid, expires_at } } }`
  - On the wallet path, `data.payment` is `null` — same flow as before, just one extra layer of nesting.
  - On the gateway path, `data.visit.status === 'awaiting_payment'`, `data.payment.url` is the CinetPay redirect URL, and the frontend should redirect the renter there. After completion (webhook fires), the visit transitions to `pending`/`paid`. The frontend should poll `GET /api/v1/visits/{uuid}` after the renter returns or subscribe to a future Reverb channel.
- **New `VisitStatus` value `awaiting_payment`** — visits in this state are pre-payment; the listing slot is held but funds haven't moved yet.

### Behavior change on visit cancellation

`POST /api/v1/visits/{uuid}/cancel` now also accepts visits in `awaiting_payment` (renter or agent can cancel the in-flight booking). No escrow refund happens (none was held); the linked PaymentTransaction is marked `cancelled`.

### Late-webhook semantics

If a CinetPay webhook arrives after the cleanup job has cancelled the visit (renter completed payment past the 30-min timeout), the wallet credit still lands but the funds stay on the renter's wallet — they're not auto-refunded. Closed-loop refund of the renter's unused balance lands in **D3** (next phase). For pilot/launch, surface a "request refund" CTA in the UI for these cases.

### Deploy sequence

1. `composer install --no-dev`
2. `php artisan migrate`
3. Confirm scheduler is running (`php artisan schedule:run` cron entry already in place from earlier phases)
4. (Optional) set `VISIT_PAYMENT_TIMEOUT_MINUTES` if you want a value other than 30

### Verification post-deploy

- Book a visit with `payment_method=gateway` from a CinetPay test account → response should include `data.payment.url`. Visit row in DB should be `awaiting_payment`. After completing the test payment, webhook should flip it to `pending`/`paid` and the renter wallet should net to zero (credit + escrow debit).
- Book without `payment_method` → wallet path runs unchanged, `data.payment` is null.
- Force-fail a booking by closing the gateway tab; wait 30+ min; confirm cleanup cancels it (or run `php artisan visits:cancel-abandoned-payments` manually to verify).

### Test status

378 tests / 956 assertions green at commit time.

---

## [2026-05-14] Phase 5.5 Commit C — Country inference + listing geo-fence + register flow

### TL;DR

Adds phone + IP-based country inference at registration, geo-fences public listing discovery to the viewer's country, and rejects cross-country bookings. No new migrations. No new env vars beyond Commit A's MaxMind creds. One new Composer package. Frontend should consume a new top-level `requires_country_confirmation` field on the register response and prompt the user to confirm when true.

### Migrations

None. All schema for this work landed in Commits A and B.

### Composer

Adds `giggsey/libphonenumber-for-php:^9.0`. Standard `composer install --no-dev` will pull it on deploy.

### Env vars

No new vars. The `MAXMIND_*` vars from Commit A continue to drive the IP-fallback branch. Without `MAXMIND_LICENSE_KEY` set, the boot guard already refuses to start in non-local environments. Without the `.mmdb` file on disk (downloaded by `php artisan geoip:update`), IP inference silently returns null and registration falls back to phone or CM default — no failures, just lower-confidence answers.

### Breaking API changes

- **`POST /api/v1/auth/register` response** now includes a new top-level boolean `requires_country_confirmation`. It is `true` only when the country was resolved from the request IP (the lowest-confidence path). Frontend should read this and prompt the user to confirm or change the country before letting them act on it. False on explicit, phone-derived, and CM-default branches.
- **`GET /api/v1/listings` and `GET /api/v1/listings/map`** are now geo-fenced. Behavior by viewer:
  - **Authenticated admin** — sees all countries (no fence).
  - **Authenticated non-admin** — sees only listings in `profile.country_id`.
  - **Guest with resolvable IP** — sees only listings in the IP-inferred country.
  - **Guest with unresolvable IP** — no fence (fallback to current behavior). This includes private IPs in dev / test environments.
  - `GET /api/v1/listings/{listing}` (single fetch) is NOT geo-fenced. Share links across countries keep working.
- **`POST /api/v1/visits`** now rejects with a 500-class error when the renter's profile country does not match the listing's country. Message: `"You cannot book a visit for a listing in a different country."`

### Deploy sequence

1. `composer install --no-dev`
2. No `php artisan migrate` needed (schema unchanged).
3. Ensure `php artisan geoip:update` has been run at least once if you want the IP-fallback branch to fire on this environment. Already scheduled weekly via Commit A.

### Verification post-deploy

- Register a user with `phone_code=+237` and a 9-digit Cameroon mobile → response `requires_country_confirmation` should be `false`, user's `profile.country.iso_code` should be `CM`.
- Hit `GET /api/v1/listings` as an unauthenticated request from a non-CEMAC IP (or from a private IP in dev) and inspect the result count vs. what the admin sees.

### Test status

371 tests / 926 assertions green at commit time.

---

## [2026-04-27] Phase 5.5 Commit B — Wallet refactor + market_activities currency/country/visit_fee + profiles country_id

### TL;DR

Threads currency + country context through the wallet, payment, visit, and listing domains. Six new migrations (all reversible). No new env vars. Frontend will need updates: currency is now an object on every resource, listings now require `visit_fee` and optionally `currency_iso_code` / `country_iso_code` at create time, register accepts an optional `country_iso_code`. The `wallet` block on the user resource is gone — clients should fetch `/api/v1/wallet/balance` instead.

### Migrations (6, all additive + reversible)

In order:
- `2026_04_27_100000_add_currency_id_to_wallets`
- `2026_04_27_100001_migrate_wallets_to_per_currency_unique` — drops unique on `wallets.user_id`, adds unique `[user_id, currency_id]`, drops the legacy `currency` string column
- `2026_04_27_100002_add_country_currency_visit_fee_to_market_activities` — drops legacy `currency` string column on listings
- `2026_04_27_100003_add_country_id_to_profiles`
- `2026_04_27_100004_add_currency_id_to_payment_transactions` — drops legacy `currency` string column
- `2026_04_27_100005_add_currency_id_to_visits` — drops legacy `currency` string column

Each migration runs a defensive `UPDATE ... SET currency_id = (SELECT id FROM currencies WHERE iso_code = '<XAF>')` before flipping the new column to NOT NULL, so they're safe against any future re-run that hits non-empty tables. On a fresh DB the backfill matches zero rows — harmless.

**Pre-launch:** dev DB was `migrate:fresh --seed`'d during development. Production has never had data, so first deploy is plain `php artisan migrate` then `php artisan db:seed --class=DatabaseSeeder` (seeders remain idempotent from Commit A).

### No new env vars

Cleanup only:
- **Removed** `VISIT_FEE` and `VISIT_CURRENCY` from `config/visits.php`. Per-listing `visit_fee` is agent-set at listing creation, validated against `currency_visit_fee_bounds` (XAF: 1000 min / 10000 max / 3000 default; admin-tunable in DB).
- `VISIT_MAX_SCHEDULE_DAYS` and `VISIT_ESCROW_DEADLINE_HOURS` retained.

### Breaking API changes (frontend coordination required)

These are intentional, pre-launch — no backwards-compatibility shims.

- **`currency` is now an object, not a string**, on every resource:
  - `WalletResource.currency = { iso_code, symbol, decimal_places }` (was `"XAF"`)
  - Same on `MarketActivityResource`, `VisitResource`, `PaymentTransactionResource`
- **`MarketActivityResource` now exposes**:
  - `country = { iso_code, name }`
  - `visit_fee` (string, decimal:2)
- **`UserResource.wallet` is removed.** Clients fetch the user's default-currency wallet via `GET /api/v1/wallet/balance`.
- **`UserResource.profile.country = { iso_code, name }`** (new, when profile is loaded)
- **Register endpoint** (`POST /api/v1/auth/register`) accepts optional `country_iso_code` (string, size 2). Defaults server-side to `CM` until Commit C wires phone/IP-based inference. No new field is required from existing clients.
- **Listing create** (`POST /api/v1/listings`) requires:
  - `visit_fee` (numeric, within currency bounds — fails with `VISIT_FEE_OUT_OF_BOUNDS`)
  - `country_iso_code` (optional — defaults to agent's profile country)
  - `currency_iso_code` (optional — defaults to country's default currency)
- **Listing update** (`PATCH /api/v1/listings/{id}`) accepts the same three as `sometimes`.

### Behaviour changes worth knowing

- **Wallets are no longer pre-created at registration.** First top-up via `POST /api/v1/wallet/top-up` or first visit booking lazily creates the wallet in the user's default-country currency. `GET /api/v1/wallet/balance` will lazily create on first hit too — clients see balance `"0.00"` for new users.
- **Visit fee is server-only at booking.** The renter does NOT submit the fee in the booking POST; the server reads it from the listing. If an agent edits the fee while the renter is on the booking page, the renter could see a different debit than expected — recoverable via the dispute flow (Phase 9). Frontend can mitigate by re-fetching the listing on click before submitting.
- **Payment gateway routing is now resolver-driven.** `PaymentService::initializeTopUp` resolves the gateway through the `country_currency_gateway` pivot. Today only CinetPay is wired (CEMAC × XAF). Adding a new gateway in the future is a pivot row + a `match` arm in `PaymentService` — no public API changes.
- **CinetPay `customer_country` field** is no longer hardcoded `'CM'` — it's the user's profile country ISO. For all CEMAC users on launch this is `'CM'` so behaviour is unchanged in practice.

### New error codes

- `VISIT_FEE_OUT_OF_BOUNDS` — 422, on listing create/update when fee is outside `currency_visit_fee_bounds`
- `NO_GATEWAY_CONFIGURED` — 422, on top-up when no active gateway is configured for the user's `(country, currency)` tuple. Should not fire in production with the current CEMAC seed; will surface when a new market is opened without the matching pivot row.

### Test suite

333 → 350 tests, 821 → 878 assertions, all green. Pint clean.

### Deploy checklist

1. `php artisan migrate` — runs all 6 new migrations
2. No new env vars to provision
3. No first-time install steps required (unlike Commit A's GeoIP seed)
4. Confirm scheduled tasks unchanged: `php artisan schedule:list` should still show `geoip:update` weekly Tuesday 03:00 (Commit A artefact)
5. Frontend release should be coordinated — currency object shape and the new `visit_fee` field on listing create are breaking

---

## [2026-04-26] Phase 5.5 Commit A — Reference data + MaxMind plumbing

### Required env additions

- `MAXMIND_ACCOUNT_ID` — numeric account ID from MaxMind portal. Required outside local/testing.
- `MAXMIND_LICENSE_KEY` — license key generated in *Account → Manage License Keys*. Required outside local/testing. Boot fails fast if missing.
- `MAXMIND_GEOIP_EDITION_ID` — defaults to `GeoLite2-Country`.
- `MAXMIND_GEOIP_DB_PATH` — defaults to `storage/app/private/geoip/GeoLite2-Country.mmdb`. Override only if a different path is required.

### Per-environment provisioning

1. Sign in to https://www.maxmind.com/en/account
2. *Manage License Keys* → *Generate new license key*. Name it `drim-home-test` for staging or `drim-home-prod` for production.
3. Copy the Account ID (numeric) and License Key (alphanumeric) into the environment's secrets store. The license key is shown once.
4. Set the env vars above. Boot guard will throw `RuntimeException: MAXMIND_LICENSE_KEY must be set in non-local environments` if missing.

### First-time install

After the deployment lands and migrations have run:

1. SSH to the host
2. `php artisan geoip:update` — downloads ~9.4 MB tarball from MaxMind, extracts, atomically installs `.mmdb` to `storage/app/private/geoip/`
3. Verify: `ls -lh storage/app/private/geoip/GeoLite2-Country.mmdb` should show ~9 MB. Tail the app log for the `GeoIP database updated` entry.
4. The scheduled task takes over from there — confirm with `php artisan schedule:list` (should show `php artisan geoip:update` weekly Tuesday 03:00).

### Migrations

Six new tables, all forward-only and additive:

- `currencies`
- `countries`
- `country_currency` (pivot)
- `payment_gateways`
- `country_currency_gateway` (triple pivot)
- `currency_visit_fee_bounds`

No backfill of existing rows in this commit — the foreign keys are introduced on `wallets`, `profiles`, and `market_activities` in Commit B.

### Seed data

After migrations:

1. `php artisan db:seed --class=DatabaseSeeder` — idempotent. Seeds 5 currencies, 6 CEMAC countries, 3 payment gateways, 6 country/currency/gateway pivot rows, 1 fee-bounds row (XAF: 1000 / 10000 / 3000).
2. **Pre-launch only**: `migrate:fresh --seed` is acceptable in non-prod environments. Production has never had data — first-deploy will be `migrate` + `db:seed` from scratch.

### Latent bug fixes shipping in this commit

`DatabaseSeeder` had the `WithoutModelEvents` trait which silently disabled `HasUuid::bootHasUuid()` (the `creating` event hook that populates the `uuid` column). Any `Model::updateOrCreate(...)` seeder call would have failed with a NOT NULL violation on `uuid` if `migrate:fresh --seed` had been run after the UUID migration landed. The trait is now removed and `PropertyTypeSeeder` + `AmenityCategorySeeder` were refactored from raw `DB::table()->insert()` to `Model::updateOrCreate(...)`. No deployment action — the fix is implicit in this commit.

### Breaking changes

None.

### Pre-deploy checklist

- [ ] MaxMind license key generated for the target environment
- [ ] `MAXMIND_ACCOUNT_ID` and `MAXMIND_LICENSE_KEY` set in env
- [ ] Run migrations
- [ ] Run seeders
- [ ] Run `php artisan geoip:update` once manually
- [ ] Verify `php artisan schedule:list` shows `geoip:update`
- [ ] Confirm the OS-level cron / systemd timer is invoking `php artisan schedule:run` every minute (this is the `escrow:process-deadlines` mechanism — same setup applies)

---

## [2026-04-26] Auth Hardening (D4 + D1 + D5)

### Required env additions

- `VERIFICATION_HASH_PEPPER` — **REQUIRED in non-local/non-testing environments**. 64-char hex string (`bin2hex(random_bytes(32))`). Boot fails fast if missing. Never rotate without a rehash plan; the hash is deterministic and rotation invalidates duplicate detection on existing rows.
- `SANCTUM_TOKEN_TTL_MINUTES` — defaults to 43200 (30 days). Sanctum tokens older than this are rejected by the guard.
- `OAUTH_STATE_TTL_SECONDS` — defaults to 600 (10 minutes). Bounds the time between `/redirect` and `/callback` for social auth.
- `OAUTH_ALLOWED_REDIRECT_URIS` — comma-separated list. Reserved for future use (when the SPA passes a `return_to` URL); not enforced today.

### Repointed env values

- `GOOGLE_REDIRECT_URI`, `FACEBOOK_REDIRECT_URI`, `APPLE_REDIRECT_URI` — now point to `${FRONTEND_URL}/auth/{provider}/callback` instead of the Laravel callback. **The OAuth client redirect URIs registered with each provider must be updated to match.**

### Breaking API changes

- `POST /api/v1/auth/social/{provider}/callback` — was `GET`, now `POST`. Accepts JSON `{code, state, device_name?}`. The provider no longer redirects the browser to Laravel; it redirects to the Nuxt callback page, which POSTs back to Laravel.
- `POST /api/v1/auth/login` — no longer revokes other tokens for the user. Existing sessions persist across new logins.
- Login responses now reflect a per-device token (token name = `device_name` if provided, else `User-Agent`, else `unknown-device`).

### New endpoints (auth:sanctum)

- `GET    /api/v1/auth/sessions`
- `DELETE /api/v1/auth/sessions/{id}`
- `POST   /api/v1/auth/logout-everywhere`

### Email-collision flow change

- Social-login callbacks where the provider's email matches a local account that has not yet linked the provider now return `422 EMAIL_EXISTS_REQUIRES_LINK { email, provider }`. The frontend must surface a "log in with password to link" flow.

### Migrations

- None.

### Pre-deploy checklist

1. Generate and set `VERIFICATION_HASH_PEPPER` per environment.
2. Set `SANCTUM_TOKEN_TTL_MINUTES`, `OAUTH_STATE_TTL_SECONDS`.
3. Update Google / Facebook / Apple OAuth client redirect URIs to the Nuxt callback URLs.
4. Confirm SPA OAuth flow updated to POST `{code, state}` to Laravel callback.

---

## [2026-04-20] Pre-Phase 9 Security Audit

**Scope:** Security + optimization fixes across Phases 1–8 + 13.

### Breaking API changes

- **`POST /api/v1/visits`** — no longer accepts `visit_fee` in the request body. Fee is now platform-wide via config. Frontend must stop sending `visit_fee`.
- **`POST /api/v1/visits`** — `scheduled_at` is now capped at 90 days in the future (configurable). Requests beyond the window return 422.
- **`GET /api/v1/visits/{visit}`** — non-participants now receive 403 instead of 200. Anyone who was using this endpoint without being the renter/agent needs to be audited.
- **`GET /api/v1/reviews/{review}`** — non-participants viewing *hidden* reviews now receive 403. Visible reviews still return 200 to any authenticated user.
- **`POST /api/v1/conversations/{conversation}/messages`** — `file` uploads now rejected unless MIME matches the declared `type`: IMAGE (image/*), VOICE_NOTE (audio/*), FILE (pdf/doc/docx/txt/common images).
- **Social login callback** (`GET /api/v1/auth/social/{provider}/callback`) — if the incoming email matches an existing *unverified* local account, the callback now returns a `RuntimeException` asking the user to sign in with password first. Previously silently linked.

### Migrations to run

None — no schema changes in this audit cycle.

### New config

- `config/visits.php` — platform visit fee and booking window.

### New env vars (all optional with safe defaults)

- `VISIT_FEE` — default 3000 (XAF)
- `VISIT_CURRENCY` — default XAF
- `VISIT_MAX_SCHEDULE_DAYS` — default 90
- `VISIT_ESCROW_DEADLINE_HOURS` — default 48

### Security patches (summary)

- Two IDOR fixes (Visit::show, Review::show for hidden)
- Payment webhook idempotency hardened against double-credit under concurrent webhooks
- Wallet creation + frozen-check race conditions closed
- Chat file uploads restricted by declared message type
- Visit fee removed from renter-controlled input
- Social login email-linking only when local email is already verified

### Notes

- No deployment downtime required.
- Frontends (Nuxt BFF) must be updated for the two breaking changes on `POST /api/v1/visits` (drop `visit_fee` from request payload) before shipping.
- If any frontend relies on reading arbitrary visits/reviews by UUID for preview/share flows, re-verify those flows against the new 403 responses.

---

## [2026-04-06] Phase 8: Reviews + Trust Scores

**Commit:** `03f8e66`

### Migrations to run
1. `2026_04_06_131159_create_reviews_table` — new table
2. `2026_04_06_131201_create_trust_scores_table` — new table

### New config
- `config/trust.php` — trust score formula weights and gate thresholds (no env vars, all hardcoded defaults)

### New routes
- `GET /api/v1/agents/{user}/reviews` — public, agent's visible reviews
- `GET /api/v1/trust-scores/{user}` — public, user's trust score
- `POST /api/v1/reviews` — auth + verified.id, submit review
- `GET /api/v1/reviews/{review}` — auth, view single review
- `GET /api/v1/admin/reviews` — admin, list all reviews
- `PATCH /api/v1/admin/reviews/{review}/visibility` — admin, toggle visibility

### Notes
- No new env vars needed
- Trust formula weights configurable via config/trust.php — can be migrated to DB-driven platform_settings later
- disputes_won/disputes_lost fields exist but stay at 0 until Phase 9

---

## [2026-04-06] Phase 13: Identity Verification

**Commit:** `9ce3910`

### Migrations to run
1. `2026_04_06_100656_create_identity_verifications_table` — new table
2. `2026_04_06_100657_create_verification_audit_logs_table` — new table (append-only)

### New env vars (optional)
- `VERIFICATION_MAX_ATTEMPTS` — default 3
- `VERIFICATION_COOLDOWN_HOURS` — default 24
- `VERIFICATION_DISK` — default `local`

### New endpoints
- `POST /api/v1/verification` — submit documents (authenticated)
- `GET /api/v1/verification/status` — check status (authenticated)
- `GET /api/v1/admin/verifications` — list pending (admin)
- `POST /api/v1/admin/verifications/{uuid}/review` — approve/reject (admin)
- `GET /api/v1/admin/verifications/{uuid}/document` — download doc (admin)
- `GET /api/v1/admin/verifications/{uuid}/selfie` — download selfie (admin)

### Notes
- Verification documents stored on `local` disk at `verifications/{user_id}/` — ensure storage directory is writable
- `verified.id` middleware registered but not applied to any routes yet — no breaking changes
- Audit logs are append-only for compliance

---

## [2026-04-05] Phase 7: Chat (Reverb)

**Commit:** `0a78c54`

### Pre-deployment checklist

- [ ] Run migrations (3 new: conversations, conversation_participants, messages)
- [ ] Set Reverb env vars: `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`
- [ ] Start Reverb server: `php artisan reverb:start` (Linux VPS only — requires ext-pcntl)
- [ ] Ensure `storage/app/private/chat/` directory is writable (file uploads)

### Migrations to run

```bash
php artisan migrate --force
```

1. **`create_conversations_table`** — conversations with visit/listing FKs (nullable), SoftDeletes
2. **`create_conversation_participants_table`** — unique (conversation_id, user_id), last_read_at, SoftDeletes
3. **`create_messages_table`** — uuid, file columns, edited_at, deleted_by, index on (conversation_id, created_at)

### New routes

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/api/v1/conversations` | Yes | List user's conversations |
| POST | `/api/v1/conversations` | Yes | Create conversation (visit or listing) |
| GET | `/api/v1/conversations/{conversation}` | Yes | Show conversation with participants |
| PATCH | `/api/v1/conversations/{conversation}/read` | Yes | Mark conversation as read |
| POST | `/api/v1/conversations/{conversation}/typing` | Yes | Broadcast typing indicator |
| GET | `/api/v1/conversations/{conversation}/messages` | Yes | List messages (cursor paginated) |
| POST | `/api/v1/conversations/{conversation}/messages` | Yes | Send message (text/image/file/voice) |
| PATCH | `/api/v1/messages/{message}` | Yes | Edit own text message |
| DELETE | `/api/v1/messages/{message}` | Yes | Soft-delete own message |
| GET | `/api/v1/messages/{message}/download` | Yes | Download file attachment |

### WebSocket channels

| Channel | Auth | Purpose |
|---------|------|---------|
| `private-conversation.{uuid}` | Participant only | Real-time message events |

### New env vars

| Variable | Required | Default | Purpose |
|----------|----------|---------|---------|
| `REVERB_APP_ID` | Yes | - | Reverb application ID |
| `REVERB_APP_KEY` | Yes | - | Reverb application key |
| `REVERB_APP_SECRET` | Yes | - | Reverb application secret |
| `REVERB_HOST` | No | `localhost` | Reverb server host |
| `REVERB_PORT` | No | `8080` | Reverb server port |
| `REVERB_SCHEME` | No | `http` | Reverb connection scheme |

### Infrastructure requirements

- **Reverb server** must run as a background process on VPS (use systemd or supervisor)
- Reverb requires `ext-pcntl` PHP extension (Linux only — not available on Windows)
- File uploads stored on `local` disk — ensure adequate storage for chat media (max 10MB per file)

---

## [2026-04-05] Scramble API Docs Setup

### Deployment notes

- **No migrations** — this is a dev-only tooling change
- **No production impact** — Scramble is `require-dev` only, absent from production builds
- **New deployment guard**: add `php artisan app:verify-production-safety` to deploy pipeline. It will block deployment if:
  - `dedoc/scramble` is installed (forgot `--no-dev`)
  - `APP_DEBUG` is true
  - `APP_ENV` is not production (warning only)
- **Test VPS**: API docs accessible at `/docs/api` — requires admin authentication
- **`.env.example` updated** with CinetPay, FRONTEND_URL, and API_VERSION vars

---

## [2026-04-05] Phase 6: Visits + Escrow

**Commit:** `e700cd7`

### Pre-deployment checklist

- [ ] Run migration: `create_visits_table`
- [ ] Set up cron scheduler (if not already): `* * * * * php artisan schedule:run >> /dev/null 2>&1`
- [ ] Verify `escrow:process-deadlines` runs every 15 min: `php artisan schedule:list`

### Migrations to run

```bash
php artisan migrate --force
```

1. **`create_visits_table`**
   - Creates `visits` table with composite indexes
   - GPS coordinate columns for proof-of-presence
   - No data prerequisites

### New routes

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/api/v1/visits` | Yes | List user's visits (filter by role/status) |
| POST | `/api/v1/visits` | Yes | Book a visit on a listing |
| GET | `/api/v1/visits/{visit}` | Yes | Show visit details |
| POST | `/api/v1/visits/{visit}/confirm` | Yes | Confirm visit attendance (with optional GPS) |
| POST | `/api/v1/visits/{visit}/cancel` | Yes | Cancel visit (refunds escrow) |
| POST | `/api/v1/visits/{visit}/dispute` | Yes | Dispute visit (renter only) |

### Scheduled commands

| Command | Frequency | Purpose |
|---------|-----------|---------|
| `escrow:process-deadlines` | Every 15 min | Auto-resolve visits past 48h deadline using silence rules |

### Business rules

- **Visit fee**: default 3,000 XAF, held from renter wallet on booking
- **Silence-is-consent**: if deadline passes with agent confirmed + renter silent → funds released to agent
- **All other deadline cases**: funds refunded to renter (both silent, renter confirmed only)
- **Both parties confirm before deadline**: immediate release to agent

---

## [2026-04-05] Security Hardening + Code Quality Fixes

**Commit:** `aa6957b`
**Priority:** HIGH — contains critical security patches

### Pre-deployment checklist

- [ ] Run migrations (2 new)
- [ ] Set `CINETPAY_SECRET_KEY` env var (required — webhook auth will reject all requests without it)
- [ ] Verify `FRONTEND_URL` env var is set (used for `return_url` validation)

### Migrations to run

```bash
php artisan migrate --force
```

1. **`add_idempotency_key_and_status_index_to_payment_transactions`**
   - Adds `idempotency_key` column (nullable varchar 64)
   - Adds unique index on `(user_id, idempotency_key)`
   - Adds index on `status` — improves webhook lookup performance

2. **`add_unique_user_id_to_profiles`**
   - Adds unique constraint on `user_id` — will fail if duplicate `user_id` rows exist. Verify data integrity before running.

### Breaking changes

- **Webhook endpoint now requires HMAC signature** — All `POST /api/v1/payments/webhook` requests must include `X-CinetPay-Signature` header (HMAC-SHA256 of request body using `CINETPAY_SECRET_KEY`). Unsigned requests return 403.
- **`/api/user` response format changed** — Now returns `UserResource` wrapper instead of raw model. Clients expecting flat user object need to read from `data` key.
- **Login revokes all existing tokens** — Users will be logged out of other sessions on next login.

### Security patches

- Webhook authentication (was completely open)
- Draft/archived listings no longer accessible via public `GET /listings/{uuid}`
- Rate limiting: auth 10/min, wallet actions 5/min, webhook 30/min
- IDOR fix: agents can only create listings for their own properties
- Mass-assignment hardening: `is_frozen`, `user_id`, `owner_id` removed from fillable
- Withdrawal cooldown: 5-minute minimum between requests
- Sanctum tokens now expire after 30 days
- `return_url` validated against frontend domain (no more open redirect)
- Webhook verifies payment amount matches stored amount

### New env vars

| Variable | Required | Default | Purpose |
|----------|----------|---------|---------|
| `CINETPAY_SECRET_KEY` | Yes | `''` | HMAC signature verification for webhooks |
| `FRONTEND_URL` | Recommended | `http://localhost:3000` | Return URL validation domain |

### Config changes

- `config/cors.php` — `max_age` changed from `0` to `86400`
- `config/sanctum.php` — `expiration` changed from `null` to `43200` (30 days in minutes)

---

## [2026-04-05] Phase 5: Wallet + CinetPay

**Commit:** `07d214c`

### Pre-deployment checklist

- [ ] Run migrations (2 new: `wallet_transactions`, `payment_transactions`)
- [ ] Set CinetPay env vars: `CINETPAY_API_KEY`, `CINETPAY_SITE_ID`, `CINETPAY_SECRET_KEY`
- [ ] Configure CinetPay dashboard webhook URL to `{APP_URL}/api/v1/payments/webhook`

### New env vars

| Variable | Required | Default | Purpose |
|----------|----------|---------|---------|
| `CINETPAY_API_KEY` | Yes | `''` | CinetPay API authentication |
| `CINETPAY_SITE_ID` | Yes | `''` | CinetPay site identifier |
| `CINETPAY_SECRET_KEY` | Yes | `''` | CinetPay webhook signature key |
| `CINETPAY_BASE_URL` | No | `https://api-checkout.cinetpay.com/v2` | CinetPay API base URL |

### New routes

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/api/v1/wallet/balance` | Yes | Get wallet balance |
| GET | `/api/v1/wallet/transactions` | Yes | Transaction history |
| POST | `/api/v1/wallet/top-up` | Yes | Initialize CinetPay top-up |
| POST | `/api/v1/wallet/withdraw` | Yes | Request withdrawal |
| POST | `/api/v1/payments/webhook` | No* | CinetPay notification |

*Webhook is public but verified by HMAC signature (after security patch).

---

## [2026-04-04] Pre-Phase 5 Cleanup: UUID + API Resources

**Commit:** `4419245`

### Pre-deployment checklist

- [ ] Run migration: `add_uuid_to_all_tables` (adds uuid column to 15 tables)

### Breaking changes

- **All API resources now return `uuid` as `id`** — Internal integer IDs are no longer exposed. All endpoints accept and return UUIDs.
- **Nested resources** — Related objects are now nested resource objects instead of raw `_id` fields.

---

## [2026-04-04] Phase 4 Backend: Map Integration

**Commit:** `5b2e2af`

### Pre-deployment checklist

- [ ] Set `FRONTEND_URL` env var if not already set
- [ ] No new migrations

### New routes

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/api/v1/listings/map` | No | Map pin data with bounding box |
| GET | `/api/v1/locations/tree` | No | Location hierarchy with counts |

### Config changes

- `config/cors.php` published — allows `localhost:3000`, `localhost:3001`, and `FRONTEND_URL`

---

## [2026-04-03] Phase 3: Listings, Search, Media

**Commit:** `c83c895`

### Pre-deployment checklist

- [ ] Run migrations (FK fixes, SoftDeletes on locations, saved_listings, saved_search_alerts)
- [ ] Run seeders: `php artisan db:seed --class=LocationSeeder`
- [ ] Ensure `storage/app/public` is linked: `php artisan storage:link`

### Breaking changes

- FK strategy changed to `restrictOnDelete` — deleting a location/property type with associated records will now fail instead of cascade.

---

## [2026-04-03] Phase 2: Onboarding

**Commit:** `f37c35e`

### Pre-deployment checklist

- [ ] Run migrations (renter_situations, search_preferences)

---

## [2026-04-02] Phase 1: Auth + Roles + Social Login

**Commit:** `e41487d`

### Pre-deployment checklist

- [ ] Run all initial migrations
- [ ] Run seeder: `php artisan db:seed --class=RoleSeeder`
- [ ] Set social OAuth env vars if using social login: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, etc.

### New env vars

| Variable | Required | Default | Purpose |
|----------|----------|---------|---------|
| `GOOGLE_CLIENT_ID` | If social login | - | Google OAuth |
| `GOOGLE_CLIENT_SECRET` | If social login | - | Google OAuth |
| `GOOGLE_REDIRECT_URI` | If social login | - | Google OAuth callback |
| `FACEBOOK_CLIENT_ID` | If social login | - | Facebook OAuth |
| `FACEBOOK_CLIENT_SECRET` | If social login | - | Facebook OAuth |
| `FACEBOOK_REDIRECT_URI` | If social login | - | Facebook OAuth callback |
