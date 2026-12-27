# Environment variables

What the settings in `.env.example` mean. That file holds values only.

## General

⚠️ This file is a LOCAL development template, not a production starting point.
It intentionally ships APP_DEBUG=true and placeholder Reverb credentials.
Before deploying, run `php artisan app:verify-production-safety` — it exits
non-zero on debug output, placeholder secrets and developer CORS origins.

## `APP_NAME`

The account emails sign off with this name and are sent from it (MAIL_FROM_NAME).

## `TRUSTED_PROXIES`

Addresses allowed to set X-Forwarded-For and X-Device-Id: the Nuxt server and
any reverse proxy in front of Laravel. Comma-separated. Never "*".

## `API_RATE_LIMIT_PER_MINUTE`

Rate limits, in requests per minute (config/throttle.php). CI raises them.

## `OWN_MEDIA_RATE_LIMIT_PER_MINUTE`

How many of their own hidden photos an agent can load per minute.

## `ACCOUNT_RATE_LIMIT_PER_IP_PER_MINUTE`

The per-IP ceiling over sign-in, sign-up, password recovery, emailed links and
social sign-in, which count per device or account below it (#224, #288).

## `EMAILED_LINK_RATE_LIMIT_PER_MINUTE`

How often one visitor can open the links emailed to one account, per minute.

## `SOCIAL_RATE_LIMIT_PER_MINUTE`

How many social sign-in requests one device can make per minute.

## `TWO_FACTOR_RATE_LIMIT_PER_MINUTE`

How many sign-in codes one admin account can try per minute, whatever the session.

## `TWO_FACTOR_RATE_LIMIT_PER_HOUR`

The same, per hour. It stops slow guessing that stays under the limit per minute.

## `TWO_FACTOR_CONFIRMED_MINUTES`

How long a session keeps its admin rights after a code. Then it asks for a new one.

Optional: `TWO_FACTOR_ISSUER`, the name shown in the authenticator app (DrymHome Admin).

## `APP_LOCALE`

French first (#223): messages, validation errors and account emails come from
lang/fr. Strings not translated there fall back to English.

## `APP_MAINTENANCE_DRIVER`

Optional: `APP_MAINTENANCE_STORE=database`

## General

Optional: `PHP_CLI_SERVER_WORKERS=4`

## `SLOW_QUERY_THRESHOLD_MS`

The slow-queries log (config/monitoring.php), in milliseconds: one query over
the threshold, or a request/command/job whose queries add up past the budget.

## `QUERY_BUDGET_MS`

Optional: `LOG_SLOW_QUERIES_DAYS=14`

## `CACHE_STORE`

Redis since Phase C1: the catalogue cache and the rate limiter. Needs phpredis.

## `CATALOGUE_CACHE_TTL`

The public catalogue cache, in seconds (config/catalogue.php). 0 turns it off.

Optional: `CACHE_PREFIX=`

## General

The rate limiter's own Redis connection (#201). Unset, it uses the server
above, database 2: fine locally. In production point it at a SECOND Redis
instance with maxmemory-policy noeviction; the cache's instance evicts, and
eviction would reset the counters. app:verify-production-safety checks it.

Optional: `CACHE_LIMITER_STORE=limiter`, `REDIS_LIMITER_HOST=127.0.0.1`, `REDIS_LIMITER_PORT=6380`, `REDIS_LIMITER_PASSWORD=`, `REDIS_LIMITER_DB=0`

## `MAIL_MAILER`

Mail is on the critical path since email verification landed: registration is
unusable if delivery fails. `log` is fine for a throwaway local run, but use a
real SMTP sandbox (Mailtrap) to actually exercise the flow. Production transport
is chosen per environment — set MAIL_MAILER=smtp with real credentials there.

## `GOOGLE_CLIENT_ID`

OAuth providers — redirect URIs point to the Nuxt callback page, not Laravel.
The browser is sent to the provider, then back to Nuxt, then Nuxt POSTs
{code, state} to /api/v1/auth/social/{provider}/callback for token exchange.

## `CINETPAY_API_KEY`

CinetPay (payment gateway)

## `FRONTEND_URL`

Frontend URL — EXACTLY ONE absolute origin, no path, no trailing segments.

Six call sites read this. Only config/cors.php splits it on commas; the other
five concatenate it as a string — the email-verification and email-change
redirects, the password-reset link that goes out by email, the OAuth callback
URIs, and the payment open-redirect allow-host. A comma-separated value passes
the CORS check (the one a human tests in a browser) while silently producing
malformed URLs in the other five. `app:verify-production-safety` now rejects it.

Multiple frontend origins belong in CORS_ALLOWED_ORIGINS below.

## `CORS_ALLOWED_ORIGINS`

Comma-separated CORS allow-list. Falls back to FRONTEND_URL when unset.
Production must list only real frontend origins — the deploy guard rejects
localhost and 127.0.0.1 here.

## General

API Documentation (Scramble — require-dev only, absent in production)
Docs available at /docs/api (local: open, test: admin-only, production: disabled)

Optional: `API_VERSION=1.0.0`

## `MEDIA_JOB_TRIES`, `MEDIA_JOB_LOCK_SECONDS`, `MEDIA_JOB_LOCK_WAIT_SECONDS`, `MEDIA_JOB_STALE_AFTER_MINUTES`

Optional. Photo files are hidden, shown and deleted by queued jobs (#303), so a queue worker and the scheduler must run.

- `MEDIA_JOB_TRIES` (15): attempts per job, waiting included
- `MEDIA_JOB_LOCK_SECONDS` (120): how long one job may hold a photo. Keep it above the worker's timeout and `DB_QUEUE_RETRY_AFTER`
- `MEDIA_JOB_LOCK_WAIT_SECONDS` (30): wait before trying a busy photo again
- `MEDIA_JOB_STALE_AFTER_MINUTES` (30): age at which the hourly sweep retries a photo

## `MEDIA_UPLOADS_DISK`, `MEDIA_ORIGINALS_DISK`, `MEDIA_DERIVATIVES_DISK`, `CHAT_DISK`, `VERIFICATION_DISK`

Where each kind of file is kept. On a developer's PC: `local` (private) and, for
the photo sizes visitors see, `public`. In production, `app:verify-production-safety`
refuses anything other than:

- `MEDIA_UPLOADS_DISK=r2_private`: untouched photos, videos and avatars
- `MEDIA_ORIGINALS_DISK=r2_private`: cleaned originals and hidden photos
- `MEDIA_DERIVATIVES_DISK=r2_public`: the photo sizes visitors see
- `CHAT_DISK=r2_private`: chat attachments
- `VERIFICATION_DISK=r2_identity`: identity documents

## `R2_ENDPOINT`

`https://<account id>.r2.cloudflarestorage.com`, the same for the three buckets.

## `R2_PUBLIC_BUCKET`, `R2_PRIVATE_BUCKET`, `R2_IDENTITY_BUCKET`

Each bucket has its own `_BUCKET`, `_ACCESS_KEY_ID` and `_SECRET_ACCESS_KEY`.
Create one R2 API token per bucket, "Object Read & Write", limited to that bucket.
Only the public bucket gets a domain. Leave public access off on the two others.

## `R2_PUBLIC_URL`

The domain connected to the public bucket, for example `https://media.example.com`.
The client app's `NUXT_MEDIA_ORIGIN` must name the same address.

Optional: `R2_PUBLIC_CACHE_CONTROL="public, max-age=86400, s-maxage=600"`

## `SUBSCRIPTION_REMINDER_DAYS`, `SUBSCRIPTION_END_NOTICE_DAYS`, `SUBSCRIPTION_SWEEP_TIME`, `SUBSCRIPTION_REMINDER_TIME`, `SUBSCRIPTION_PROMOTION_BATCH`, `SUBSCRIPTION_PROMOTION_MAX_DAYS`, `SUBSCRIPTION_TIMEZONE`

`REMINDER_DAYS`: how many days before the listings come down an agent gets an email
(default `14,7,3,1`). `END_NOTICE_DAYS`: how long "Mes annonces" says what happened
(default 30).

`SWEEP_TIME`: when the nightly check runs, in UTC (default `04:00`).
`REMINDER_TIME`: when the reminders go out, in UTC (default `09:00`). Keep it after the
nightly check. `TIMEZONE`: the time zone of the dates agents read
(default `Africa/Douala`).

`PROMOTION_BATCH`: how many agents one job handles when a promotion starts or stops
(default 200). Lower it if these jobs run out of time. `PROMOTION_MAX_DAYS`: the longest
promotion an admin can create (default 731, two years), so that a mistyped year doesn't
give a plan away forever.

The number of extra days is a setting in the admin app (`subscription.grace_days`).

## `AGREEMENTS_REQUIRED`, `AGREEMENT_TERMS_VERSION`, `AGREEMENT_PRIVACY_VERSION`, `AGREEMENT_IDENTITY_VERSION`

`AGREEMENTS_REQUIRED`: people must accept the texts to sign up, to use their account and
to send identity documents (default `false`). Turn it on once the client app has the
screens. Production needs `true`.

The versions name the published texts, for example `2027-01-15` (40 characters at most).
A version starting with `provisoire` is a draft and production refuses it. Changing the
terms or privacy version asks everyone to agree again.

## `RETENTION_ENABLED`, `RETENTION_TIME` and the `RETENTION_*_DAYS` periods

`RETENTION_ENABLED`: the daily task `data:erase-expired` really erases (default `false`).
Production needs `true`. Before switching it on, run `php artisan data:erase-expired --dry-run`:
it counts what would go and erases nothing. `RETENTION_TIME` is the hour of the task.

| Variable | Default | What is erased, and counted from when |
|---|---|---|
| `RETENTION_IDENTITY_PHOTO_DAYS` | 30 | Identity photos, after the decision |
| `RETENTION_DELETED_DAYS` | 30 | Messages, listings, properties, favourites and searches a person deleted, after the deletion |
| `RETENTION_VISIT_POSITION_DAYS` | 90 | Positions recorded at a visit, after the visit |
| `RETENTION_CHAT_DAYS` | 730 | Conversations with their messages and files, after the last message |
| `RETENTION_NOTIFICATION_DAYS` | 365 | Notifications, after they were sent |
| `RETENTION_IDENTITY_LOG_IP_DAYS` | 365 | IP addresses in the identity log; the line itself stays |
| `RETENTION_PAYMENT_DAYS` | 3653 | Payments (ten years) |

Write whole numbers only, without spaces. A period that is missing, mistyped or below one day
stops the whole task: a mistake must never erase everything.

## `VERIFICATION_HASH_PEPPER`

Identity verification — HMAC pepper for document number hashing.
Generate with: php -r "echo bin2hex(random_bytes(32));"
64-char hex (32 bytes). Required outside local/testing. Never rotate without a rehash plan.

## `SANCTUM_TOKEN_TTL_MINUTES`

Sanctum token TTL in minutes. Default 30 days (43200). Set to null in config to disable expiry.

## General

Prefix stamped on every issued token so secret scanners can recognise a leak.
Defaults to "drymh_" in config/sanctum.php; override only to re-brand.
Changing it does not invalidate existing tokens.

Optional: `SANCTUM_TOKEN_PREFIX=drymh_`

## `OAUTH_STATE_TTL_SECONDS`

OAuth state signing — HMAC TTL for the signed state nonce returned by /auth/social/{provider}/redirect.

## `OAUTH_ALLOWED_REDIRECT_URIS`

OAuth callback URL allowlist — comma-separated absolute URLs the Nuxt callback page may redirect from.

## `MAXMIND_ACCOUNT_ID`

MaxMind GeoLite2 — IP-based country inference fallback at registration.
Free signup at https://www.maxmind.com/en/geolite2/signup. Generate a license key per
environment (drim-home-dev, drim-home-test, drim-home-prod) in the account portal.
Required outside local/testing. The .mmdb is downloaded by `php artisan geoip:update`
(scheduled weekly Tuesday 03:00) into MAXMIND_GEOIP_DB_PATH — gitignored.

## `MAXMIND_GEOIP_EDITION_ID`

Defaults to storage/app/private/geoip/GeoLite2-Country.mmdb if unset.

Optional: `MAXMIND_GEOIP_DB_PATH=`

## `REVERB_APP_ID`

Reverb (WebSocket server for real-time chat)
⚠️ The secret below is a PUBLIC placeholder — it signs broadcast auth responses.
Every non-local environment must generate its own; the deploy guard enforces it.
Generate with: php -r "echo bin2hex(random_bytes(32));"
