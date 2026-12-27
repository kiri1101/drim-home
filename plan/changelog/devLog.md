# Development Changelog

All changes to the codebase, including internal tooling, tests, configs, and refactors.

---

## [2026-12-27] Personal data is erased at the end of its period (#322, part 1)

**Scope:** `config/retention.php`, `Services/Retention/*`, `EraseExpiredData`, `IdentityPhotos`, `EraseIdentityPhotos`, `MessageFiles` (all new), `AgreementService`, `PropertyService`, `MediaPipeline`, `ExifReader`, `VerifyProductionSafety`.

- `data:erase-expired` runs every night: identity photos, deleted messages, listings, favourites and searches, positions at visits, old chat, notifications, IP addresses in the identity log and old payments. `--dry-run` only counts.
- Chat stays while a dispute or a report is open.
- Taking back the agreement about identity documents erases the photos at once and withdraws a waiting request.
- The position in a photo is not stored any more, and the stored ones are erased.
- Deleting a property deletes its draft and archived listings (#285).

---

## [2026-12-26] A record of what people agree to (#302, step 1)

**Scope:** `Agreement`, `AgreementService`, `AgreementController`, `EnsureAgreements`, `ValidatesAgreements`, `config/agreements.php` (all new), sign-up and Google sign-up, identity documents, `UserResource`, `VerifyProductionSafety`.

- Sign-up, Google sign-up and identity documents record which text was accepted, which version and when. An old version is refused.
- Existing accounts agree before going on. `agreements_needed` in the account tells the client app which texts to show.
- `GET /agreements` lists the texts. `GET`, `POST` and `DELETE /auth/agreements` show, give and take back an agreement.
- Everything is off until `AGREEMENTS_REQUIRED=true`.

---

## [2026-12-26] Two email fixes after the promotion rehearsal (#319, #320)

**Scope:** `PlanEndingNotification`, `lang/fr/notifications.php`, `resources/views/vendor/mail/{html,text}/message.blade.php` (new).

- The name at the top of every email opens the client app. It opened the API's address.
- A reminder sent to an agent who has already chosen says that the choice is saved, with a button to change it.

---

## [2026-12-26] The reminder opens the choice page (#301, step 4)

**Scope:** `PlanEndingNotification`.

- The button "Choisir mes annonces" opens `/agent/annonces/garder` in the client app instead of the list of listings.

---

## [2026-12-26] Admins create promotions (#301, step 2)

**Scope:** `PromotionGroup`, `PromotionForecast`, `PromotionDeliveryService`, `PromotionService`, `AdminPromotionController`, `GivePromotion`, `WarnOfStoppedPromotion`, `promotions:give`, `PromotionStartedNotification` (all new), `PlanCoverage`, `PlanCoverageService`, `PlanEndReminderService`, `CampaignService`.

- `/admin/promotions`: list, preview, create, edit before the first day, change the last day, stop, delete. Admin role and second step required, every action in the audit log.
- A promotion is for all agents, or for neighbourhoods and sign-up days. Agents who join later get it within the hour, once each.
- Changing the last day moves it for every agent. Stopping leaves the 7 extra days and warns agents the same day, then 3 and 1 days before.
- `/admin/campaigns` now holds automatic offers only, says since when one is off, and refuses unknown settings.
- After a separate review: one email the day a promotion stops, a start email that fails is sent later, no "nothing to pay" to a paying agent, odd dates and names are refused, and a promotion lasts two years at most.
- Fixed: a plan ending early in the morning lost its last reminder and the choice of listings on the last day.

---

## [2026-12-26] A removed listing can be saved again (#312)

**Scope:** `ListingService::saveListing()`, `SavedListingTest`.

- Saving a listing again after removing it answered 500. The removed row is now restored, with today's date.

---

## [2026-12-26] A fair end for promotions and subscriptions (#301, step 1)

**Scope:** `LiveListingRanking`, `KeptListingsService`, `PlanCoverage`, `PlanCoverageService`, `PlanEndReminderService`, `PlanEndingNotification`, `plans:remind-ending`, `plan_ends` (all new), `ListingQuotaService`, `ListingTakedownService`, `FeatureGateService`, `ListingController`, `ListingsUnpublishedNotification`.

- The nightly check keeps the best listings up to the limit instead of unpublishing them all: the agent's choice, then the most saved, the most visit requests, the newest.
- `PUT /my-listings/kept` saves the choice. `GET /my-listings` says what ends and when, what happened last, and the interest in each listing.
- Reminders go out 14, 7, 3 and 1 days before listings come down, for promotions, offers and subscriptions. One email if nothing changes for the agent.
- Fixed: with two offers of the same plan, the end date shown could be the earlier one.
- `subscriptions:check-expiring` now covers renters only. Tests that expected every listing to come down follow the new rule.
- After a separate review: an agent who pays during the nightly check keeps their listings, choosing while being suspended no longer deadlocks, a free plan no longer cancels the extra days, one failing agent no longer stops the others, and listings never come down before the announced day.
- Found: saving a listing again after removing it fails (#312, not fixed here).

---

## [2026-12-25] Editing and revoking wait for a publish in progress (#307, #308)

**Scope:** `ListingService`, `PropertyService`, `AgentPublishingService`, `PhotoVisibilityRaceTest`, `CatalogueInvalidationTest`.

- A listing or property that goes live during an edit is no longer changed: the edit answers `CONTENT_IS_PUBLISHED`, as the deletes already do.
- An admin who is also an agent can revoke their own right to publish while a publish is running. It used to end in a deadlock.
- The cache test for an edited listing now takes the listing down first, because a live one can't be edited.

---

## [2026-12-25] Photos of drafts stay private until publication (#306)

**Scope:** `MediaService`, `Property::photosOnTheirWay()`, `PropertyResource`, `ListingService`, `ListingController`, `DraftPhotosStayPrivateTest` (new).

- A new property photo is marked hidden when it is saved, so its sizes go to the private disk. Publishing makes them public.
- `media_pending_count` (listing feed and listing page) says how many photos are still on their way, for the client's "Photos bientôt disponibles".
- Pipeline tests that read public files now publish the photo first. Their checks are unchanged.

---

## [2026-12-25] Photo files are hidden, shown and deleted in the background (#303)

**Scope:** `SettlePhotoFiles`, `DeletePhotoFiles`, `OnePhotoAtATime`, `media:settle-files` (all new), `MediaVisibilityService`, `MediaFiles`, `MediaPipeline`, `MediaService`, `ListingService`, `AgentPublishingService`, `UserModerationService`, `ListingQuotaService`, `media.files_pending_since`.

- Archiving, publishing, revoking and deleting no longer wait for file storage. The database marks the photos in the same transaction as the listing change.
- Jobs move or delete the files, with retries. An hourly sweep picks up photos still waiting after 30 minutes.
- Only one job at a time works on a photo's files. A change made during a move wins.
- Temporary copies left by a killed worker are removed hourly and by the next photo job.
- After a separate review: two listings of one property taken down together no longer leave the photos public, a lost lock is repaired by the sweep, local disks raise an error on a failed save, and the deploy guard refuses a queue without a worker.
- After a second review: a listing or property can't be deleted while it goes live, a publish that had to wait checks again that the agent may publish and that nothing was deleted, creating and publishing a listing no longer deadlock, and every worker queue waits for the commit.
- The in-memory test bucket now handles files over 16 MB and records file types.

---

## [2026-12-25] File storage is ready for Cloudflare R2 (#300, #182, #178)

**Scope:** `config/filesystems.php`, `config/media.php`, `config/chat.php` (new), `MediaPipeline`, `MediaService`, `MediaFiles`, `ChatService`, `VerificationService`, `StorageSafety` (new), `VerifyProductionSafety`, `InMemoryBucket` (tests, new).

- Three R2 disks: public photos, private files, identity documents. Each has its own bucket and key.
- Untouched uploads go to a private disk. They used to wait on the public one with their GPS position.
- Photo processing copies its source to a temporary file, because a file on R2 has no local path.
- A failed save on R2 raises an error. Files already saved by the same request are deleted, for photos and identity documents.
- Chat attachments use `CHAT_DISK`. Their stored extension comes from the content.
- The deploy guard refuses local disks, a private file kind in the public bucket, and shared identity storage.
- After a separate review: a retried job no longer makes a hidden photo public, a failure after the commit no longer deletes files in use, a new avatar is always processed, no temporary copy stays behind, and the guard refuses a bucket name inside `R2_ENDPOINT`.
- Checked against Cloudflare's local R2 emulator. Hiding one photo takes 24 requests there: #303.

---

## [2026-12-25] Admins need a second sign-in step (#295)

**Scope:** `TwoFactorService`, `TwoFactorController`, `AdminTwoFactorController`, `EnsureTwoFactorConfirmed`, `two-factor:reset`, `routes/api.php`, `AdminTwoFactorTest` (new).

- No admin route opens with a password alone. Each session needs a code from an authenticator app, or a recovery code.
- New routes: `GET` and `POST /auth/two-factor`, `POST /auth/two-factor/confirm`, `POST /auth/two-factor/challenge`, `POST /admin/users/{user}/two-factor/reset`.
- Admin rights outside `/admin` (hidden reviews, report notes, listings of every country) need the second step too.
- A confirmation lasts 8 hours.
- New packages: `pragmarx/google2fa` and `bacon/bacon-qr-code`.
- After a separate review: codes stay out of error traces, a failed email no longer hides the recovery codes, an empty second field is accepted, and recovery codes survive a planned `APP_KEY` change. A lost key answers `TWO_FACTOR_RESET_NEEDED`.

---

## [2026-12-25] Opening an identity document is logged (#294)

**Scope:** `VerificationController`, `VerificationService`, `VerificationAction`, `DocumentViewLogTest` (new).

- Each time an admin opens the front, the back or the photo, `verification_audit_logs` gets a `viewed` line with the admin, the file and the IP address.
- The line is written first. If it can't be written, the file is not sent.
- A file missing from storage answers 404. It answered 500.

---

## [2026-12-25] Admin identity queue: longest wait first, and one request on its own (#291)

**Scope:** `VerificationService`, `VerificationController`, `routes/api.php`, `AdminVerificationQueueTest` (new).

- `GET /admin/verifications` lists the longest wait first. It listed the newest first, so the longest wait came last. The id breaks ties between pages.
- `GET /admin/verifications/{verification}` (new, admins only) returns one request, also after a decision, with the reviewer.
- The list loads roles and profiles in advance, so every row now carries the person's `profile`. Before, only agents did.

---

## [2026-12-25] Emailed links and social sign-in no longer share one limit (#288)

**Scope:** `AppServiceProvider`, `routes/api.php`, `config/throttle.php`, `EmailedLinkRateLimitTest` (new).

Five public routes used `throttle:10,1`. For signed-out visitors Laravel counts that per IP address, across all five routes, so ten people on one mobile address blocked the eleventh.

- Emailed links count per account in the link and per visitor.
- Social sign-in counts per device.
- Both stay under the per-IP ceiling of the other account routes (100 a minute).

---

## [2026-12-25] Backend support for the agent listing screens (#202, #220)

**Scope:** the agent's own listings and photos, the publish gate, photo deletion, property types.

- `GET /my-listings/{listing}`: the agent's own listing, whatever its status.
- `GET /my-listings`: the property's photos, what each listing still needs, a `status[]` filter, `meta.counts` and `meta.active_limit`.
- `GET /properties/{property}/media`: each photo with its `problem` and `duplicate_of`.
- `GET /media/{medium}/preview`: the owner sees photos that archiving hides from the public.
- **Changed decision:** publishing now waits for photos still being prepared, with its own code, `LISTING_PHOTOS_PROCESSING`. They used to be skipped.
- Publish refusals carry `meta.photos` (every photo to fix) or `meta.limit` and `meta.active`.
- Deleting a photo deletes all its files (#202), also when it is deleted while being prepared.
- "Room" is split into "Chambre simple" and "Chambre moderne" (#220).

**Tests:** 24 more tests, and 18 deliberate breaks, all caught.

---

## [2026-12-25] Screenshots of private people removed

**Scope:** `plan/assets/estateAds` (deleted), `plan/context.md`.

Four Facebook screenshots showed real people's names, pictures and two phone numbers. The repository is public now, so they are gone from the current files. They stay in the Git history, which is not rewritten.

---

## [2026-12-25] Private channels accept API tokens (#256)

**Scope:** `bootstrap/app.php`, `ChannelAuthorisationTest` (new).

### Why

The channel authorisation route only knew browser sessions. Our clients send tokens, so every one of them got a 403 and no message ever arrived live. No test called the route.

### What

- The route is now `/api/v1/broadcasting/auth`, with `auth:sanctum`, `active` and `throttle:api`.
- `/broadcasting/auth` is gone. Neither Nuxt app used it.
- The new tests use the `reverb` driver and real tokens.

---

## [2026-12-25] Names and phone can be edited (#275, #279)

**Scope:** `UpdateProfileRequest`, `ProfileService`, `lang/fr.json`, `AccountDetailsTest` (new).

### Why

The approved account page edits the first name, last name and phone, but `PATCH /profile` ignored them and still answered 200.

### What

- `PATCH /profile` accepts `first_name`, `last_name`, `phone` and `phone_code`, with the sign-up rules.
- A verified agent's name change is refused with a 422 on the field, and nothing else in the request is saved (owner's decision).
- The same holds while an agent's documents are under review, so the name an admin checked is the name that gets approved.
- A changed number clears `phone_verified_at`.

---

## [2026-12-24] A device is its id, not its name (#272)

**Scope:** `AccessTokenIssuer` and `TrustedDevice` (new), both sign-in services, their controllers, `personal_access_tokens.device_id`.

### Why

A sign-in deleted every token with the same device name. The client names devices "Chrome · Android", so two such phones signed each other out, and an intruder with the same kind of browser raised no new-device alert.

### What

- A token stores the trusted `X-Device-Id`. A new sign-in replaces only that device's token.
- Without a device id, the name still decides, but only among tokens without one.
- Password and social sign-in now share one class for issuing tokens. They each had a copy.

---

## [2026-12-24] The API documentation no longer promises escrow (#268)

**Scope:** `config/scramble.php` and the test that reads its title, text only.

The introduction still advertised "escrow-protected visits". The platform stopped handling transaction money in Phase 14, so that protection doesn't exist. It now reads "Verified agents, visit requests, and real-time chat." The documentation also says DrymHome instead of Drim Home, like the home page and the emails.

---

## [2026-12-24] A home page for the API, and Swagger really closed in production (#269)

**Scope:** `/`, `HomeController`, `lang/fr/home.php`, `resources/home/`, `public/home/`, `AppServiceProvider`, two test files.

### Why

`/` still showed Laravel's welcome page. The owner approved a page that shows the API as a house: a phone sends a request, the door opens and one of six rooms does the work.

### What

- **The page** lists 18 operations in plain French and links to the client app. The Swagger link appears only for visitors who may open it.
- **three.js 0.188.0 and esbuild 0.28.2** are development packages of `resources/home/` only. The built file is about 160 KB compressed.
- **Fixed:** `Scramble::ignoreDefaultRoutes()` ran too late, so a production app that had Scramble installed still registered the Swagger routes. It now runs in `register()`.
- The test container and `.gitignore` skip `node_modules` in every folder.

---

## [2026-12-24] Security updates: Composer packages and the PHP floor (#263)

**Scope:** `composer.json`, `composer.lock`, `PhpSecurityFloor`, its test and its notes.

### Why

`composer audit` reported 164 advisories in 23 locked packages, two of them critical. PHP 8.4.28 and 8.4.29 fixed 29 CVEs since the last floor of 8.4.27.

### What

- **59 packages updated, 5 added, 1 removed,** all inside the constraints in `composer.json`. `composer audit` now reports none.

| Package | Was | Now |
|---|---|---|
| laravel/framework | v13.38.0 | v13.49.0 |
| laravel/reverb | v1.10.2 | v1.15.0 |
| phpseclib/phpseclib | 3.0.57 | 3.0.60 |
| spomky-labs/pki-framework | 1.6.0 | 1.7.0 |
| web-token/jwt-library | 4.2.0 | 4.4.0 |
| symfony/http-foundation | v8.1.9 | v8.2.2 |
| symfony/mime | v8.1.7 | v8.2.2 |
| guzzlehttp/guzzle | 7.16.0 | 7.19.1 |
| league/commonmark | 2.10.4 | 2.11.4 |
| brick/math | 0.19.1 | 1.0.0 |

- **The critical ones are indirect:** `phpseclib` comes from Socialite, and `pki-framework` from the web push library.
- **Added:** `composer/semver`, `orchestra/sidekick`, `symfony/polyfill-deepclone`, `web-token/jwt-rsa15`, `web-token/jwt-unsecured`. **Removed:** `symfony/polyfill-uuid`.
- **The PHP floor** is now 8.4.29 in `composer.json`. The deploy guard requires 8.3.38, 8.4.29 or 8.5.14, checked on php.net. PHP 8.6 still fails on purpose, until someone has checked the app on it.

### Not here

The two Nuxt apps have npm advisories of their own. #253, running the audit in CI, is still open.

---

## [2026-12-24] Local development moves to Docker, and Redis to Valkey

**Scope:** `compose.yaml`, `docker/`, `.dockerignore`, the CI workflow, `.env.example`, README, `CLAUDE.md`, one test. No application code.

### Why

Laragon was removed from the development PC. Redis moved to restrictive licences in 2024 (Redis 8 added AGPLv3 as an option); Valkey is the BSD-licensed fork. Both were the user's decisions.

### What

- **Services:** PHP 8.4.29-FPM, nginx 1.30.3, PostgreSQL 16.16, Valkey 9.1.5 and Mailpit. The queue worker, scheduler and Reverb start with `--profile workers`.
- **`vendor/` lives in a Docker volume,** because reading 17,000 small files through the Windows drive is slow. The `vendor` service runs `composer install` before the app starts.
- **Ports are published on 127.0.0.1 only.** nginx therefore reports every caller as 127.0.0.1, which is true, and which keeps the default `TRUSTED_PROXIES` working for the Nuxt server.
- **CI** uses `valkey/valkey:9.1.5` and `postgres:16.16`, the same versions as development. Laravel's `redis` driver, the `REDIS_*` variables and phpredis keep their names.
- **`.env.example`:** `FRONTEND_URL` now comes before the lines that use it. Before, the OAuth redirect addresses contained the literal text `${FRONTEND_URL}`.

### Keeping the tests away from the development database

`phpunit.xml` doesn't force its values, so a variable set on a container wins over it. `DB_DATABASE` on the app container would have pointed `RefreshDatabase` at the development database and wiped it.

- The development containers set no variable that `phpunit.xml` pins. `DockerEnvironmentTest` checks this.
- The `tests` service has its own in-memory PostgreSQL and Valkey servers, on a network that can't reach the development ones. It runs on a copy of the code, with `.env.example` as its settings.
- `SHARD=1/4` runs one part of the suite. Each part has its own database and its own Valkey server, since `RedisCacheStoreTest` pins the database numbers.

### A test that depended on the tests before it

`SearchIndexTest` failed after other tests in the same run and passed alone. Their rolled-back rows shift PostgreSQL's cost estimates until a full sort of 50 rows looks cheaper than the index. The test now also sets `enable_sort = off`, as it already did with sequential scans, so it asks only whether the index can deliver the order. With `created_at` removed from the index it still fails.

## [2026-12-24] Comments removed from the code

**Scope:** every PHP file, plus `phpunit.xml`, `.env.example`, the CI workflow, `.gitignore`, `public/.htaccess`, `.claude/notify.ps1` and the welcome page. No behaviour changes.

### Why

The user's decision: AI models read comments as instructions, so a comment can carry a prompt injection, or let an agent justify breaking a rule. Before removal, a scan of all three repositories for instruction-like phrases, invisible characters and encoded text found nothing suspicious.

### What

- **2,884 PHP comments removed** with PHP's own tokenizer. The remaining code was compared token by token and is identical; Pint then removed the imports only comments used.
- **The reasons moved to `docs/code-notes/`** (1,683 notes, by area) and `docs/environment.md`. Dropped: fragments under four words, and Laravel's stock configuration texts.
- **`CLAUDE.md` and `.ai/guidelines`** now forbid comments and docblocks. They used to ask for them.
- **`NoCommentsInCodeTest`** fails when a PHP comment appears.
- **Kept:** the Tailwind licence notice in `welcome.blade.php`, which the licence requires.

### What it cost

- The generated API docs took 118 endpoint titles from comments. All 125 endpoints now have a short one through Scramble's `#[Endpoint(title: '...')]` attribute. The long explanations are in `docs/code-notes/app-http.md`.
- Five of the 82 data shapes are slightly less precise. `documentedResourceModels()` in `AppServiceProvider` keeps the others exact.
- Editors lose the `@property` types on models.

---

## [2026-10-22] Dependency security update: 6 advisories in 5 packages (#251)

**Scope:** `composer.lock` only: 52 packages updated, 1 added, none removed. The user approved the update on 2026-10-22.

### Why

`composer audit` reported 6 advisories in 5 locked packages, found while raising the PHP floor (#252):

| Package | Was | Now | Advisory |
|---|---|---|---|
| symfony/http-foundation | v8.1.1 | **v8.1.9** | CVE-2026-108082: ReDoS in `HeaderUtils::split()`, reachable through any request's `Cache-Control` header |
| league/commonmark | 2.10.0 | **2.10.4** | GHSA-3q6v-r5mr-hxv8: quadratic-time DoS in the GFM table extension (high); GHSA-97jj-33gv-5xf9: DisallowedRawHtml bypass (medium) |
| phpseclib/phpseclib | 3.0.55 | **3.0.57** | CVE-2026-84308: non-constant-time X25519, private-key recovery |
| laravel/framework | v13.19.0 | **v13.38.0** | CVE-2026-102279: XSS in the debug page (low: debug is off in production) |
| symfony/yaml (dev only) | v8.1.1 | **v8.1.9** | CVE-2026-109413: unbounded recursion crashes the process |

### What

- **The update command:** `composer update laravel/framework league/commonmark phpseclib/phpseclib symfony/http-foundation symfony/yaml --with-dependencies`, run on PHP 8.4.27.
- **`--with-dependencies` brought** the rest of the Symfony 8.1 patch line, Guzzle 7.16, Carbon 3.15, Monolog 3.12, the Symfony polyfills 1.43, and so on. Every one stays inside its existing constraint; `composer.json` is untouched.
- **New package:** `symfony/polyfill-time`, a new dependency of the updated Symfony components.
- **After the update:**
  - `composer audit` reports no advisories;
  - `composer install --dry-run` reports nothing to install, so `vendor/` matches the lock;
  - the app boots on Laravel 13.38.0.

### Also updated: Scramble, which couldn't analyse Laravel 13.38

After the update the full suite died, about 111 tests in, with a fatal "Allowed memory size of 536870912 bytes exhausted". The cause was Scramble 0.13.31 analysing the new framework (`ClassDefinition::findReflectionMethod()`), in `ApiDocsTest`, which builds the OpenAPI spec.

`composer update dedoc/scramble --with-dependencies` took it to **0.13.49** (2026-10-18), within the existing `^0.13.22`, and `ApiDocsTest` passed again, 5/5. The same 13.38 framework failed with 0.13.31 and passes with 0.13.49.

Moved with it:
- `myclabs/deep-copy` 1.14.0, `phpstan/phpdoc-parser` 2.3.6 and `spatie/laravel-package-tools` 1.93.3, all development-only;
- `nikic/php-parser` 5.9.0. It's a production package, but only through `psy/psysh` (`artisan tinker`), never on a web request's path.

Scramble is a development tool, but it wasn't in the user's list, so the PR says so.

### Not here

Running `composer audit` in CI, so the next advisory doesn't sit unnoticed for weeks, is split out as #253. It's a CI policy decision: should an advisory fail unrelated PRs, or should a nightly job open an issue?

---

## [2026-10-22] Composer requires PHP 8.4.27 or later (#248 follow-up)

**Scope:** `composer.json`, `composer.lock`, `tests/Feature/Security/PhpSecurityFloorTest.php`.

### Why

The deploy guard (#248, PR #250) only runs at deploy time. Composer's own platform check reaches every machine: `composer install` refuses an older PHP, and the generated `vendor/composer/platform_check.php` stops the app from booting on one. The floor was `^8.3`, which let any vulnerable 8.3 or 8.4 through. The user approved raising it (2026-10-22).

### What

- **`"php": "^8.4.27"`.** The project already runs PHP 8.4 (CLAUDE.md), so this excludes 8.3, which the app never targeted, and every 8.4 without the php2shell fixes.
  - The guard stays the precise check: `^8.4.27` still admits 8.5.0–8.5.11, which Check 10 refuses.
- **`composer.lock`** was updated with `composer update --lock --no-install`, which changed no package version or commit. Composer also refreshed two repository URLs: `firebase/php-jwt` → `googleapis/php-jwt` and `vlucas/phpdotenv` → `phpdotenv/phpdotenv`. They're the same commits under a new organisation.
- **A new test** fails when `composer.json`'s floor falls below `PhpSecurityFloor::FIXED_RELEASES['8.4']`. The next PHP security release therefore raises both together.

### Found along the way

`composer audit` reports 6 advisories in 5 packages, filed as **#251**. The most relevant is a ReDoS in `symfony/http-foundation` reachable through the `Cache-Control` request header. They're not fixed here: it's a separate dependency update.

---

## [2026-10-22] The deploy guard refuses a PHP without the php2shell fixes (#248)

**Scope:**
- the new `App\Services\Security\PhpSecurityFloor`;
- `VerifyProductionSafety` (Check 10);
- the new `tests/Feature/Security/PhpSecurityFloorTest.php`.

### Why

On 2026-10-21 PHP fixed **CVE-2026-109618** (RCE via OOM corruption) and **CVE-2026-109619** (RCE via stale global state), which researchers dubbed "php2shell". Both are rated CVSS v4.0 9.2, and both let anyone run code on a PHP server without signing in. Exploitation was reported from the day of disclosure. php.net: "There are no complete mitigations, updating is the only safe choice."

Nothing stopped this app from being deployed on a vulnerable PHP:
- `composer.json` allows `^8.3`;
- the guard never looked at the version.

On the day, the dev PC itself served the app through php-cgi 8.4.19.

### What

- **`PhpSecurityFloor::FIXED_RELEASES`** maps each minor version to its first fixed release: 8.3.36, 8.4.27 and 8.5.12.
  - **Check 10** fails the deploy below that release.
  - **It also fails on a minor version missing from the table** (8.2, a future 8.6, an unparseable string). A new PHP version is added deliberately, once someone has checked it carries the fixes, rather than passing silently.
  - **The next PHP security release** is one line in the table, plus `REASON`.
- **The whole version string goes to `version_compare()`.** A distribution's build tag starts with a digit (`8.4.27-1+ubuntu24.04.1+deb.sury.org+1`), so it ranks above the bare release. A pre-release (`8.4.27RC1`) ranks below it and fails, rightly: a release candidate may predate an embargoed fix.
  - A first version compared only the leading `major.minor.patch`. Mutation testing showed that bought nothing for build tags, and it let `8.4.27RC1` through.
- **The command gets the class through `handle()` injection** (documented Laravel behaviour). Its default is the running `PHP_VERSION`; tests bind an instance naming the version, so the suite's own PHP doesn't decide the outcome.

### Decisions worth knowing

- **A distribution's backported fix is refused.** Debian or Ubuntu sometimes patch a CVE without changing the upstream version number, and the guard can't tell such a build is fixed. Deploy on upstream version numbers (Ondřej Surý's packages or the official images). If a distribution's own PHP is ever chosen, add an explicit override for that exact build, then.
- **`composer.json` is unchanged.** Raising its floor to `^8.4.27` would also refuse vulnerable PHP on developers' machines, but it's a dependency change and waits for approval.

### Tests

`PhpSecurityFloorTest`, 15 cases:
- each side of each threshold;
- a release candidate of the fixed release;
- distribution builds of a fixed and a vulnerable release;
- an unknown minor version and a garbage version string;
- "checks the PHP that runs the command".

Five mutations each turned a test red:
- the fixed release counted as vulnerable;
- the 8.4 floor one release too low;
- an unknown minor version passing;
- only the leading `major.minor.patch` compared;
- a hard-coded version in place of the running one.

A sixth, Check 10 printing `[FAIL]` without failing the deploy, **stays green**. Scramble is installed wherever the tests run, so the command always fails there, and no test can see whether a check blocks the deploy. The same is true of Checks 1–9. Filed as #249.

---

## [2026-10-21] Phase C2, neighbourhoods: the reviewed Douala list, aliases, agent areas as references (#167)

**Scope:** `feat/c2-neighbourhoods`.
- `database/seeders/data/douala-neighbourhoods.csv` (97 rows);
- migrations `2026_10_21_000001` to `000004`;
- `LocationSeeder`, `Location`, the `aliases` field in `LocationController` (the location tree), `Profile`;
- the new rule `NeighbourhoodReference`;
- `RegisterAgentRequest`, `UpdateProfileRequest`, `AuthController::registerAgent`;
- the four resources;
- `lang/fr/validation.php`.

New tests: `NeighbourhoodSeedTest` and `ZoneCoverageTest`. `ReferenceSeedTest`, `AgentRegistrationTest`, `ProfileTest`, `PublicAgentProfileTest` and `SignUpRaceTest` are updated. Suite **1204 → 1225**, all green. Plan: `drim-home-fo/docs/superpowers/plans/2026-10-19-client-app-phase-c2-accounts.md`, Part 3.

### Why

Agents describe their areas as neighbourhoods, but the platform had 13, and agent areas were free text nobody could search by. The list now comes from OpenStreetMap's quarters, merged with the platform's 13 and reviewed row by row by the user on a shared sheet (2026-10-20/21). They moved positions, renamed two quarters, added Bonassama, and removed two wrong rows.

### What

- **The list** (`a1ee5d3`), as `name,lat,lng,aliases,osm_id`. Names and positions © OpenStreetMap contributors, ODbL.
- **`locations.aliases`** (nullable jsonb): other names a place goes by, such as Ndobong for Ndogbong, or Makepe for what is now Makepe Missoke. The location tree sends them.
- **`LocationSeeder`** reads the CSV and only ever creates. Aliases are filled only while null, and positions are never rewritten, so admin edits (#226) survive every deploy. The two renamed rows are pinned under their old names, so a fresh database and a migrated one share uuids.
- **The review migration (`000002`)** applies the review to a database seeded before it, once:
  - Makepe → "Makepe Missoke" and Ndokotti → "Ndokoti", renamed **in place**, with the old names as aliases. On the dev database that kept 224 and 222 properties attached, with no re-pointing.
  - Nine corrected positions.

  It has frozen values, does nothing on a fresh database, and has a real `down()`.
- **Agent areas** (`zone_coverage`) are now uuids checked by `NeighbourhoodReference`: a live neighbourhood, never a city or a removed row. A place the list lacks goes in **`zone_proposals`** (at most 5), for #226. Sign-up needs at least one of the two, checked by `after()`.
- **Who sees what:**
  - the public sees names (`zoneNames()`, one query, in the order picked);
  - the owner also gets `zones` (`{id, name}`) and `zone_proposals`, on `auth/me` and the profile;
  - admins see names and proposals.
- **The conversion migration (`000004`)** turns the names agents typed into references:
  - it matches names and aliases without case or accents;
  - what matches nothing becomes a proposal;
  - it refuses to run until the full list is seeded, and leaves uuids alone.

### Decisions worth knowing

- **Rename in place, not merge and retire.** The user removed "Ndokotti" as wrong. It was the same place as Ndokoti, misspelled and misplaced, so renaming its row keeps every reference valid. Nothing is soft-deleted.
- **One-time migration, not a seeder that overwrites.** This follows the seeder-vs-admin rule from #105: a seeder must not write a column an admin can edit.

### Tests

`NeighbourhoodSeedTest` (11) and `ZoneCoverageTest` (10). Thirteen mutations each turned a test red:
- aliases written unconditionally;
- aliases dropped from the tree;
- the old-name pins removed;
- the renames skipped;
- the moves skipped;
- `down()` skipped;
- the fresh-database guard removed;
- the rule's type check removed;
- `after()` removed;
- the conversion ignoring aliases;
- the full-list guard removed;
- `zones` sent to non-agents;
- references shown to the public.

---

## [2026-10-20] A photo change during a publish can no longer skip the publish gates (#243)

**Scope:** `fix/243-photo-changes-vs-publish`. `ListingService::publish`, `MediaService` (`uploadForProperty`, `delete`, `setPrimary`, new `lockUnpublishedProperty` and `owningPropertyId`), `Property::isLive()`, `FreezesPublishedContent`. New `tests/Feature/Concurrency/PhotoChangeDuringPublishTest.php`. Suite **1199 → 1204**, all green.

### Why

The last item of the race-condition inventory (epic #239, from #238 item 5). It was built once #240 and #241 had merged, because it uses both of their locks. The #102 freeze is checked by the policy before the write. A publish committing in between let a photo upload, delete or new cover land on a live listing, past the publish gates (at least three photos, sharpness, near-duplicates).

### What

- **`publish()`** locks the listing's property after the agent and before the media gate. Users before properties, on every path, so no lock cycle is possible.
- **Photo writes** (upload, delete, set as cover) lock that property and check the freeze **again under the lock**, refusing as the policy would: same `CONTENT_IS_PUBLISHED` code, same wording.
  - The upload says "property", as `PropertyPolicy` does. Delete and set-as-cover say "photo".
  - An avatar has no property and takes no lock.
- **The rule has one source:** `Property::isLive()`, used by the policy concern and the service. `deniedBecausePublished()` is public static, so the service gives the same refusal.
- **`delete()` removes the file after the row commits.** A delete refused under the lock must not leave a photo pointing at a file that is gone.
- **Found while building:** the issue named delete and set-as-cover. Uploads needed the re-check too, since #241's lock alone just queued an upload behind a publish and then added photos to the live listing.

### Tests

`PhotoChangeDuringPublishTest` (5). Three go through the real endpoints, with a query listener publishing the listing straight after the policy's freeze check passes. Two pin the lock order: before the publish reads the photos, and before a delete or a cover change writes.

Five mutations each turned their test red:
- the publish's property lock removed;
- the re-check removed;
- the lock removed but the re-check kept;
- the file deleted before the row;
- the owner never resolved.

---

## [2026-10-20] Two minor races from the inventory: role double-click, stale trust score (#238)

**Scope:** `fix/238-role-and-trust-score`. `UserModerationService::assignRole`, `TrustScoreService::recompute`. New `tests/Feature/Concurrency/RoleAndTrustScoreRaceTest.php`. Suite **1150 → 1153**, all green.

### Why

#238 held the race inventory's five info items (epic #239). The user's decisions, 2026-10-20:
- items 1 and 2: fixed here;
- item 3 (subscribe idempotency): #242, to be fixed **with the pricing page** (fo#64);
- item 4 (avatar orphan): won't fix, storage-only;
- item 5 (photo change during a publish): #243, after #240 and #241 merge.

### What

- **Role assignment** is one `insertOrIgnore` (`INSERT … ON CONFLICT DO NOTHING`, from the query builder docs). It replaces `syncWithoutDetaching()`, which read the roles and then inserted, so a double click died on `role_user_user_id_role_id_unique`. `stripRole()` detaches, so no soft-deleted pivot row is skipped over.
- **`recompute()`** reads the counters from the `trust_scores` row it has locked. Before, they came from the row read at the start, so a no-show counted in between was missing from the saved score until the next recompute. The callers that hold other locks (report, visit) take this one last, so no lock cycle is possible.

### Tests

`RoleAndTrustScoreRaceTest` (3). The trust-score test asserts that its competing increment ran. The role test runs its competitor in the gap if there is one, and after otherwise.

A catch-and-savepoint fix for the role couldn't be tested in-process: the competing row, inserted inside the savepoint, is rolled back along with the loser. `insertOrIgnore` has no gap to test.

Two mutations turned their tests red: `syncWithoutDetaching` restored, and the trust row lock removed. The stale-score test failed against the old code (50 instead of 46).

---

## [2026-10-20] The race inventory's low findings (#237) and the scheduler's locks (#231)

**Scope:** `fix/race-conditions-low`. `VerificationService::submit`, `ReviewService::submit`, `MediaService::uploadForProperty`, `SocialAuthService::resolveUser` (lookups split into `findExisting`), `OAuthStateService::consume`, `routes/console.php`. Migration `2026_10_20_032010_add_one_pending_verification_per_user_index`. New `tests/Feature/Concurrency/RaceInventoryLowTest.php`. Suite **1150 → 1156**, all green.

### Why

The rest of the race-condition inventory (epic #239). The Mediums are in #240. Each of these is check-then-act; the losing request got a 500, or left state the platform shouldn't hold.

### What

- **Identity submit:** a partial unique index allows one pending verification per user (`identity_verifications_one_pending_per_user_unique`), built CONCURRENTLY with a duplicate probe first, like wave 1. The loser gets `VERIFICATION_PENDING`, and its uploaded files are deleted. One pending row at a time also bounds the attempt count.
- **Review submit:** the violation on `reviews_visit_id_unique` maps to `REVIEW_ALREADY_SUBMITTED`, as report submit does (QUAL-8).
- **First uploads:** the property's row is locked before the photo count that decides the cover and the order.
- **First social sign-in:** the insert runs in a savepoint. On a violation the lookups run once more, which signs in the account the other callback created, and still refuses an email owned by a different account. Once, not recursively: a violation the lookup can't explain stays an error.
- **OAuth replay:** `Cache::add()`, the docs' atomic "store if not present", replaces `has()` then `put()`. The TTL is clamped to 1 second, so the exact expiry second doesn't read as "already used".
- **#231:** `Schedule::useCache(config('cache.limiter'))`. The overlap locks move to the non-evicting instance that deploy check 9 already guards. `useCache` is the documented API; the Redis store's `lock_connection` would have reached further, but the docs never mention it.

### Tests

`RaceInventoryLowTest` (6). The competing request is a `DB::listen` hook that lands right after the read the race exploits and before the colliding write, **outside** the code's savepoint. Inside it, the competitor's row would be rolled back with the loser, and the social sign-in's second lookup could never find it. The upload lock is pinned by order; the OAuth test runs on real Redis, because the array store has no atomic `add`. All six failed against the old code. Seven mutations each turned their test red:
- the property lock removed;
- the second social lookup removed;
- the social savepoint removed;
- the review violation left unmapped;
- the identity files kept on a lost race;
- `has()`/`put()` restored;
- the scheduler on its default store.

---

## [2026-10-20] Race-condition inventory, and its four medium fixes (#239: #233–#236)

**Scope:** `fix/race-conditions-medium`. `AuthService::login`, `VisitService::cancel`/`dispute`, `VerificationService::approve`/`reject`, `ListingService::publish`. New `plan/audit/race-condition-findings.md` and `tests/Feature/Concurrency/RaceInventoryTest.php`. Suite **1150 → 1157**, all green.

### Why

The user's pre-launch hardening track, after the sign-up race (#228) and slow-query tracking (#232). Every state-changing path was classified: 71 write routes, 5 schedules, the media job and the queued notifications. The inventory lists the gaps and every protected path with what protects it. Nothing reached High; these four are the Mediums. The lows are #237 and #231, and #238 is info.

### What

- **#233, login:** the attempt is counted **before** the password check, with `RateLimiter::increment()`'s return value as the check. That is the docs' pattern for an endpoint receiving simultaneous requests, and it's atomic on Redis. Before, a parallel burst all passed `tooManyAttempts` during bcrypt. The boundary is unchanged: the 10th attempt is allowed, the 11th refused. A success still clears the count.
- **#234, visits:** `cancel()` and `dispute()` check the status on the locked row only, as `accept()` does. The pre-lock check on the passed-in model is gone, not duplicated.
- **#235, identity review:** `approve()` and `reject()` run in a transaction around a new `lockPending()`, which re-reads under `lockForUpdate` and re-checks PENDING. `IdentityVerified` and the rejection email go out after commit, so only the decision that stood has side effects.
- **#236, publish:** a transaction that locks the agent's `users` row, then re-reads the listing. The "already live" check, the quota count and the status change happen under that lock, so one agent's publishes run one at a time. `syncForListing` stays after commit, as before.

### Tests

`RaceInventoryTest` (7). Each race is reproduced at the moment it would land:
- **The login burst:** the hasher starts a second login while the first is being checked.
- **Visits and identity:** a row changed behind a model that is already loaded.
- **Publish:** lock ordering, pinned because one connection can't contend with itself.

All but the lock-order test failed against the old code for the reason they name. The lock-order test failed first on a pattern bug (PostgreSQL quotes `"aggregate"`), so it was proven separately. Six mutations each turned their test red: the agent lock removed, the listing re-read removed, the identity re-check removed, the cancel and dispute re-checks removed, and the old login order restored.

---

## [2026-10-20] Slow-query tracking (#229, #230)

**Scope:** `feat/slow-query-tracking`. New `QueryMonitoringServiceProvider`, `App\Services\Monitoring\QueryMonitor`, `config/monitoring.php` and a `slow-queries` log channel; `CheckExpiringSubscriptions` eager-loads `user`; `phpunit.xml`, `.env.example`. New `tests/Feature/Performance/QueryMonitoringTest.php`. Suite **1150 → 1160**, all green.

### Why

Nothing recorded a slow query, a request that spent too long in the database, or an N+1 (#229). A slow page would reach production and stay slow until someone complained, and even then nothing would say which query did it. Turning on lazy-loading protection across the suite on `main` first found only two violations. So the protection is a switch, not a refactor.

### What

- **Lazy loading is forbidden** (`Model::preventLazyLoading()`). Outside production a lazy load throws, so the suite fails on a new N+1. In production `handleLazyLoadingViolationUsing` logs it instead, once per model and relation per unit of work, and the page still works. The handler is passed as `null` outside production on every boot. It is static, so a production handler set by one test would otherwise outlive it.
- **One slow query** over `monitoring.slow_query_ms` (250) is logged as `Slow query` with `ms`, `sql`, `connection` and `origin`. **Bindings are never written**: they carry emails, phone numbers and document hashes.
- **A unit of work's total.** When a request, command or job's queries add up past `monitoring.query_budget_ms` (1000), it is logged once as `Query budget exceeded`, on the query that crosses the budget, with the count so far. Many quick queries point at an N+1; a few long ones point at a missing index.
- **Origin.** The innermost job (`Queue::before`/`after`) comes first. It is a stack, so a job dispatched synchronously hands the origin back when it ends. Then the route template (`Route::current()`, e.g. `GET api/v1/listings/{listing}`), then the command (`CommandStarting`), then `unknown`.
- **`QueryMonitor` is bound scoped.** The queue worker and Octane flush scoped instances before each job or request, so each job gets its own budget with no reset code of ours.
- **#230:** `subscriptions:check-expiring` eager-loads `user`; it was one query per expiring subscription. `PlanSchemaTest` lazy-loaded `currency` in the test itself and now eager-loads it.
- **Its own provider**, not more of `AppServiceProvider`, which already holds the limiters, the API docs and the boot-time assertions.
- **`phpunit.xml` pins both thresholds high**, so the suite's own migrations and fixtures don't fill the log. `QueryMonitoringTest` sets its own thresholds.

### Docs check

Every framework API was checked against the v13 docs: `preventLazyLoading`, `handleLazyLoadingViolationUsing`, `DB::listen`, `Queue::before`/`after`, the Artisan events, `scoped`, `Route::current()` and `WithConsoleEvents`. There are two departures:
- A job that throws is caught with `Event::listen(JobExceptionOccurred::class)`, because the `Queue` facade documents no hook for it.
- The channel's retention key is `days`, which the installed `LogManager` reads, where the logging docs name `max_files`.

`DB::whenQueryingForLongerThan` was considered and not used: it watches only the default connection and gives no query count.

### Tests

`QueryMonitoringTest` has 10 tests. The slow queries are real (`pg_sleep`), not invented `QueryExecuted` events. The per-job budget runs a real `queue:work --stop-when-empty` over the database queue: two jobs under the budget, then one over, and only the third is reported. Twelve mutations each turned their test red:
- protection removed;
- the handler set only in production;
- the threshold ignored;
- bindings written;
- the path logged instead of the template;
- the job stack never popped;
- the job's internal name logged instead of its display name;
- singleton instead of scoped;
- the budget reported on every query;
- lazy loads not deduplicated;
- the route ranked above the job;
- the command never recorded.

`ScheduledScanTest`'s expiring scan now guards #230: it throws without the eager load.

The worker test passes `--memory=4096`. It shares the suite's process, which is past the worker's 128 MB default by the time it runs, so the worker stopped after one job with exit 12 (`EXIT_MEMORY_LIMIT`). The test passed alone and failed in the full suite; forcing `--memory=1` reproduced the failure in isolation.

---

## [2026-10-20] Phase C2, account hardening (#225, #224, #223)

**Scope:** `feat/c2-account-hardening`. New `NormalizesEmail` request trait, `User` email mutators, migration `lowercase_user_emails`; `AppServiceProvider` account limiters and `config/throttle.php`; `lang/fr/{auth,passwords,validation,pagination,notifications}.php` and `lang/fr.json`; the five account notifications; `EmailVerificationController` and `EmailChangeController` redirect paths; `AuthService::register()` duplicate handling; `.env.example`, `phpunit.xml`. Suite **1150 → 1173**, all green. Spec: `drim-home-fo/docs/superpowers/specs/2026-10-19-client-app-phase-c2-accounts-design.md` §4. Plan: `drim-home-fo/docs/superpowers/plans/2026-10-19-client-app-phase-c2-accounts.md`, Part 2.

### Why

Client Phase C2 opens sign-up and sign-in to the public, mostly on phones, in French. Four things would have hurt from the first day:
- **Addresses were case-sensitive.** PostgreSQL compares text exactly, and a phone capitalises the first letter of a field, so a user could be locked out, and one inbox could hold two accounts (#225).
- **Account limits were per IP.** On mobile data thousands of phones share one address, so strangers used up each other's sign-up and sign-in budget (#224).
- **Everything users read was English:** form errors, the sign-in failure, and the account emails (#223).
- **Two simultaneous sign-ups for one address** (a double click, a retry) both passed validation, and the second got a server error.

### What

- **Email case.** `User` stores `email` and `pending_email` trimmed and lowercased whoever writes them. `NormalizesEmail` does the same to the input of login, both sign-ups, forgot and reset password, and the email-change request, before validation. The migration lowercases stored rows, and aborts, naming them, if two differ only by case.
- **Account limits.** `login`, `register` and `password-reset` count per visitor (`visitorKey()`, as in C1), under a shared per-IP ceiling, `throttle.account_per_ip_per_minute`. The per-email budgets keep their sizes and key on the stored form of the address.
- **French.**
  - `lang/fr` translates every key of the framework's English files, with neutral wording ("Le champ :attribute …") because French agrees in gender, and the field names people know.
  - The account emails take their copy from `lang/fr/notifications.php`, and the mail template's strings come from `lang/fr.json`.
  - `APP_LOCALE=fr`, pinned in `phpunit.xml`.
  - The links point at `/email-confirme`, `/email-modifie` and `/nouveau-mot-de-passe`. `APP_NAME` in `.env.example` is DrymHome, because the emails sign off with it.
- **The sign-up race.** `AuthService::register()` catches the unique violation on `users_email_unique`, and only that constraint, and answers 422, "Cette adresse e-mail est déjà utilisée." Any other violation stays an error.
- **Split out:** the later client paths and notification texts (#227).

### Tests

`EmailCaseTest`, `AccountRateLimitTest`, `FrenchMessagesTest`, `AccountEmailsTest` and `SignUpRaceTest` are new; the verification and email-change redirect assertions now pin the French paths. Every new test was proven by breaking the code it protects:
- the trait removed from `LoginRequest`, and the migration's probe removed;
- sign-up keyed by IP again, the ceiling dropped, and the per-email reset budget dropped;
- the locale switched back to English;
- the old paths put back, and the fallback-link translation dropped;
- the constraint-name check removed, which the race guard caught only after the test was fixed: its first version failed on a null uuid, not on the collision it meant to recreate.

---

## [2026-10-18] The rate limiter gets its own Redis instance (#201)

**Scope:** `fix/201-limiter-own-redis`. `config/cache.php` (new `limiter` setting and store), `config/database.php` (new `limiter` Redis connection), `VerifyProductionSafety` check 9, `phpunit.xml`, `.env.example`. New `tests/Feature/Security/LimiterIsolationTest.php`.

### Why

Eviction applies per Redis instance. Production must cap the cache's instance with an eviction policy, so counters kept beside the cache could be evicted, and anyone flooding the cache with distinct searches could reset their own limits. #201 had left this to the deployment phase; it is settled before the auth screens, which add more throttled routes.

### What

- **Its own store.** `cache.limiter` (`CACHE_LIMITER_STORE`, default `limiter`) is the store the framework's `RateLimiter` is built on. The `limiter` store uses a `limiter` Redis connection (`REDIS_LIMITER_*`), defaulting to the main Redis server, database 2: nothing changes locally or in CI. Production points it at a second instance that never evicts (prodLog).
- **Deploy check 9.** Fails when the limiter uses the default store, shares the cache's Redis instance (host and port, or URL; "localhost" counts as 127.0.0.1), or its instance evicts (`CONFIG GET maxmemory-policy`). Warns when the policy cannot be read and when the cache's instance has no `maxmemory`.
- **Tests keep their counters in the array store** (`CACHE_LIMITER_STORE=array` in `phpunit.xml`), flushed between tests as before; `REDIS_LIMITER_DB=13` keeps any Redis use away from a developer's data.

### Tests

`LimiterIsolationTest`: the shipped default (read from the config file with the phpunit override removed), and every branch of check 9, with fake Redis connections answering `CONFIG GET`. The real phpredis reply shape (`['maxmemory-policy' => 'noeviction']`) was checked against a live Redis 8. Five mutations each turned a test red: the default pointing back at the cache store, the shared-instance comparison removed, any eviction policy accepted, the cap warning dropped, and the warning shown always.

---

## [2026-10-17] Phase C1, demo photos

**Scope:** `feat/c1-demo-photos`. Migration `add_pool_key_to_media_table`; `Media::isPooled()`; `MediaPipeline` (`poolVariantPath`, `buildPoolVariants`, `writeDerivatives` takes a path resolver); `MediaVisibilityService::conceal()`; `VerifyProductionSafety` check 8; new `DemoPhotoPool`, `demo:photos`; `DemoContentSeeder`. Suite **1128 → 1140**, all green. Spec: `drim-home-fo/docs/superpowers/specs/2026-10-16-client-app-phase-c1-live-data-design.md` §4.

### Why

The client app leaves its fixtures for this API, and the fixtures' placeholder images go with them. The demo catalogue needed real photos without a file per media row: about 37,500 rows would mean about 225,000 files.

### What

- **The pool.** 82 openly licensed photos found through Openverse (CC0, public domain, CC BY, CC BY-SA; each credited with creator, source and licence in `CREDITS.md`), committed under `database/seeders/demo-photos/`: longest side at most 1,600 px, at most 170 KB each, 12 MB in all.
  - `media.pool_key` points a demo row at one of them.
  - `variantPath()` resolves a pooled row to `demo/{key}/{w}.{fmt}`.
  - `demo:photos` builds the variants with the production ladder and encoder, keeping existing files. `demo:seed` runs it. The full pool is 312 files, about 17 MB, built in about a minute.
- **Guards.** Concealing a pooled row flips its flag and never moves the shared files. `app:verify-production-safety` fails on any pooled row. A test pins that deleting a pooled row never deletes the pool, which the fix for #202 must keep.
- **No demo avatars.** A stock portrait would present a real person as a fictional agent; the card shows initials.
- **Deterministic.** The photo for a slot depends on the type, caption, listing seed and position alone; repeated runs stay byte-identical, `pool_key` included.

### Tests

`DemoPhotoPoolTest`, `DemoMediaSafetyTest`, `DemoPhotoCreditsTest`, and new cases in `DemoContentSeederTest` and `MediaPipelineTest`. Each was proven by breaking the line it protects.

### Notes from execution

- **Choosing the photos.** The user picked from two contact sheets. Openverse's thumbnail service fails on every Wikimedia Commons image, so the first sheet showed those tiles blank; the second used locally made thumbnails. Its house candidates came from district and city searches, after country-name searches matched news captions rather than buildings.
- **Size cap.** Six detailed photos stayed above 170 KB at 1,600 px even at the lowest JPEG quality, so the build shrinks such a photo (from the original) until it fits; they are 922 to 1,440 px wide.
- **An untested branch, now pinned.** No test covered a source narrower than every rung of the ladder, the branch `writeDerivatives()` was rewritten around. `MediaPipelineTest` now does: a 300 px upload still gets the smallest rung, at 300 px.
- **Varied galleries (final review).** `DemoPhotoPool::pick()` stepped 3 through a category per position, which shares a factor with the six industrial photos: every Industrial gallery alternated two photos. It now steps 1, which shares none with any category size (3 to 8). `never repeats a photo in a gallery while its category still has an unused one` failed on the old step (2 distinct where 6 were available).
- **`view-03` replaced (#208).** The round-1 pick credited as "Poland_4094 - Nazi Murder", a memorial wall, was the "Vue depuis la fenêtre" photo. Round 2's title screen had never been applied to round-1 picks. The user chose "Quarter Bali à Douala Cameroun" (CC BY-SA 4.0, Olivier Charly1) from a sheet of the 13 round-1 candidates that had shown blank and 20 new, screened city views. `DemoPhotoCreditsTest` now fails on any credited title naming a memorial, a killing or a war; it failed on the old `view-03` alone. Its old variants had to be deleted before `demo:photos`, which keeps existing files.

---

## [2026-10-16] Phase C1, visitor and cache

**Scope:** `feat/c1-visitor-cache`. New `config/trustedproxy.php`, `config/throttle.php`, `config/catalogue.php`; `AppServiceProvider` limiters; `routes/api.php`; new `CatalogueCache` and `BumpsCatalogueCache`; the four public listing controllers; `UserModerationService`, `ListingTakedownService`, `SeedDemoContent`. Suite **1066 → 1128**, all green. Spec: `drim-home-fo/docs/superpowers/specs/2026-10-16-client-app-phase-c1-live-data-design.md`. Plan: `drim-home-fo/docs/superpowers/plans/2026-10-16-client-app-phase-c1-live-data.md`.

### Why

The client app moves from captured fixtures to this API, through its Nuxt server. Laravel saw that server, not the visitor, and the public read routes had no throttle at all. The catalogue will be large, so the user asked for caching now rather than after launch.

### What

- **Proxy trust.** `X-Forwarded-For` is believed only from `TRUSTED_PROXIES`, never `*`. The API stays publicly reachable for webhooks and the admin app.
- **Rate limits by device.**
  - A LAN or a carrier-grade NAT puts many people behind one IP. Guests are therefore limited per device, using the `X-Device-Id` the Nuxt server sends, believed only from a trusted proxy and only as a UUID.
  - Every request also counts against a 1,000/min per-IP ceiling, which stops clients that drop cookies.
  - A new `public` limiter (120/min) covers every public read; `api` stays at 60/min.
  - The `X-RateLimit-*` headers describe whichever budget is closer to running out: Laravel keeps the headers of the limit with the fewest attempts left.
- **Redis** is the cache and rate-limiter store, through phpredis. Tests use Redis databases 14 and 15.
- **The catalogue cache.**
  - The feed (first five pages), the map, single listings and the tree are cached for 60 s; property types and amenities for an hour.
  - Keys carry the canonical filters, the page and the fenced country. Values are JSON-ready arrays.
  - Version keys, bumped after commit by model events and by the two bulk paths, empty a family in one increment.
  - The listing route binding still runs on a hit, so a listing that leaves the market answers 404 at once.

### Tests

`TrustedProxyTest`, `VisitorRateLimitTest`, `RedisCacheStoreTest`, `CatalogueCacheTest` (query counts on Redis: a hit reads no listing, property or media table), `CatalogueInvalidationTest` (every write path). Each was proven by breaking the production line it protects.

### Notes from execution

- **Header source.** The `X-RateLimit-*` headers report whichever limit has the fewest attempts left, as Laravel 13's `ThrottleRequests::getHeaders()` chooses it. This was corrected during execution; the headers follow the closer budget, not a fixed one.
- **Cache-off query counts.** `ListingTrustPayloadTest`, `MapTest` and `ListingEagerLoadTest` set `catalogue.cache.ttl` to 0, so they keep measuring the uncached build rather than a cache hit.
- **Test proxy setting.** `phpunit.xml` sets `TRUSTED_PROXIES` empty, so tests never depend on a developer's `.env`.
- **Test rate limits (#205).** `phpunit.xml` also pins the four `*_RATE_LIMIT_*` variables to their production defaults. A developer `.env` raises them for the client's browser tests, and `RateLimitTest` went red against it (`X-RateLimit-Limit` 100000, not 60).
- **A cache bump fails soft (final review).** `CatalogueCache::bump()` used to throw if Redis failed after commit. `UserModerationService::suspend()` bumps before `syncForAgent()`, so a Redis blip left a banned agent's photos public for good (#113), skipped the audit row, and dropped any after-commit callback queued behind it (queued jobs, notifications); the quota sweep had the same path. The bump now reports the error and lets the write finish; a missed bump only leaves entries stale until their 60 s lifetime ends. Test: `still takes a suspended agent's photos down and audits it when the cache fails mid-bump` (a store whose `increment` throws), proven against both the old code and a catch that swallows instead of reporting.

---

## [2026-10-10] Phase B Stage 2 prerequisites

**Scope:** `fix/phase-b-capture-prereqs`. `SearchListingRequest`, `MapListingRequest`, new `Database\Seeders\Support\ReferenceUuid`, the four reference seeders, `DemoContentSeeder`. Three defects that would have made the client fixtures wrong or non-deterministic.

### Fixes

- **#185** An upper bound sent alone (`max_price`, `max_bedrooms`) was rejected with 422, because `gte:min_price` fails when the field is absent. The comparison is now applied only when the lower bound is present, on `/listings` and `/listings/map`. A bound below its minimum is still rejected.
- **#193** `HasUuid` drew a random v4 uuid for every reference row, so each `migrate:fresh --seed` gave Akwa or "Apartment" a new id. `PropertyTypeSeeder`, `LocationSeeder`, `AmenityCategorySeeder` and `AmenitySeeder` now pin the uuid to a uuid5 of the row's natural key (`ReferenceUuid::pinned()`). `updateOrCreate`/`firstOrCreate` stay as they were: only rows a seeder creates are affected.
- **#189** `DemoContentSeeder` wrote Faker's Latin for titles, descriptions and alt texts. They are now French (type noun + "à" + neighbourhood; three sentences from a type-appropriate bank; photo captions), with typographic apostrophes. Every non-text column is byte-identical: the sha256 of a non-text projection of `market_activities`, `properties`, `media` and `trust_scores` matched before and after (`22d27f23...6d1b`, 392 listings).

### Tests

`UpperBoundFilterTest` (new), `ReferenceSeedTest` (natural-key uuids), `DemoContentSeederTest` (French copy). Each was proven by breaking the production line it protects.

---

## [2026-10-06] Phase B Stage 1: backend prerequisites for the client app

**Scope:** `feat/phase-b-backend`. Seeders (`LocationSeeder` rewritten, new `AmenitySeeder`, new dev-only `DemoContentSeeder` + `demo:seed` command), `PublicUserResource`, `ListingService`, `ListingController::show`, one index migration. Suite **986 → 1060 / 2592 → 2971**, all green. Plan: `plan/superpowers/2026-10-05-phase-b-stage-1-backend.md`. Spec: `drim-home-fo/docs/superpowers/specs/2026-10-05-client-app-phase-b-design.md`.

### Why

The client app captures real API responses as committed fixtures, and the six approved screens need data the backend could not serve. The listings payload had no trust score for the feed tile; the database was empty; and `LocationSeeder` was orphaned and broken — it inserted through `DB::table()` without the NOT NULL `uuid`, so it had never been able to run.

### What

- **Reference data.** `LocationSeeder` rewritten through the model with `withTrashed()->firstOrCreate` (idempotent, respects soft-deletes); new `AmenitySeeder`. Both wired into `DatabaseSeeder`. Neither overwrites an admin-editable column (the #105 rule).
- **Trust on the listing payload.** `user.trust.score`, eager-loaded on the feed, the agent profile and the detail page. Emitted as the decimal string, like every other decimal in this API.
- **A lean feed.** `tileEagerLoads()` shared by `search()` and `forAgent()`: at most three IMAGES per listing (concealed excluded), ordered cover-first (`is_primary DESC, order, id`), plus `media_count`. No amenities — no tile renders them.
- **One property subquery instead of six** correlated `EXISTS`, behaviour-preserving; null and `[]` filter values dropped, `false` and `0` kept.
- **Deterministic pagination** — an `id` tiebreaker on every sort.
- **Indexes.** `(available_from, id)`; dropped `media_mediable_lookup_index`, an accidental duplicate of the index `morphs()` already creates.
- **Detail page** loads the agent's profile and orders its gallery cover-first.
- **`/listings/map` pins carry the cover image** (#152): chosen exactly as the feed tile chooses it — images only, not concealed, cover first — as a `MediaResource`-shaped `image`. It used to return the raw upload path, which production deletes after processing, and an `.mp4` path whenever a video was primary.
- **`SearchIndexTest` derives its SQL from `ListingService::search()`** (#153) instead of a hand-written string, which had silently gone stale when the `id` tiebreaker landed — it was asserting a query the app no longer ran.
- **`DemoContentSeeder`** — 5,000 listings by default, deterministic (fixed UUIDs, faker seed and clock) so fixtures stay diffable, skewed by neighbourhood so query plans are realistic, with processed images, verified publishing agents on Agent Pro, rent and sale. Sales span every property type (#154) — they had all landed on Rooms because sales and types rotated on the same `i % 7`. Refuses production; refuses to re-seed over an existing catalogue.

### Review fixes (#170-#176, #179)

- **#170** map pin `id` was `(int) uuid`, so 204 of 500 pins shared `id: 0`. The UUID is now aliased to `listing_uuid` (not the model key) and emitted as `id`; the model is still hydrated, so every other pin field keeps its casts.
- **#172** `MediaResource.url` is `null` for a processed image (`Media::isProcessed()`); videos and unprocessed images keep it. New `MediaResourceUrlTest`.
- **#171** MapTest asserted on a `json_encode`d string that escapes the slashes it searched for; it now asserts `url === null` on the decoded pin.
- **#173** the map page query orders `created_at DESC, id DESC` (page query only). Plan at 5,000 listings: 6.5 ms (early-exit limit) to about 18 ms (full scan + top-N sort); it now scales with active listings. #37 untouched.
- **#175** the cover subquery binds `(new Property)->getMorphClass()`; the test registers a morph map and restores it in `finally`.
- **#179** the #173 ordering test inserted rows in `created_at` order, so `ORDER BY id DESC` alone passed it. `created_at` is now a permutation of insertion order (`addMinutes(($i * 7) % 503)`) with listing 100 forced onto listing 200's minute to exercise the `id` tiebreak; the expected list is computed in PHP. Proven red under `id DESC` alone and under no `ORDER BY`.
- **#174** demo sales: 392 listings, exactly 8 sales per property type. **#176** `market_activities.type` joined the determinism projection.

### Lessons worth keeping

- **Thirteen tests in this work could not fail for the reason they named**, every one because its fixture sat where correct and broken code give the same answer. Each new test was proven by mutating production code and watching it go red.
- **Reset a dev database with `migrate:fresh`, never a hand-picked `TRUNCATE`.** `profiles.avatar_media_id` is the only foreign key into `media`, so `TRUNCATE media … CASCADE` silently deleted every profile. `RefreshDatabase` never truncates, so no test could see it.

## [2026-09-20] #141: My plan lists only enforced entitlements

**Scope:** `SubscriptionResource` (both embedded plans), 2 tests in `SubscriptionCurrentEndpointTest`, `plan/flows/03-subscription-paywall.md`. No migration. Suite **984 → 986 / 2582 → 2592**, all green. **Last item of epic #136.**

### Why

`GET /subscriptions/current` embedded the admin-shaped `PlanResource`, so `effective_plan.features` and `paid_plan.features` listed **every seeded feature**. An agent on a Pro trial was told they had `listing_analytics`, `lead_management`, a response-time badge and zone coverage — none of which gate anything. That is decision D4's problem (#130 fixed pricing, #132 gave pricing a clean shape) surviving one screen along, on My plan.

It also returned the English `description`, which a client cannot translate.

### What

Both plans now use `PublicPlanResource`: enforced `entitlements` only (via `App\Enums\EnforcedFeature`), no description, `{}` when a plan has none. `PlanResource` stays on `GET /admin/plans`, which is where an admin configures features and therefore must see all of them.

**Contract change:** `effective_plan.features` → `effective_plan.entitlements`, same for `paid_plan`; `description` is gone. No deployed client.

### Tests

2 in `SubscriptionCurrentEndpointTest`: the entitlement map holds only `max_active_listings` and the payload no longer mentions the unenforced slugs, and the plan's key set is exactly the public shape (no `features`, no `description`). No existing test asserted either field, which is how it survived #130.

## [2026-09-20] #53: rented and sold become real states

**Scope:** `ListingService::conclude()` plus source-state guards on `publish()`/`archive()`, `MarketActivityPolicy::conclude`, `ListingController::conclude()`, route `POST /listings/{listing}/conclude`, new `tests/Feature/Listing/ConcludeListingTest.php`, one `MediaTakedownTest` case reworked, `plan/flows/lifecycles.md`. No migration. Suite **973 → 984 / 2557 → 2582**, all green.

### Why

`MarketActivityStatus::SOLD` and `RENTED` existed and **nothing ever set them**, so the board kept advertising homes that were already taken. The audit (QUAL-14) offered "wire them into a real flow or drop them"; decision D3 picked wiring them in, and the My listings screen has the action.

### What

`POST /listings/{listing}/conclude`, owner-only:
- **The outcome comes from the listing's type** — `RENT` → `RENTED`, `SALE` → `SOLD` — rather than from the request, so a rental can't be marked sold.
- **Only from `ACTIVE`** (`422 LISTING_NOT_CONCLUDABLE`).
- **Photos come off the public disk**, the same `syncForListing` archive runs: nothing links to them any more (#113).
- **The plan slot comes back**, because the quota counts live listings. That is the incentive that keeps the board honest: leaving a let home published is what costs an agent a slot.
- **Not gated on publishing rights.** An agent whose publishing was revoked must still be able to say a home is taken.

### The guards, and the one the audit got wrong

The audit called out that "publish can flip an ARCHIVED listing back to ACTIVE". **That is a shipped flow, not a defect**: unpublish → edit → republish is the only way to change a live listing (#102), and `FrozenPublishedContentTest` covers the warning that goes with it. Guarding publish to `DRAFT` only would have broken it.

What is refused is narrower, and each has a code:
- `publish` on a live listing → `LISTING_ALREADY_ACTIVE`
- `archive` on an archived listing → `LISTING_ALREADY_ARCHIVED`

Publishing from `ARCHIVED`, `RENTED` or `SOLD` stays legal — that's re-letting.

### Tests

11 in `ConcludeListingTest`: rental → rented, sale → sold, refused when not live, forbidden for another agent, gone from the public feed, photos concealed, the freed plan slot proven by publishing another listing, re-listing a concluded one, both new guards, and **archived → active still works**.

`MediaTakedownTest`'s "concealing twice does not lose the files" archived twice to conceal twice, which the new guard refuses. It now calls `MediaVisibilityService::syncForListing()` directly — the sweep, a takedown and a revoke can still sync one property in sequence, which is the case that must stay idempotent.

## [2026-09-19] #135: the avatar becomes uploaded media

**Scope:** migration `move_profile_avatar_to_media`, `Profile` (`avatarMedia`, `media`), `MediaService::replaceAvatar()`/`removeAvatar()`, `ProfileService::markCompletionIfReached()`, `ProfileController::storeAvatar()`/`destroyAvatar()`, `StoreAvatarRequest`, routes `POST|DELETE /profile/avatar`, `ProfileResource` + `PublicUserResource` (`avatar_url` → `avatar`), `UpdateProfileRequest` (rule dropped), new `tests/Feature/Profile/AvatarUploadTest.php`, `ProfileTest` updated, both schema-sweep allowlists, `plan/media-pipeline.md`. Suite **964 → 973 / 2520 → 2557**, all green.

### Why

The profile only ever accepted an avatar **URL** (`'url', 'max:2048'`), and `PublicUserResource` published it. So there was no way to upload a photo, and any external URL was fetched by every viewer's browser: a tracking pixel that logs who looks at which agent, or an image that changes after moderation.

### What

- **`POST /profile/avatar`** (multipart, `avatar`) and **`DELETE /profile/avatar`**. Upload stores the file, attaches it to the profile as `media`, sets `profiles.avatar_media_id` and queues `ProcessMediaUpload` — the same path a listing photo takes, so EXIF is stripped once and derivatives are built.
- **Replacing an avatar deletes the previous row and file.** A profile has one avatar; orphaned files nobody can reach are storage nobody audits.
- **The avatar is never `is_primary`.** That flag picks a cover out of many photos, which a profile doesn't have, and the partial unique index on `(mediable_type, mediable_id) WHERE is_primary` rejects a second primary while the old avatar still exists. The first implementation set it and the index caught it.
- **`avatar_url` is gone** — column, validation rule and resource field. Both resources now return `avatar` as a `MediaResource`, so clients get derivative widths like everywhere else.
- **Validation is tighter than a listing photo:** images only, 5MB, `mimes` and `mimetypes` together. An avatar renders at a few hundred pixels; a 50MB allowance would only buy storage nobody looks at.

### The trap this had to avoid

Profile completion is worth a grant and requires an avatar, and it was judged **only** inside `ProfileService::update()`. With the avatar on its own endpoint, an agent who wrote their bio first and uploaded their photo last would never have crossed the threshold. The check is now `markCompletionIfReached()`, called by both paths. It stays one-way: removing the avatar does not un-complete a profile, because the grant is not clawed back either.

### Caught by the schema sweeps

`avatar_media_id` had a foreign key but **no index** — PostgreSQL doesn't create one, and `ForeignKeyIndexTest` failed. It matters here beyond reads: the `nullOnDelete` cascade scans that column on every avatar replacement and every takedown. The index is added in the same `ALTER TABLE` as the column, so the migration is allowlisted in the CONCURRENTLY sweep on the COLUMN ground.

### Tests

10 in `AvatarUploadTest`: upload (file stored, row created, job **queued** not run), replacement deletes the old file and row, removal, non-image refused, oversized refused, auth required, an `avatar_url` sent to `PATCH /profile` is ignored, the avatar shows on the public agent profile, completion when the avatar is the last piece, and no un-completion on removal.

`ProfileTest` now attaches media instead of setting a URL, and its "malformed avatar url" validation case is gone with the field.

## [2026-09-19] #134: public agent profile

**Scope:** new `Api\V1\Agent\PublicAgentController` (`show`, `listings`), `PublicAgentResource`, `ListingService::forAgent()`, new `Http\Controllers\Concerns\ResolvesGeoFence` (extracted from `ListingController`), routes `GET /agents/{user}` and `GET /agents/{user}/listings`, new `tests/Feature/Profile/PublicAgentProfileTest.php`, `plan/flows/01-agent-onboarding.md`. No migration. Suite **953 → 964 / 2491 → 2520**, all green.

### Why

The Agent profile screen had no API: the only public agent route was `GET /agents/{user}/reviews`, so a renter could read the reviews but not see who they were reviewing.

### Design

- **`PublicAgentResource` = `PublicUserResource` + `trust` + `live_listings_count`.** The public user shape already carries agency name, zones, years of experience, bio and avatar, and deliberately no contact PII (contact is chat-only, audit 2026-05).
- **`trust` is `null` when the agent has no `trust_scores` row**, rather than the base score. `TrustScoreService::getScore()` is a `firstOrCreate`, so reusing it would have let anonymous traffic write rows by reading profiles; the relation is read instead. "No score yet" is also a different thing to tell a renter than "50". (The pre-existing public `GET /trust-scores/{user}` still writes on read — not touched here.)
- **404, not 403, for anyone without a public profile** (not an agent, awaiting identity approval, revoked or frozen). A distinguishable refusal would make the route an account-existence oracle, and the listings it links to are already gone in each case. It reuses `User::publishingStatus()` from #133, so the two endpoints can't drift.
- **The listings are geo-fenced exactly like browsing.** `resolveGeoFenceCountryId()` moved out of `ListingController` into a trait shared by both, because a second copy of a security-relevant rule is a second place to get it wrong. Any endpoint returning a *list* of listings uses it; single-listing reads still skip it so share links work cross-country.

### Tests

11 in `PublicAgentProfileTest`: the profile shape, no contact PII, trust present and absent (including that no row is written), the live-listings count, 404 for a renter / an unapproved agent / after a real admin revoke, only-live-listings, 404 on the listings route, and the geo-fence.

The geo-fence test first failed because it used `$this->actingAs()`. These routes are public, so the resolver reads the **sanctum** guard explicitly; the existing browse tests use `Sanctum::actingAs()` for the same reason.

## [2026-09-19] #133: account state on `/auth/me`

**Scope:** `UserResource` (`has_password`, `pending_email`, `publishing`), new `App\Enums\PublishingStatus`, `User::publishingStatus()`, new `tests/Feature/Auth/AccountStateOnMeTest.php`, `plan/context.md` (entry for the rest of 2026-09-19). No migration. Suite **944 → 953 / 2468 → 2491**, all green.

### Why

Three client screens branch on facts only admins could see (decision D3):

| Field | Screen | Before |
|---|---|---|
| `has_password` | Sign-in & security: "Set a password" for a social-only account vs "Change password" | not exposed |
| `pending_email` | Confirm email: "we sent a link to …" | column existed, not exposed |
| `publishing` | Agent home: why listings aren't live | `publishing_enabled_at` only in the admin `IdentityVerificationResource` |

### Design

- **`UserResource` only**, which is the owner's view (`/auth/me`, login, register, social callback, `/user`). A pending address becomes the login identity, and whether a password exists says how an account can be attacked, so neither belongs in `PublicUserResource`. A test proves the pending address never appears in a public listing response, and a mutation check confirms that test fails if the field leaks.
- **`has_password` is `password !== null`**, the same test `PasswordController` and `EmailChangeService` already use. Social accounts are created with a null password.
- **`publishing` is `null` for non-agents; otherwise `{enabled, enabled_at, status}`.** `status` is one of:
  - `enabled`
  - `awaiting_identity`: the ID isn't approved yet
  - `suspended`: the ID is approved but publishing was cleared

  The column alone can't tell the last two apart: identity approval sets it, and both admin revocation and a report freeze (#96) clear it to the same null a new agent has. The identity verification is what separates them. It's a derived status, not the raw column, so the revoke/restore path reads correctly; the test drives the real revoke endpoint.

### Tests

9 in `AccountStateOnMeTest`: password vs social accounts, pending address present and absent, the privacy guard, a renter gets no publishing state, and all three agent statuses (suspended via `POST /admin/agents/{user}/publishing/revoke`).

## [2026-09-19] #132: public `GET /plans`

**Scope:** new `App\Enums\EnforcedFeature`, `PublicPlanResource`, `ListPlansRequest`, `Api\V1\Subscription\PlanController`, route `GET /api/v1/plans` (public), `ListingQuotaService` reads its feature slug from the enum, `plan/flows/03-subscription-paywall.md`. Stacked on #130 (#139). No migration. Suite **918 → 926 / 2388 → 2409** (from #130's branch), all green.

### Why

`POST /subscriptions/{plan:uuid}/subscribe` takes a plan UUID, but the only way to list plans was `GET /admin/plans`. The Plans and My plan screens had nothing to render, and Home couldn't show the free allowance without hardcoding a number an admin can change (#101).

### Design

- **Public, active plans only**, ordered by audience then `tier_rank`, with an optional `?audience=` filter validated against `PlanAudience` (`422` otherwise). No throttle, matching the other public reads (`/listings`, `/property-types`, `/locations`).
- **`PublicPlanResource`, not `PlanResource`.** The existing resource is the admin/subscriber view and returns every seeded feature plus the English description. The public one returns `entitlements` with **enforced features only**, and **no description**, because the client renders translated copy from the entitlements. The split mirrors `PublicUserResource` / `UserResource`.
- **`EnforcedFeature` enum:** the single declaration of which features code actually reads. Today it holds only `MAX_ACTIVE_LISTINGS`, and `ListingQuotaService` takes its slug from it, so the quota check and the pricing page can't drift apart. Implementing a feature means adding its case, which is what puts it on the pricing page. (Enum cases are UPPER_SNAKE to match every sibling enum in `app/Enums`, rather than the TitleCase the guidelines suggest.)
- **`entitlements` is always a JSON object.** An empty PHP array serialises as `[]`, so it's cast to `object` and a plan with none reads `{}`.
- **Not cached.** Three rows plus one eager-loaded feature query. Caching would need invalidation on the admin plan-feature edit, and the endpoint has to show that edit immediately (a test covers it).

### Tests

8 in `PublicPlansEndpointTest`:
- guest listing and order, made discriminating with a late-inserted agent plan (a mutation check confirmed that removing `orderBy` fails it)
- the exact shape of a plan, from hand-written values
- unenforced features left out
- an admin-changed allowance shows immediately
- `{}` when there are no entitlements
- the audience filter, and a `422` for an unknown audience
- the returned `id` is accepted by `subscribe`

### Follow-up (not done here)

`SubscriptionResource` (`GET /subscriptions/current`) still embeds `PlanResource`, so `effective_plan.features` lists every seeded feature, most of which gate nothing. That's the same D4 problem on the My plan screen. Noted in the paywall flow doc.

## [2026-09-19] #130: sell only enforced entitlements (decision D4)

**Scope:** `PlanSeeder`, `PromotionalCampaignSeeder`, new data migration `2026_09_19_180631_sell_only_enforced_plans`, `tests/Feature/Subscription/SellOnlyEnforcedPlansTest.php`, 7 existing test files updated, `plan/flows/03-subscription-paywall.md`, `plan/flows/lifecycles.md`. No application code changed: the subscribe guard on `is_active` already existed. Suite **910 → 918 / 2364 → 2388**, all green.

### The problem

Of the plan features seeded, only `max_active_listings` is read anywhere in `app/`. Agent Premium (10,000 FCFA) granted exactly what Pro (5,000) grants. Renter Explorer and Renter Premium granted nothing. And every promotional campaign handed out a Premium plan.

### What changed

- **Three plans off sale:** `agent-premium`, `renter-explorer`, `renter-premium` are `is_active = false`. They stay seeded, so grants and subscriptions already issued keep resolving until they expire. Subscribing to them returns the existing `422 PLAN_NOT_AVAILABLE`.
- **`PlanSeeder` no longer forces `is_active => true` on every run.** Each plan declares its on-sale default, written **on create only** (`firstOrNew` in place of `updateOrCreate`). Before this, taking a plan off sale lasted until the next deploy that seeded: the #105 bug class, in the one seeder #123 didn't cover.
- **Agent campaigns grant Agent Pro**, the same effective entitlement as Premium. `plan_id` is seeder-owned, so the seeder corrects it on every run.
- **Renter campaigns ship switched off**, since a renter trial unlocks nothing. They still point at Renter Premium. `is_active` is operator-owned (create-only), so switching one back on is an admin decision and survives re-seeding.
- **Descriptions:** Agent Free and Pro no longer advertise lead management, analytics, badges or zones. Free no longer hardcodes "up to 2", because the allowance is admin-editable (#101).

### Why a data migration as well

The seeders can now only set defaults for a **fresh** install, and running a seeder is an optional deploy step. The migration applies the change to existing databases: it takes the three plans off sale, re-points the agent campaigns and switches the renter campaigns off. It leaves an operator's `config`, dates and the agent campaigns' on/off switch alone. Missing rows are skipped, so it's a no-op on an empty database. `down()` restores the two things whose prior state is known (seeder-forced): plans back on sale, agent campaigns back on Premium. It doesn't turn the renter campaigns back on, because that switch was the operator's and its old value can't be recovered.

### Side effect worth knowing

`issueReferralPair()` takes the *first* live referral campaign with no `orderBy`. With both audiences live that was whichever row came back first. With only `referral-agent` live, it's now deterministic.

### Tests

- **New `SellOnlyEnforcedPlansTest` (6):**
  - which plans are on sale after a fresh install
  - Premium refused at subscribe, with no payment call made
  - `PlanSeeder` re-run doesn't put a plan back on sale
  - the migration's `up()` for plans, and for campaigns (an operator's switch preserved)
  - `down()`
- **`PromotionalCampaignSeederTest`:**
  - fresh-install defaults now cover all 8 campaigns
  - agent campaigns point at Pro
  - the seeder corrects a campaign left on Premium
  - new: an admin turning a renter campaign on survives re-seeding
  - "does not re-enable a campaign an admin switched off" now uses `referral-agent`, because `referral-renter` ships off and the test would have become vacuous
- **Updated to the new product defaults:**
  - `GrantServiceTest`: tests that prove "one grant per live campaign" switch on the renter campaign inside the test, so they still cover two campaigns
  - `ActionEarnedListenersTest`, `ReferralSignupTest`: one signup/identity grant now
  - `EndToEndLifecycleTest`: trial → grace → lapse and pay-in-grace moved from Renter Premium + `ai_alerts` (an unenforced feature) to Agent Pro + `max_active_listings`, the one limit that actually gates anything
  - `PlanSchemaTest` no longer asserts every plan is active

## [2026-09-19] #129: accepting a visit is no longer attending it (decision D2, also closes #50)

**Scope:** `VisitService` (new `accept()`, `confirm()` narrowed), `VisitPolicy::accept`, `VisitController::accept`, new route `POST /visits/{visit}/accept`, `BookVisitRequest` (`scheduled_at` required), `VisitConfirmationService::expireUnanswered()`, `visits:process-confirmations`, `VisitFactory`, `plan/flows/02-visit-booking.md`, `plan/flows/lifecycles.md`. No migration. Suite **910 → 920 / 2364 → 2405**, all green.

### The bug

`POST /visits/{id}/confirm` did two jobs. Called by the agent on a `PENDING` visit, it moved the visit to `SCHEDULED` **and** stamped `agent_confirmed_at`. Accepting a request was recorded as attending it.

- **Agents could never be penalised for a no-show.** Every `SCHEDULED` visit already carried the agent's confirmation, so `processOverdue()`'s "only the renter confirmed → the agent no-showed" branch was unreachable. The trust score punished only renters.
- **A visit could complete before it happened.** The renter confirms the pending request, then the agent accepts, and that acceptance satisfies "both confirmed". The visit is `COMPLETED` at acceptance time and a review unlocks.
- **Untimed visits lived forever.** `scheduled_at` was optional with no setter, and the sweep skips nulls.
- **The tests hid it.** The agent-branch test built a `SCHEDULED` visit without `agent_confirmed_at` through the factory, a state the API could not produce.

### The fix

| Call | Who | Allowed when | Does |
|---|---|---|---|
| `POST /visits/{id}/accept` (new) | agent only (`VisitPolicy::accept`) | `PENDING`, `scheduled_at` still ahead | `→ SCHEDULED`, nothing else |
| `POST /visits/{id}/confirm` | either party | `SCHEDULED`, `scheduled_at` has arrived | stamps that party's attendance; both → `COMPLETED` |

New refusal codes, all `422`: `VISIT_NOT_ACCEPTABLE` (not pending), `VISIT_TIME_PASSED` (accepting after the time), `VISIT_NOT_STARTED` (confirming before the time). `confirm` on a `PENDING` visit is now `VISIT_NOT_CONFIRMABLE`. Both checks run after `lockForUpdate`, like the existing post-lock status re-check (#13).

**Accepting after the time is refused, not allowed.** Accepting late would create a `SCHEDULED` visit in the past that both parties could confirm straight away. The agent cancels, and the renter books a new time.

### #50 folded in: unanswered requests expire

`expireUnanswered()` runs in the same nightly command and sets `PENDING` visits whose `scheduled_at` has passed to `EXPIRED`. **No trust penalty and no `VisitNoShow`**: nobody agreed to be anywhere. It frees the renter's `max_concurrent_pending` slot, which a request the agent never answered used to hold forever. There's no grace window, because `accept()` already refuses at `scheduled_at`. It's one bulk `UPDATE`, not a chunked scan: nothing is loaded into memory, and PostgreSQL re-checks the `status` predicate per row, so a concurrent `accept()` that commits first is skipped. The command prints a second line, `Expired N unanswered request(s).`

### Factory

`VisitFactory::scheduled()` (accepted, visit ahead, no confirmations) is now a reachable state as-is. `agentConfirmed()`, `renterConfirmed()` and `bothConfirmed()` now put `scheduled_at` two hours in the past, with confirmations after it, because a confirmation on a future visit can no longer happen.

### Tests

- **8 new in `VisitTest`:** accept without attendance, renter forbidden to accept, accept refused when not pending, accept refused after the time, agent confirm refused on pending, the early-renter-confirm scenario, confirm refused before the time, time required at booking.
- **3 new in `NoShowMechanicTest`:**
  - The agent no-show branch **end to end through the API**: book → accept → travel past the time → renter confirms → travel past grace → command.
  - Unanswered requests expire while future requests and in-grace accepted visits stay untouched. A mutation check confirmed that dropping the `status` filter fails this test.
  - An unanswered request is nobody's no-show.
- **Replaced:** "allows agent to confirm a pending visit (moves to scheduled)", which asserted the bug.
- **Updated:** 14 booking calls in `VisitTest` and 1 in `AdminSettingsConfigTest` now send the required `scheduled_at`, and the GPS-confirm test uses a visit whose time has passed.

## [2026-09-19] #131: at least 3 photos to publish (decision D5)

**Scope:** `ListingMediaGate::assertEnoughPhotos()`, `config/media.php` (`min_photos_to_publish`), `PlatformSettingSeeder` (7th admin-tunable setting), `BusinessRuleException` (optional `meta`), `MarketActivityFactory::withPhotos()`, new `tests/Feature/Listing/MinimumPhotosToPublishTest.php`, 7 test files adjusted, `plan/media-pipeline.md`. Stacked on #142 (#143), because the rule reads a platform setting and #142 is what makes those readable in production. No migration. Suite **912 → 918 / 2368 → 2382**, all green.

### The rule

`ListingMediaGate::assertPublishable()` checks the count **first**, before the `media.gates.enabled` early return:
- **What counts:** every `IMAGE` on the listing and its property, processed or not; video doesn't count.
- **Refusal:** `422 LISTING_TOO_FEW_PHOTOS` with `meta: {required, current}`.
- **The threshold** is `platform_setting('media.min_photos_to_publish', 3)`: config default 3 (`MEDIA_MIN_PHOTOS_TO_PUBLISH`), seeded as an admin-tunable setting, and `0` turns it off.

Why each choice:
- **Unprocessed photos count.** Otherwise a slow queue worker would look like a rejected listing, the same reason the quality gates skip them.
- **Independent of the gates switch.** That switch disables quality heuristics; this is a product rule.
- **`meta` on `BusinessRuleException`.** It's a new optional constructor argument, rendered only when non-empty, so every existing refusal's JSON is unchanged. It lets the editor say "add 2 more" instead of repeating the rule.

### Tests

- **New `MinimumPhotosToPublishTest` (6):** the refusal and its `meta`, the exact-minimum boundary with unprocessed photos, video not counted, listing and property photos counted together, still enforced with the gates off, and the admin setting honoured end to end through `PATCH /admin/settings/media.min_photos_to_publish`.
- **`PublishGateTest` and `MediaTakedownTest`** set the minimum to `0` in `beforeEach`, with a comment. Their fixtures are deliberately one or two photos, to isolate a quality heuristic or keep what's hidden and restored traceable. "Does not block a listing that has no photos at all" is renamed to "has no quality objection…", because D5 has now taken the product decision it deferred.
- **Publish tests about other concerns** (quota, approval, admin allowance, the basic publish) use the new `MarketActivityFactory::withPhotos()`: 3 unprocessed images on the listing's property.
- **`AdminSettingsConfigTest`:** 7 tunable settings, not 6.
- **A helper-name collision** (`publishingAgent()` already exists in `ReportFreezesPublishingTest`) crashed the whole suite with "cannot redeclare". The new file's helpers are prefixed `minPhotos*`.

## [2026-09-19] #142: `platform_setting()` threw on every cache hit

**Scope:** `app/Services/Setting/PlatformSettingService.php`, 2 tests in `tests/Feature/Admin/AdminSettingsConfigTest.php`. No migration, no config change. Suite **910 → 912 / 2364 → 2368**, all green.

### The bug

`PlatformSettingService::all()` cached the settings table as a Collection of **Eloquent models**, with `rememberForever`. `config/cache.php` sets `serializable_classes => false`, so the `database` store (the production default, and the local `.env`) hands any cached object back as `__PHP_Incomplete_Class`. The first `platform_setting()` call computed and stored the payload. **Every call after it threw a `TypeError`** until the cache was flushed, and an admin setting update only flushed it until the next read.

That sits under visit booking (`BookVisitRequest`), the pending-visit cap, the nightly visit sweep, the subscription grace window and verification attempts. Reproduced locally with `tinker` before fixing.

Found while starting #131, which adds a setting read to the listing publish path. It's the second instance of the #33 trap, and the only payload in `app/` that broke the scalars/arrays rule: the others cache `true` (OAuth state) and an array (admin metrics).

### The fix

- **The cache holds plain data:** `key => ['value' => ?string, 'type' => string]`. `get()` casts through `SettingValueType::from($type)->cast()`, exactly as before. Callers only use `get()` and `flush()`, so nothing else changes.
- **The cache key is versioned (`platform_settings.v2`).** The old key was cached forever. Any environment that already stored the model payload would keep reading it after the deploy and throw the same error. A new key means stale entries are never read, with no cache-clearing step anyone has to remember.

### Tests

Both flip `cache.default` to `database`, the pattern from `AdminMetricsTest` (#33), because the suite's `array` store never serializes:
- **Read twice** through the real store (miss, then hit), with an override and a config fallback. It reproduced the production `TypeError` before the fix.
- **A stale entry under the old key is ignored.** A mutation check (putting the old key back) confirms the test fails. The first version of this test didn't catch that mutation, because it flushed after planting the stale entry, and with the old key the flush deleted it. It now flushes first.

## [2026-09-16] The S3 filesystem adapter was never installed

**Scope:** `league/flysystem-aws-s3-v3` added, `simplexml` added to the CI extension list, `tests/Feature/Media/S3DiskTest.php`. No application code or config changed. Suite **909 → 910 / 2361 → 2364**, all green.

### Why this came up

`plan/media-pipeline.md` describes moving derivatives to Cloudflare R2 as a driver swap: point `MEDIA_DERIVATIVES_DISK` at an `s3` disk and nothing else changes. The code does keep that promise. `MediaVisibilityService` only ever calls `get`, `put`, `exists` and `delete` on fixed keys and never lists a prefix, so any S3-compatible backend works unchanged.

**The dependency didn't keep it.** Only `league/flysystem` and `league/flysystem-local` were in the lock file, so there was no adapter and no AWS SDK. Every test passes on local disks, which is exactly why nothing noticed; the first upload in an environment configured for R2 would have thrown. Found while answering a question about self-hosting MinIO, not by any test.

### What was installed, and why the extra upgrades are fine

Installed with `composer require league/flysystem-aws-s3-v3 "^3.0" --with-all-dependencies`, the command the Laravel 13 docs give:

| Package | Change |
|---|---|
| `league/flysystem-aws-s3-v3` | + 3.35.3 |
| `aws/aws-sdk-php` | + 3.395.4 |
| `aws/aws-crt-php`, `mtdowling/jmespath.php`, `symfony/filesystem` | + (SDK dependencies) |
| `league/flysystem` | 3.35.2 → 3.36.0 |
| `league/flysystem-local` | 3.31.0 → 3.35.3 |
| `league/mime-type-detection` | 1.16.0 → 1.17.0 |
| `symfony/process` | 8.1.0 → 8.1.7 |
| `symfony/polyfill-intl-idn`, `-normalizer` | 1.38 → 1.42 |

`--with-all-dependencies` is what allowed the five upgrades. All are minor or patch releases within their current major, and the Flysystem core and local adapter have to move together with the new adapter anyway. `composer audit` reports no advisories. The full suite, which exercises the local adapter through the whole media pipeline, is the check that the upgrades changed nothing.

### CI

The AWS SDK requires `ext-simplexml`. The setup-php images ship it, but the workflow's extension list is where this project records what each extension is for, so it is listed explicitly with its reason, as the memory note on keeping that list in sync asks.

### The test, and what it deliberately doesn't do

`S3DiskTest` builds an `s3` disk on demand with R2-shaped config and asserts the Flysystem S3 adapter and the configured endpoint. Building a disk only constructs the client, so there is no network call and no credentials. If someone removes the package, this fails on the next CI run instead of on the first production upload.

**No `r2` disk was added to `config/filesystems.php`.** Which S3-compatible backend to use is still an open decision: a MinIO fork was proposed, and R2 is what the media doc recommends. Adding a disk now would decide it by default.

### Noticed, not touched

`composer dump-autoload` warns that `TestPushNotification` in `tests/Feature/Notification/WebPushTest.php` doesn't comply with PSR-4. It predates this change and has no effect on the suite.

## [2026-09-02] The pre-launch index migrations, and the rule that stops a fourth

**Scope:** three migrations rewritten to `CREATE INDEX CONCURRENTLY`, duplicate probes added to the Wave-1 one, an invalid-index check added to the deploy guard, `tests/Feature/Schema/ConcurrentIndexMigrationTest.php`, plus two plan assertions hardened after CI caught one of them flipping. 4 new tests, **no schema change** — the ten indexes are byte-identical in name, columns and predicate. Suite **905 → 909 / 2344 → 2361**.

### First, the part worth being honest about

**On a production database that starts empty, none of these three would ever have blocked anything.** Every migration runs against an empty table on the first deploy, so the ACCESS EXCLUSIVE lock costs nothing. The "pre-launch blocker" framing was over-stated.

What is real:

- **The duplicate probes.** These matter the moment production is *not* built from empty — a data import, a promoted test database, a restore. Without them one duplicate row aborts a seven-index migration partway, and because it cannot run in a transaction there is no rollback.
- **The standing rule becomes enforceable.** A migration written *after* launch has no excuse, and the codebase now teaches the right pattern instead of three counter-examples sitting in history.
- **The invalid-index failure mode** is introduced by going concurrent and had no detection anywhere.

### The trap that makes naive CONCURRENTLY worse than what it replaced

`CREATE INDEX CONCURRENTLY` does not clean up after itself. A failed build leaves the index in place with `indisvalid = false`: **never used by the planner, still maintained on every insert** — the worst of both states.

And it is still visible to `IF NOT EXISTS`. So the obvious retry — re-run the migration — reports success and builds nothing, leaving a permanently dead index that everyone believes is working. Each migration now drops an invalid namesake before building, which is what makes them safe to simply run again.

Detection is a new **check 7 in `app:verify-production-safety`**, which is generic (`pg_index.indisvalid`) rather than a list of index names, so it catches this for every future concurrent build without needing to be maintained. It reports WARN rather than FAIL when the database is unreachable — a connection problem is not this check's business to diagnose, and it must not silently claim to have passed.

### Why the probes refuse to clean up

They abort with a report naming the invariant, the count, and up to ten offending keys. They delete nothing.

Which duplicate grant to void, or which of two live visits to cancel, is a decision with a person on the other end. A schema migration making that call silently at 03:00 is how you turn a blocked deploy into a support incident. The probes run **before any index is built**, so a hit means nothing has changed and a retry starts from a known state.

Each probe mirrors its index's `WHERE` clause exactly — a probe broader or narrower than the index it guards either reports a problem that cannot happen or clears a build that will fail. One detail load-bearing enough to write down: every grouped column is NOT NULL except `conversations.visit_id`, whose predicate already excludes NULL. **PostgreSQL allows repeated NULLs in a unique index**, so grouping a nullable column would report duplicates the index itself would have accepted.

### The sweep found four more than the memory recorded — and none of them should be fixed

The note said three migrations. A comment-stripped scan of `up()` across all migrations found **seven** more that add an index or unique constraint to an existing table. Two grounds cover all seven, and both are good reasons rather than excuses:

- **COLUMN** (6 of them) — the index is added in the same `ALTER TABLE` as the column it indexes. A concurrent build needs that column already committed, so complying means splitting one migration into two, for a lock that was instantaneous on the empty table it ran against.
- **CONSTRAINT** (`add_unique_user_id_to_profiles`, `migrate_wallets_to_per_currency_unique`) — **`$table->unique()` compiles to `ADD CONSTRAINT`, not `CREATE INDEX`.** Verified in `pg_constraint`: `profiles_user_id_unique` is `contype = 'u'`. A constraint has no concurrent form; complying means `CREATE UNIQUE INDEX CONCURRENTLY` followed by `ADD CONSTRAINT … USING INDEX`, which changes the object type and the `down()` that drops it.

`add_unique_user_id_to_profiles` was the near-miss: index-only, no column, superficially identical to the three. It is allowlisted on the constraint ground, which is the kind of distinction that only survives if it is written down next to the decision.

### Comments defeat the obvious scan

The first version of the sweep flagged the three migrations that had just been *fixed* and stayed silent about the ones that had not — because each rewritten file *discusses* `CREATE INDEX` and `Schema::table()->index()` in its docblock, explaining why it no longer does that.

`token_get_all()` with `T_COMMENT`/`T_DOC_COMMENT` dropped makes it exact rather than approximate. Scanning only `up()` removes the second false positive: `down()` legitimately rebuilds what `up()` dropped (the escrow migration re-creates the index it removes), and a rollback is supervised.

Both violation shapes were confirmed to fail the test on purpose — an allowlist entry removed, and `CONCURRENTLY` stripped from a rewritten migration.

### ⚠️ CI found a plan assertion that was a coin flip

The first push went red on one pre-existing test — `SearchIndexTest > can serve the geo-fenced browse from an index without sorting` — while the same suite passed locally.

**Local is PostgreSQL 15.17; CI is 16.** The test EXPLAINed a query against a table with **zero rows**, where the composite index and the plain `status` index cost within `0.04` of each other. On 15 the composite won; on 16, once this change perturbed the estimates, the planner took `market_activities_status_index` plus a sort. Nothing about the index changed — the same ten indexes, same names, same columns — only the rounding.

A plan assertion on an empty table does not test the index. It tests the cost model.

**Two fixes, both making the test more truthful rather than more permissive:**

1. **600 rows across four countries and three statuses, then `ANALYZE`.** With real statistics the composite wins because it is better, not because it rounded down.
2. **The EXPLAIN now includes `LIMIT 15`.** The browse is paginated, and pagination is *why* the ordering is worth indexing: without a limit the planner may reasonably bitmap-scan and sort the whole match set; with one, walking the index in order and stopping after a page is decisively cheaper. The old assertion was pinning a query the application never runs.

The same defect was in `AdminQueryIndexTest`'s subscription assertion, written earlier the same day, so it got the same treatment. The other assertions in both files were left alone deliberately — a plan assertion is only fragile where **more than one index can serve the query**. `users_search_trgm_index` (the only GIN), `users_created_at_index` (the only index on that column) and `conversation_participants_user_id_conversation_id_index` (the unique cannot lead with `user_id`) each have no competitor, so there is no tie to break and no noise to lose to.

### Blast radius

`migrate:fresh` verified end to end: all ten indexes rebuild, all `indisvalid = true`, uniqueness unchanged.

**Two existing tests changed**, both plan assertions hardened as described above — no behaviour test was touched, and no assertion was weakened to make it pass.

---

## [2026-09-02] #33 + #34 — the two admin queries with no usable index

**Scope:** two CONCURRENTLY migrations, `AdminMetricsService` cached, `User::SEARCH_EXPRESSION` + `scopeSearch`, `AdminUserController::index` search rewritten, `tests/Feature/Schema/AdminQueryIndexTest.php`. 11 new tests, **none existing changed**. Suite **894 → 905 / 2323 → 2344**.

Taken together because they share one table and one index: `users`.

### The audit's diagnoses were right; its prescribed fix would not have worked

Both findings described the problem accurately. The fix in #34 would have produced a GIN index the planner never touches, for three separate reasons — worth writing down because each is invisible until you `EXPLAIN`.

1. **`concat_ws` cannot be indexed.** It is STABLE, not IMMUTABLE (`pg_proc.provolatile = 's'`, because it depends on type-output functions), and PostgreSQL only indexes immutable expressions. `||` (`textcat`) is immutable, so the concatenation is spelled by hand.
2. **`phone` is nullable, and `NULL || 'x'` is `NULL`.** The proposed expression would have collapsed to NULL for every phoneless user, dropping them out of every search — while the query still returned plausible-looking results. Hence `coalesce(phone, '')`. It is the failure mode of this change that would never have been noticed, so it has its own test.
3. **The proposed expression omitted `phone` while the query still searched it.** An expression index is only consulted when the query is written against *that same expression*, so indexing `(a || b || c)` while the code runs `a ILIKE … OR b ILIKE …` yields an index the planner correctly ignores. The query had to be rewritten to match, which is the actual work in #34.

### One expression index, not four column indexes

Four separate GIN trigram indexes would also have worked — Postgres would `BitmapOr` the scans — and would have left the query untouched. Rejected: GIN maintenance is not cheap and `users` is written on every signup and every profile edit, so that is four indexes to update on the fastest-growing table, versus one.

The concatenation also buys a real behaviour improvement: **`"jane doe"` now matches a row storing the names in separate columns.** Four OR'd column matches never could, and that is exactly what an admin types. The `' '` separators are what stop a term matching across a field boundary.

While rewriting the predicate, LIKE wildcards in the term are now escaped. Unescaped, an admin searching `50%` silently matched every user in the table.

### The dashboard cache, and the invalidation deliberately not written

`Cache::remember` on the whole snapshot, 60 seconds, no write-path busting.

The tempting case against that is an admin clearing a moderation queue and watching the tile lag. It does not hold: **every queue has a live endpoint of its own** — `GET /admin/verifications`, `GET /admin/reports`, the disputes list — and that is where the work is actually done. The dashboard is a landing indicator. Scattering `Cache::forget()` through a dozen unrelated services to keep a tile a minute fresher is the kind of invalidation that rots the first time someone adds a thirteenth.

**`generated_at` stays inside the cached payload**, so it records when the snapshot was taken rather than when it was served. A dashboard that renders it shows its true age instead of claiming every response is live — which is the difference between a cache and a lie.

`flush()` exists for tests and for an explicit operator bust, mirroring `PlatformSettingService`.

### ⚠️ The bug the test suite structurally could not have caught

Caching is one of the few changes where the test driver and the production driver differ **in kind**. `phpunit.xml` sets `CACHE_STORE=array` and `ArrayStore` does not serialise at all; production runs `CACHE_STORE=database`, which does.

`config/cache.php` sets **`serializable_classes => false`** — Laravel 13's hardened deserialisation default — so the database store refuses to unserialise *any* class and returns `__PHP_Incomplete_Class`. Two values in the snapshot were `Illuminate\Support\Collection`s off a `pluck()`. Every test passed; a live dashboard would have rendered

```json
"by_role": { "__PHP_Incomplete_Class_Name": "Illuminate\\Support\\Collection" }
```

on every cache **hit** — so it would have looked fine for the first request after each deploy and broken for the next sixty seconds, repeatedly.

Found by round-tripping the service through the real driver in tinker before committing, not by any test. The fix is `->all()`: **cache data, not objects.** The guard is a test that flips `cache.default` to `database` for the duration, which is the only way to exercise the production path; it was confirmed to fail against the pre-fix code.

Seeding `by_audience` with every `PlanAudience` at zero came out of the same pass. An empty PHP array encodes as `[]` where a populated one encodes as `{}`, so a grouped count with no rows would have flipped the JSON type under the frontend — a second shape bug that only appears when there are no subscriptions, i.e. on day one.

### A free win on the way past

`users.created_at` was indexed for the two new-user counts. The admin user directory orders by `latest()` on every page and was doing an unindexed sort; the planner now walks the same index backwards. One index, three call sites.

### The test that can actually fail

Plan assertions are usually theatre: test tables hold a handful of rows, where a sequential scan genuinely *is* the cheapest plan, so an unpenalised `EXPLAIN` proves nothing. `SET LOCAL enable_seqscan = off` changes the question from "is the index cheapest?" to "can this query reach the index at all?" — which is the property that breaks.

It matters most for the search: edit `User::SEARCH_EXPRESSION` without shipping a matching migration and the search keeps returning **correct rows** while quietly reverting to a full scan of the largest table. Nothing else catches that. Verified by breaking the constant on purpose and confirming the test fails, because a guard nobody has seen fail is not a guard.

`SET LOCAL` keeps the setting inside the RefreshDatabase transaction so it cannot leak into a neighbouring test.

### Verified plans

- `users_search_trgm_index` — `Bitmap Index Scan`, search
- `users_created_at_index` — `Bitmap Index Scan`, new-user counts; `Index Scan Backward`, directory ordering
- `user_subscriptions_status_ends_at_index` — `Index Scan`, both predicates in the `Index Cond`

`user_subscriptions` already had `(user_id, status)` and `(ends_at)`, and neither serves `status = 'active' AND ends_at > now()`: a btree is only searchable from its leading column, so the first cannot start at `status` and the second cannot narrow on it.

---

## [2026-08-28] #102 — live content is read-only

**Scope:** `FreezesPublishedContent` trait, `MarketActivityPolicy`, `PropertyPolicy`, `MediaPolicy`, coded-403 rendering in `bootstrap/app.php`, unpublish warning on archive, derived `listing_allowance` on `AdminUserResource`. 14 new tests, **none existing changed**. Suite **887 → 894 / 2309 → 2323** after merging the #105 seeder fix in.

### The lock is not the point

An agent could publish a listing and then rewrite it freely. **Nothing re-ran on an edit** — not the publishing clearance from #80, not the quota from #81 — so the content renters saw could diverge without limit from the content that was live when they found it.

The value is that **unpublish → edit → republish routes every content change back through `publish`**, which already re-checks clearance and quota. A content change becomes a re-authorisation instead of a silent write.

It matters more here than on most marketplaces: under Pure SaaS the visit fee is cash, agent to renter, with no escrow to reverse. The bait-and-switch — publish something attractive, collect bookings, swap in the bait — is an ordinary attack, and a renter's only protection is that what they booked is what they turn up to.

### Freezing the listing alone would have been decorative

Media hangs off the **property**, and the renter-facing payload embeds the whole property — title, rooms, location, amenities, photos. Locking the listing while leaving `PATCH /properties/{property}` open means the bait-and-switch walks straight through the property with the listing sitting "locked".

So the property is frozen while **any** of its listings is live, and that turned out to cover more than expected: `MediaController::store()` authorizes `update` against the *property*, so one rule stops both the title being rewritten and the photos being swapped. `MediaPolicy` covers the remaining two verbs — deleting a photo, and re-prioritising which one renters see first.

### Ownership is checked before the freeze, deliberately

A stranger gets a bare 403; only the owner is told the content is published. Explaining "this is live and cannot be changed" to someone who does not own it confirms the thing exists.

### ⚠️ The rendering trap that cost a debugging cycle

The policy needed to return a **code**, because a client cannot tell "not yours" from "unpublish first" when both arrive as a bare 403 — and only one of those is worth rendering a button for.

`Response::deny($message, $code)` carries one, and a tinker probe confirmed it survives onto the exception. The renderer still never fired.

**`Handler::render()` runs `prepareException()` *before* the render callbacks**, converting `AuthorizationException` into Symfony's `AccessDeniedHttpException`. A callback hinted on the original type never matches — and fails silently, producing a response indistinguishable from a policy that forgot to set a code.

Retargeted onto `AccessDeniedHttpException`, reading the original from `getPrevious()`. Worth knowing generally: **custom render callbacks see the prepared exception, not the thrown one.**

### The #80 clause is gone, not duplicated

`MarketActivityPolicy::update` carried a rule denying edits to an ACTIVE listing *while publishing was revoked*. That is now a strict special case of the general rule, so it was removed rather than left to rot beside it.

### The ratchet, and the warning that stops it being a trapdoor

Changing the free allowance left existing agents above the new limit. They are grandfathered — nothing sweeps them, and the publish gate simply stops them adding more.

This rule converges them without any punitive event: a legacy agent at 5 with an allowance of 2 keeps all 5 as long as they never touch them, but the moment they unpublish one to edit it, republishing hits the quota and that slot is gone. **A ratchet driven by their own choices, at their own pace.**

That is only fair if they are told *before* it happens. The archive response now carries `meta.republish_blocked` when the agent is still at or above the limit after unpublishing. Without it the agent experiences the ratchet as the platform confiscating a listing.

Asked after the archive on purpose, so the count already reflects the freed slot: still at the limit means it is not coming back.

### Admin visibility, derived not stored

`AdminUserResource.listing_allowance` = `{ limit, active, over_limit }`, computed on read. **No flag column** — a stored badge is a cached copy of a derived fact and drifts the moment a quota changes or a subscription lapses, with nothing to recompute it. Same reasoning that rejected an `isVerified` boolean in #80: a badge that can be wrong is worse than no badge, because it is trusted.

The admin index eager-loads `subscriptions.plan` and `grants.plan` and `withCount`s active listings, since resolving each row's effective plan would otherwise make that page an N+1 hotspot.

### Cost accepted knowingly

**Price changes get expensive.** Dropping a price is frequent and legitimate, and now costs a publish cycle plus a quota re-check — which for a legacy agent fires the ratchet on a harmless edit.

Keeping `price` editable in place was considered and rejected: a whitelist of "safe" fields rots as fields are added, and the next person to add one will not know the list is a security boundary. **Worth revisiting if agents complain.**

### Blast radius

**No existing test needed changing.** The issue predicted this — most `active()` fixtures are browse/search rather than edit — and it held, which is the strongest available evidence the freeze lands only where intended.

## [2026-08-28] #105 closed — the seeder that switched off running promos

**Scope:** `PromotionalCampaignSeeder` split by owner, `NotificationTypeSeeder` docblock corrected, 7 new tests, plus an audit of every remaining seeder. Suite **873 → 880 / 2280 → 2294**.

### The worst of the three, and why

`PlanSeeder` and `NotificationTypeSeeder` were latent — their columns gained an admin editor in the same change that fixed them. This one was **live**, because `PATCH /admin/campaigns/{campaign}` already existed and `updateOrCreate` rewrote the **entire row** on every run, including all four columns that endpoint edits.

The concrete failure is specific rather than theoretical: **`launch-promo-*` ships inactive and is *started* by flipping `is_active`.** So any deploy that ran `db:seed` switched a running promotional campaign back off — no error, no log line, and diagnosed weeks later as "conversions dropped".

Two more the same call would have undone: a shortened trial window (`config` is a merge-patch on the admin side, so a rewrite wipes tuning) and a scheduled campaign's `starts_at`/`ends_at`.

### The split

**Seeder-owned, corrected every run:** `slug`, `name`, `type`, `plan_id`. No contest — `UpdateCampaignRequest` states outright that type, plan and slug are not editable.

**Admin-owned, written on create only:** `is_active`, `starts_at`, `ends_at`, `config`.

`firstOrNew` rather than `updateOrCreate`, the shape `PlatformSettingSeeder` had right all along.

**The cost, taken knowingly:** a config key added to this seeder later will not reach environments that already have the row. That is the right trade — an operator's tuning surviving a deploy matters more than a new default arriving automatically, and the admin API is audited where a silent seeder rewrite is not.

### The audit that lets #105 actually close

Twelve seeders use `updateOrCreate`. The rule only bites where an admin can edit the same column, so the question was which tables have an editor:

| Seeder | Verdict |
|---|---|
| `PlatformSettingSeeder` | already correct — writes `value_type` and `description`, never the admin's `value` |
| `PlanSeeder` | `updateOrCreate` on the plan row is fine; no plan **column** is admin-editable, only the pivot features, fixed in #101 |
| `NotificationTypeSeeder` | fixed in #121 |
| `PromotionalCampaignSeeder` | fixed here |
| Currency, Country, PaymentGateway, PropertyType, Amenity, AmenityCategory, Location, Role, Feature | **no admin controller exists**, so `updateOrCreate` is the shipping mechanism for corrections and is correct |

Nothing else clobbers. The issue closes rather than shrinking.

### Comment rot, caught in passing

`NotificationTypeSeeder`'s docblock still said "Idempotent (updateOrCreate on key)" after #121 changed the mechanism to `firstOrNew`. Corrected. A docblock describing the mechanism it used to use is the kind of thing that sends the next reader looking for a bug that is not there.

### The pattern, now proven three times

**A seeder writing a column nobody can edit is harmless. The bug is created by adding the editor, not by writing the seeder.**

That is why two of the three were fixed as side effects rather than as this issue: making a column admin-editable *forces* the split. The check belongs on every future "make X admin-editable" task — which is exactly when it is easy to miss, because the seeder looks untouched and innocent.

---

## [2026-08-28] Notification channels come from the registry, not from code

**Scope:** `NotificationTypeRegistry` (scoped), `NotificationChannel` enum, `QueuedNotification::via()`, `via()` deleted from 8 notifications, `default_channels` editable via the admin API, `NotificationTypeSeeder` split by owner. 13 new tests. Suite **855 → 873 / 2256 → 2280** after merging the payment provider work in.

### The column that looked like a control and wasn't

`NotificationType.default_channels` shipped in Phase 12.5. It was seeded, returned by `NotificationTypeResource`, **editable by nobody** and **read by nothing that decided delivery** — every notification hardcoded its own `via()`.

That is worse than an absent feature. Anyone adding a channel would reasonably set it and expect something to happen. This is the reader it was always missing: **enabling push or email on a type is now an admin config change rather than a deploy.**

### The split made the change almost free

Surveying the sixteen notifications produced a clean division:

- **8 registered** (`databaseType()` present) — all `['database']`
- **8 unregistered** — all `['mail']`

And the division is exactly meaningful. The unregistered eight are account-critical: publishing revoked, listings unpublished, password reset, email verification. They are absent from the registry *on purpose* — an event that stops someone trading, or that is the only way back into an account, must not be silenceable by a preference.

**A subclass that overrides `via()` never reaches the base class.** So putting the registry logic in `QueuedNotification::via()` meant the mail-only eight needed **no edit at all**, and the diff was deleting `via()` from the other eight.

The property that falls out is worth keeping: **"has an explicit `via()`" and "is not configurable" are now the same fact**, enforced by method resolution rather than by anyone remembering. A test proves it holds even if someone registers a matching key.

### Scoped, not singleton

`NotificationTypeRegistry` memoizes within a request or job, because a single send asks the registry twice — once for the preference gate, once to resolve channels.

It is bound with `scoped()` rather than `singleton()`, and the distinction matters on a queue worker: a singleton would keep serving the state it saw when the worker booted, so an admin enabling push would take effect on the next **deploy** rather than the next job.

### Two decisions that could have gone the lazy way

**An empty channel list is honoured, not defaulted.** Switching every channel off is a real decision, and distinct from muting the type — the type stays active and visible, it just has nowhere to go. Falling back to `['database']` would have quietly overruled the admin.

**Unknown channels are dropped at delivery *and* rejected at the request.** The enum is a closed vocabulary because a stored value nobody implements produces a type that looks configured and sends nothing — the exact failure this whole change exists to remove.

### Half of #105 falls out

Making the column admin-editable *forced* the seeder fix: `NotificationTypeSeeder` was rewriting `default_channels` and `is_active` on every run, which was harmless while nothing could edit them and a live bug the moment something could.

Now split by owner, the #105 rule: `name` and `category` are identity and still corrected on every run; `is_active` and `default_channels` are operator configuration and written on create only. `firstOrNew` rather than `updateOrCreate`, both because the two sets apply conditionally and because `default_channels` is NOT NULL and has to be present on the insert.

**`PromotionalCampaignSeeder` remains** — the business-affecting half of #105, where a deploy silently switches off a running promo.

### No shipped notification pushes yet

The plumbing is complete and nothing is enabled. Turning push on for `subscription_expiring` or `visit_no_show` is now a `PATCH` an admin makes, which is the point — and a decision about noise, not about code.

## [2026-08-28] Payments — a provider abstraction, and a live finding that shaped it

**Scope:** `PaymentProvider` contract, `PaymentIntent`/`PaymentRedirect`/`PaymentVerification`, `CinetPayProvider`, `PayUnitProvider`, `PaymentProviderFactory`, `config/payment.php`, `PaymentService` refactored onto the contract, PayUnit gateway row. 18 new tests. Suite **842 → 859 / 2237 → 2277**.

### The routing layer was already waiting for this

`payment_gateways`, the `country_currency_gateway` pivot and `PaymentGatewayResolver` all shipped in Phase 11 expecting a driver layer — and `PaymentService` had a `match ($gateway->code)` with exactly one arm and a `throw` for everything else. The abstraction is not new architecture; it is the half that was never written.

### ⚠️ The finding: PayUnit reports SUCCESS for transactions nobody paid

Probing the sandbox with real credentials, a transaction that had only been **initialised** came back as:

```
"transaction_status": "SUCCESS",
"transaction_amount": null,
"transaction_gateway": null,
"message": "payment in progress"
```

Observed, not inferred. The documented status vocabulary is `PENDING | FAILED | CANCELLED | SUCCESS`, so the obvious implementation — map `SUCCESS` to completed — **hands a paid subscription to anyone who opens a checkout page and walks away**. Free plans for the price of one API call.

Two guards, deliberately layered:

1. `PayUnitProvider::verify()` refuses to report COMPLETED unless the amount **and** the gateway are both non-null. A missing amount means unpaid, whatever the status word says.
2. `PaymentVerification::isSettled()` additionally requires the amount to **equal** what was charged.

The second was already the CinetPay discipline — an amount mismatch flipped the payment to FAILED as a fraud signal. It stops being defensive and becomes load-bearing.

**This tightened CinetPay too.** The old code compared amounts only when the gateway supplied one, and trusted `ACCEPTED` when it did not. That is the same hole; it is now closed for both providers.

### The callback is a ping, not evidence

PayUnit documents **no webhook signature, HMAC or verification header** — the docs have no webhook section at all. Normally that would make a provider unsafe to integrate.

It does not here, because the interface makes callback authenticity irrelevant: `referenceFromCallback()` extracts one field and discards the rest, then `verify()` asks over an authenticated channel. A forged callback achieves exactly one thing — a redundant status lookup on a transaction the sender does not control.

The old code already half-did this (`handleWebhook` called `verifyTransaction` internally). Making it the *interface* rather than an implementation detail is what lets the weaker provider stop being the weaker integration.

The gateway is re-resolved **from the transaction row**, not from the caller: only the provider that issued a transaction can speak about it.

### Mistake worth recording

I wrote a fresh `PaymentMethod` mapping with invented case names (`CARD`, `MOBILE_MONEY`) instead of moving the existing one. The enum is `MTN_MOMO | ORANGE_MONEY | VISA | MASTERCARD`, and the original used substring matching precisely because providers return free-form labels like "MTN Mobile Money". Caught by an existing test on the first run; restored verbatim in both drivers.

Refactoring means *moving* code, not retyping it from memory.

### PayUnit ships inactive

The row exists, the driver works, and `is_active` is `false`. Routing traffic there needs the flag flipped **and** the pivot repointed — two deliberate steps, not a deploy side effect.

Confirmed available in the sandbox for Cameroon: `CM_MTNMOMO` and `CM_ORANGE`, both XAF, both ACTIVE, plus `WORLD_VISA`. KYC being under review did not block sandbox transactions. There is **no separate providers endpoint** — they come back inside the initialize response, scoped to the requested country and currency.

---

## [2026-08-28] #115 — Web Push, the third notification channel

**Scope:** `minishlink/web-push` v11, `push_subscriptions` table, `config/webpush.php`, `webpush:vapid` command, `WebPushChannel`, `WebPushMessage`, `PushSubscriptionController` + request, `User::pushSubscriptions()`, `openssl` added to the CI extension list. 13 new tests. Suite **829 → 842 / 2198 → 2237**.

### Why this was the gap

The registry ships eight notification types with per-user preferences and exactly **two** channels. The types whose value decays fastest — a plan lapsing in three days, a visit outcome, a login from a new device — landed only in an inbox. Push is the channel that makes them worth having, and the channel that makes the PWA worth installing.

### One payload for both platforms

The **Declarative Web Push** shape (`web_push: 8030`) is emitted always. iOS 18.4+ renders it with no service worker at all; Chrome hands the raw JSON to the worker, which reads the same `notification` object.

The alternative would be branching on a user agent — which the push service has already discarded by the time the message is delivered. There is no request to inspect. One payload is not a convenience here, it is the only thing that can work.

### `updateOrCreate` keyed on the endpoint, not the user

Two failures this prevents, both mundane and both certain:

- **A browser re-subscribes on every service worker update.** Inserting each time gives a daily user one duplicate notification per deploy.
- **On a shared phone**, the endpoint must follow whoever signed in last, or the device keeps delivering the previous user's notifications.

The endpoint carries a **unique index in the database**, not just service-layer logic — the failure it prevents is one person's notifications reaching another, and that must not depend on a code path being taken. Hashed (`md5(endpoint)`) because a btree entry is capped near 2704 bytes and the spec sets no endpoint length.

### Only 404/410 deletes a subscription

Those mean the browser dropped it — cleared site data, uninstalled, revoked permission — so retrying is a growing pile of guaranteed failures.

**Everything else is the push service having a bad day.** Deleting on any failure would silently unsubscribe users during an outage, and they would never know to re-enable it.

### Two library traps, both caught only by running it

**`flush()` returns a `Generator`, not an array.** A test double returning an array trips the declared return type — and my own `catch (Throwable)` swallowed it, so the symptom was a delete that silently never happened rather than an error. The diagnostic was in the log, not the failure output.

**The constructor's third argument is a PSR-18 client, not a timeout.** Passing an int type-errors at construction, which surfaces only when something first tries to push. Timeouts are configured on the Guzzle instance instead.

### The client is resolved lazily, and that is load-bearing

Constructing `WebPush` validates the VAPID keypair and throws when there is none. Injecting it would run that check **before** the "is push configured" guard — so an environment without keys would fail at container resolution and take down every other channel on the same notification.

An unconfigured environment must degrade to *no push*, never to an exception that stops the mail. Resolution still goes through the container, so a test double binds exactly as it would for a constructor dependency.

### ⚠️ `default_channels` is still a Chekhov's gun

The registry has a `default_channels` JSONB column that is seeded, exposed by `NotificationTypeResource`, editable by nobody, and **read by nothing that decides delivery**. `via()` remains hardcoded per notification class.

It is also the right home for this: wiring `via()` to the registry would make enabling push on a type an admin config change rather than a deploy. Deliberately not done here — it changes `via()` for every notification at once, which is its own blast radius and its own PR. **This slice is infrastructure; no shipped notification pushes yet.**

---

## [2026-08-28] Media publish gates — resolution, blur, and the duplicate vector the feed creates

**Scope:** `ImageSignature` (dHash + variance-of-Laplacian), `ListingMediaGate`, `media.perceptual_hash` / `media.sharpness` migration, pipeline computes both, gate wired into `ListingService::publish()`, `media.gates` config. 14 new tests. Suite **815 → 829 / 2183 → 2198**.

### Signals async, enforcement sync

Both signals need a decode, which is exactly the work #114 moved off the request — so they are computed in the queued job and merely *read* at publish.

Rejecting at upload sounds friendlier and is not: an agent uploading ten photos would get a confusing partial failure mid-batch. Publish is already where the platform decides (quota, publishing rights), so it is where one clear, actionable answer belongs. Two integer columns replace opening ten files.

### The duplicate gate exists because of a design decision elsewhere

The weighted feed sizes tiles by **photo count**. That makes the rational move for an agent uploading the same room eight times — a bigger tile for no extra work.

**The design creates the incentive; the pipeline has to close it.** Shipping the gate before the feed is the difference between preventing a behaviour and enforcing against one agents have already learned.

Compared on **Hamming distance, never equality**. A duplicate arrives rescaled or recompressed — that is what an upload pipeline does to it — so it is a *near* match, and an equality check would miss precisely the case worth catching.

### dHash, not a DCT-based pHash

`perceptualHash()` compares each pixel with its right neighbour on a 9×8 greyscale thumbnail: 64 comparisons, 64 bits, hex encoded.

It describes **gradient direction rather than absolute values**, which makes it naturally immune to rescaling, recompression and brightness shifts — the exact transformations a re-upload applies. A DCT-based pHash is more robust to rotation, which nobody does to a room photo, at the cost of a transform to get wrong. Tested against a real image and a half-size re-encode of it.

### Laplacian by hand, because the built-in destroys the signal

`imageconvolution()` clamps results to 0–255. A Laplacian is a second derivative and is **negative half the time**, so clamping discards half the response — the variance would be measuring the clipping, not the focus. Computed manually over a 256px greyscale downscale instead.

Downscaled deliberately: an absolute measure would make the score depend on megapixels, so a large blurry photo could outscore a small sharp one.

### The threshold is deliberately low, and that is the interesting decision

The score is **unitless and content-dependent** — a photo of a blank wall scores near zero while being perfectly in focus.

Interiors in Douala are frequently dim, and a sharpness heuristic that rejects dim rooms rejects honest listings. The asymmetry decides it: **a false positive costs an agent their listing; a false negative costs one soft photo.** So the floor catches "clearly unusable", never "not studio quality", and the raw score is stored so the number can be tuned against real uploads rather than guessed at twice.

### What the gate must not do

- **Never block on an unprocessed photo.** An upload waiting on the queue has no signals, and refusing to publish because a worker is behind would make queue lag indistinguishable from a rejected listing.
- **Never block a listing with no photos.** A minimum photo count is a product decision, not a quality one, and is not taken here.
- **Never say "one of your photos".** Every refusal names the offending uuid — the generic message is unactionable at ten photos.

### Recomputed on every pass, unlike EXIF

The signals are derived from pixels, which survive the archive round trip, so a reprocess recomputes them safely. That is the opposite of the EXIF rule from #114, and worth stating explicitly because the two live three lines apart in the same method.

---

## [2026-08-28] #113 — taking a listing down now takes its photos down

**Scope:** `MediaVisibilityService`, `media.concealed_at` migration, four call sites wired (`ListingService::publish/archive`, `AgentPublishingService::revoke`, `ListingQuotaService::sweepOverLimitAgents`, `UserModerationService::archiveListings`), `Media::variantUrls()` guard. 11 new tests.

### The gap

Media was served straight off the `public` disk with no authorization anywhere in the path. So every enforcement route removed the listing from search and left the photos serving at their original URLs indefinitely:

| Action | Listing | Images |
|---|---|---|
| `revoke()` with take-down (#80) | `ACTIVE` → `DRAFT` | still served |
| Report upheld with `freeze_publishing` (#96) | publishing frozen | still served |
| `listings:enforce-quota` (#101) | `ACTIVE` → `DRAFT` | still served |
| Ban (`UserModerationService`) | `ACTIVE` → `ARCHIVED` | still served |

The take-down protocol from #80 exists for exactly one case: **a report alleging the listings themselves are fraudulent** — the case where leaving them up is what causes the harm. That is precisely the case this defect failed. The mechanism was weakest where it mattered most.

### The trap: photos belong to the property, not the listing

`Property hasMany MarketActivity`, and `MediaService::uploadForProperty` attaches media to the **property**. So the same flat can be listed for rent *and* for sale, sharing one set of photos.

The obvious rule — "listing left `ACTIVE` → hide its photos" — would **blind a sibling listing that is live and innocent**. And it would pass every obvious test. You would find it when a real agent's live sale listing lost its images because their rent listing got swept.

**The correct rule is a reference count, not a status copy: a file is concealed when nothing visible still points at it.** Property media is visible while the property has ≥1 `ACTIVE` listing; listing-attached media follows its own listing. A test pins the two-listing case in both directions.

### Not an observer, and that is the interesting part

A model observer on `MarketActivity` is the obvious mechanism, and it would have been wrong: `ListingTakedownService` deliberately uses one raw `UPDATE … RETURNING` — chosen in #101 because SELECT-then-UPDATE leaves a window where a listing is published between the read and the write — and **Eloquent events do not fire on bulk statements.**

So an observer would silently miss the revoke path *and* the quota sweep: the two highest-volume, highest-stakes routes. It would give false confidence exactly where the guarantee matters. Four explicit calls are uglier and correct.

### Moved, not deleted

Derivatives go to `concealed/m/{uuid}/…` on the private disk. Restoring a wrongly-suspected agent then costs a file move rather than re-encoding their entire catalogue — the same reasoning that makes `AgentPublishingService::restore()` cheap enough that an admin will actually use it. A test asserts the restored bytes are identical, not merely equivalent.

Flat, uuid-keyed derivative paths (chosen in the #114 slice) are what make this a fixed set of known keys rather than a directory walk.

### File moves sit outside the transaction

`revoke()` wraps its status change and audit row in `DB::transaction`. The media sync runs **after** it commits, because moving objects is not transactional: inside, a rollback would leave files moved and the database reverted — photos missing from a listing that is still live, with nothing recording why. The failure mode of the chosen order is the milder one.

### #96 deliberately does not hide anything

An upheld report with `freeze_publishing` stops the agent publishing **more** but leaves existing listings live — `revoke()`'s documented default, because most investigations end in nothing and lost visibility cannot be given back. So the photos stay up, and a test pins that. Taking them down remains the opt-in `take_down_listings` path.

### The API stops advertising what it will not serve

`Media::variantUrls()` returns `[]` for a concealed row. Returning URLs that 404 is worse than returning none — a client cannot distinguish "temporarily broken" from "deliberately withdrawn", and would retry.

---

## [2026-08-27] #114 — the media pipeline, and the end of the EXIF leak

**Scope:** `config/media.php`, `ImageProcessor` + `InterventionImageProcessor`, `ExifReader`, `MediaPipeline`, `ProcessMediaUpload`, `UnprocessableImageException`, media migration, `MediaResource` variants, `MediaService` dispatch. 11 new tests. Reference doc at `plan/media-pipeline.md`.

### What was actually there

Nothing. `MediaService::uploadForProperty()` called `$file->store(...)` and that was the whole pipeline — the raw upload was what renters downloaded. No image library was installed. `StoreMediaRequest` allows 50MB × 10 files, so one listing could be half a gigabyte of untouched phone photos served at full resolution to mobile users on metered data.

And those photos carried **GPS EXIF**, on a disk symlinked into `public/`.

### Why that mattered more than "unoptimised images"

The platform's entire contact model is that the address is not disclosed until a visit is booked: contact PII is chat-only, booking requires identity verification, the agent controls the viewing. A listing photo with intact EXIF hands anyone who downloads it the coordinates, bypassing all of it — with no record that it happened.

### Extract, then strip

The design is not "strip EXIF". It is **read the GPS into a column, then destroy the metadata everywhere including the original.**

That keeps the signal (a location cross-check that feeds admin review) while removing the liability entirely: after processing, *no stored file carries coordinates*, so there is nothing left to leak through a future misconfiguration.

**Order is load-bearing and easy to get backwards.** Re-encoding destroys EXIF, so the read has to happen before the first derivative is written. Get that order wrong and the code still runs, the tests on stripping still pass, and the signal is silently always null.

### `strip: true` is passed explicitly, though it is redundant today

Intervention's encoders take a `strip` flag. Decoding to a pixel buffer and re-encoding already discards metadata, so passing it changes nothing right now.

It is passed anyway because **relying on a side effect for a privacy guarantee is how the guarantee quietly stops holding.** A future driver, or an encoder that learns to preserve EXIF, would reintroduce #114 with nothing in the code to contradict it.

### The test had to build its own EXIF

`UploadedFile::fake()->image()` produces a valid image and never any EXIF — so a test asserting "no GPS in the output" would pass against a file that never had any, proving nothing. The suite hand-builds a minimal APP1 segment with a GPS IFD, which also let the coordinates vary per test.

That cost one debugging cycle: the first version put the GPS IFD pointer at the wrong byte offset, and the reader correctly returned null. Worth it — the stripping tests are now real.

### GD is the default, and that is a correction

The earlier recommendation was Imagick. **Imagick is not installed in Laragon and is not in the CI extension list**, so defaulting to it would have produced a pipeline that ran in neither environment.

GD is present everywhere, and this build has **WebP *and* AVIF** support plus `exif`. It covers the entire ladder. Imagick and libvips stay available as a config swap — `ImageProcessor` is three methods and leaks no engine types.

AVIF is deliberately **not** enabled despite being available: it encodes far slower, and the saving over WebP does not pay for that on a queue that has to keep up with bulk uploads.

### Derivatives are addressed by convention

`m/{uuid}/{width}.{ext}` — never stored per row. Two consequences:

- adding a rung to the ladder needs **no schema change and no backfill**; `Media::availableWidths()` derives what exists from the source width and config
- a take-down becomes a **single prefix operation** rather than a walk over stored paths, which is exactly what #113 needs next

### Guards

**Pixel count checked before decoding.** A JPEG that is small on disk can be enormous decoded; GD allocates ~4 bytes per pixel, so 50MP is ~200MB on a worker that may run several. `getimagesize()` reads the header only, which is what makes it safe to call on a file whose decoded size has not been vetted. A guard that runs after the allocation is not a guard.

**Never upscales.** A source narrower than a rung skips it — writing an upscaled 1600px version of a 500px photo costs storage to deliver a worse image. A source narrower than *every* rung still gets the smallest one at its own size, so it has something to serve.

### The dependency bump that came with it

`composer require` surfaced 12 pre-existing advisories, one high: **CVE-2026-69246**, a noncanonical host bypassing Guzzle's host-based checks. Guzzle reaches this app through Socialite's OAuth calls and the CinetPay client — both talking to third-party hosts — so a host-check bypass is not theoretical. Patched to 7.15.5 with psr7 and promises; `composer audit` is clean.

### The bug the integration run found

The 11 tests passed in isolation and one failed once dispatch was wired in, because the test queue runs synchronously: the upload processes itself, and the test then processed it a second time.

The second pass read from the **archived original, which this pipeline had already stripped**, and dutifully overwrote `exif_lat`/`exif_long` with null.

So the pipeline was idempotent for *files* and destructive for *data*. Changing the ladder and re-running — a normal operation, and one `plan/media-pipeline.md` recommends — would have erased every extracted coordinate with nothing to report it.

**EXIF is now read exactly once**, on the first pass, from the raw upload; the presence of `original_path` is the marker that the read has happened. A test pins it, and the doc that wrongly claimed reprocessing was wholly safe was corrected.

Worth noting how it surfaced: not by review, and not by the unit tests, but by the moment the job was connected to real dispatch. Isolation testing cannot see a bug whose cause is *being run twice*.

### Migration note

Uses `CREATE INDEX CONCURRENTLY` and `$withinTransaction = false`, per the epic #83 invariant. Nearly shipped as a plain `$table->index()` — which would have made this the fourth entry on the pre-launch blocker list rather than the first one to comply.

## [2026-08-27] #51 — the subscription lifecycle finally closes

**Scope:** `ExpireLapsedSubscriptions` command + 03:00 schedule, `AdminMetricsService::subscriptions()` time guard. 8 new tests.

### What was actually wrong

`SubscriptionStatus` shipped with four cases and **only `ACTIVE` was ever written.** A subscription that ended last month still described itself as active.

Entitlement was never affected — every resolver requires `ends_at > now`, so this was never an access-after-expiry hole. What it broke was everything that read the column *directly*: the admin metrics, and any future client told to trust it.

### The audit offered a fork, and the two branches are not equivalent

> *"implement the expiry/cancellation transitions … or drop the unused states + `cancelled_at`"*

The three dead states are not dead in the same way:

- **`EXPIRED`** is the only one that makes the column **lie**. Implemented.
- **`PENDING`** is redundant by construction — `payment_transactions` owns the pre-payment state, and a `user_subscriptions` row only exists after a successful webhook.
- **`CANCELLED`** is unused vocabulary that the resolver already handles correctly, and a shipped test exercises it. Dropping it means a migration to add it back the first time a cancel flow ships.

**Unused is not the same as wrong.** Only `EXPIRED` was fixed; the vocabulary stays. Consistent with the standing note that this audit's diagnoses are reliable and its prescribed fixes often are not.

### The check that made this safe to do at all

Flipping `status` on live rows is only safe if nothing resolves entitlement through it. Two queries matter:

| Query | Filters on status? | Effect of the flip |
|---|---|---|
| `resolveActive()` | yes, **plus** `ends_at > now` | none — a flipped row already failed the time clause |
| `resolveMostRecentlyExpired()` | **no** — purely `ends_at` vs the grace cutoff | none |

The second is the load-bearing one. **Grace is resolved on time alone**, so flipping a row does not end anyone's grace window. If that ever changes, this command would silently cut every user's grace period short — entitlements vanishing up to a week early, with nothing in the logs. Hence a dedicated regression test that asserts a user inside grace still resolves their plan *after* the sweep runs, rather than trusting the reading.

### `CANCELLED` is excluded, deliberately

The `UPDATE` filters `status = ACTIVE`, so a cancelled subscription past its end date keeps saying `CANCELLED`. Cancellation is a deliberate act with its own timestamp; rewriting it as the blander "expired" would erase the distinction between *someone left* and *time ran out* — which is exactly the question churn analysis asks.

### One UPDATE, no chunking

Unlike the visit and quota sweeps, there is nothing to compute per row and no side effect to fire — no notification, no event. Reading rows into PHP only to write them straight back would be pure cost. `updated_at` is allowed to move, because the row genuinely changed.

### The metric is fixed independently of the sweep

`AdminMetricsService` counted `status = ACTIVE` with **no date guard**, so every subscription ever sold stayed "active" forever (QUAL-9). It now filters on `ends_at` **as well as** status.

Both guards, deliberately. The sweep runs once a day, so a status-only filter would still over-count between a subscription lapsing and the next 03:00 pass. **A number someone makes decisions from should not be correct only when a cron job has run.**

### Schedule slot

03:00 UTC — after the 02:00 visit sweep, before the 04:00 quota sweep, so anything downstream reading `status` sees honest state.

---

## [2026-08-27] #101 · Slice 2 — the quota sweep, and the warning that makes it defensible

**Scope:** new `ListingTakedownService`, `ListingQuotaService::sweepOverLimitAgents()` + `listingsAtRiskOnLapse()`, `ListingsUnpublishedNotification`, `listings:enforce-quota` command + 04:00 schedule, `SubscriptionExpiringNotification.listings_at_risk`, `AgentPublishingService` rewired. 15 new tests, 1 rewritten.

### There is no event to hang this on

A plan does not expire actively — it stops being current. `subscriptions:check-expiring` fires *before* expiry as a reminder; **nothing fires at expiry, and nothing at grace-close** (audit #51). So enforcement had to be a scheduled sweep rather than a listener.

### The condition is "over the limit", not "plan expired"

The over-limit state has **two** causes: a lapsed plan, and an admin lowering an allowance through the slice-1 API. Only the general form covers both, and a test pins each cause separately. Written as an expiry check, half the cases would pass through silently — and the half introduced by our own admin endpoint at that.

### All of them, not the excess

An agent with 3 live listings and an allowance of 2 loses **all 3**. Deliberate: the alternative is the platform choosing which of an agent's listings deserves to survive, and it has no basis for that judgement. The agent does.

It also buys idempotence for free. After a sweep the active count is 0, so the condition cannot match again until the agent republishes — no cursor, no "already swept" flag, no second-run guard. Pinned by a test rather than assumed, per the issue.

### The dependency graph decided where the take-down lives

`returnLiveListingsToDraft()` was private on `AgentPublishingService` and now has a second caller. It could not move to `ListingService` or onto `ListingQuotaService`: **`ListingService` already injects `ListingQuotaService`**, so either placement closes a cycle and the container fails to resolve at all.

Hence `ListingTakedownService` — one method, beneath both callers. The `UPDATE … RETURNING` reasoning travelled with it intact.

### `chunkById` is load-bearing, not habit

The sweep filters on "has at least one active listing", and sweeping an agent **removes them from that set**. Rows leave the result set as the loop runs, so an offset-paginated `chunk()` would skip agents — the #32 lesson, arriving from the opposite direction (there it was rows *staying*; here it is rows leaving).

`FeatureGateService::flush()` runs per chunk. It memoizes plan resolution per user and is a **container singleton**, so across a pass over every agent on the platform its cache is unbounded. Flushing per chunk keeps peak memory proportional to the chunk, not the agent count.

### The notification is mail-only and unregistered, on purpose

Mirrors `AgentPublishingRevokedNotification` rather than the `notification_types` registry. **An event that takes an agent's listings off the market must not be silenceable by a preference** — the person most likely to mute platform mail is exactly the person who most needs this message. It is also the only prompt to act: nothing republishes on the agent's behalf, so an agent who never reads it simply has no live listings and no explanation.

### The warning is scoped, and it is why the harsh rule is acceptable

`SubscriptionExpiringNotification` gains `listings_at_risk`. Non-zero **only** for agents who would actually lose listings; renters and agents already inside the free allowance get 0.

Blanket warnings are the failure mode here — a warning that does not apply teaches people to ignore the ones that do. And the reminder already reaches the right people at roughly the right time, so it carries the warning rather than a second notification competing with it.

A number, not a sentence: this is a database notification, so the payload is data and the frontend owns the copy.

### ⚠️ One test was rewritten, not deleted

`ListingQuotaTest` → *"leaves listings live when the allowance shrinks, but blocks new ones"* asserted that **nothing is retroactively unpublished**. This slice reverses exactly that guarantee.

It is now *"blocks new listings the moment the allowance shrinks, before any sweep runs"*, keeping the narrower half that is still true and pinning the **gap** that now exists: an agent whose grace closes at noon keeps their listings until 04:00 the next morning, and the API must refuse new ones throughout. The comment records what the test used to assert and why it changed, so the reversal is visible in the diff rather than looking like a deletion.

### Schedule slot

04:00 UTC — clear of the 02:00 visit sweep (no contention with trust-score recomputes) and **ahead of** the 09:00 expiry reminder, so an agent is never warned about listings that came down five hours earlier.

---

## [2026-08-27] #96 — an upheld report can now freeze publishing

**Scope:** `ReviewReportRequest` (+`freeze_publishing`), `ReportService::review()` + `targetUser()`, `AgentPublishingService::revoke()` gains `$context`, `ReportController`. 10 new tests. Suite **759 → 769 tests / 2069 → 2097 assertions**.

### What the gap actually was

Phase 9.3 built reports end to end: submission, an admin queue, three outcomes, a notification to the reporter. Upholding one incremented `trust_scores.reports_against` and recomputed the score.

**That was the entire consequence.** A confirmed report of fraudulent listings moved a number by three points and left the listings in front of renters, the agent free to publish more, and the admin with no action available from the screen they were already on. The enforcement half has existed since #80 — `AgentPublishingService::revoke()` writes an audit row, notifies the agent and optionally pulls live listings — it simply was not reachable from the place where someone is judged guilty.

### Opt-in, and never a threshold

`freeze_publishing` defaults to false. One upheld report is not proof of a pattern, and an admin working a borderline case should not have to choose between "no consequence at all" and "stop their business".

**An automatic threshold was explicitly rejected**, and the test `it('never freezes automatically, however many reports are upheld')` pins that. "Freeze after N upheld reports" hands anyone who can file N reports the power to stop a competitor trading — the enforcement becomes the attack. If a threshold is ever wanted it should raise a flag for a human, not act on its own.

### Incoherent input is refused, not ignored

`freeze_publishing` on a **dismissed** report, or against a target who is **not an agent**, returns 422 rather than being silently dropped.

Silently ignoring it is the tempting option and it is the wrong one: the admin closes the screen believing someone has been stopped from trading, and nothing anywhere contradicts them. Unlike most validation failures this one is invisible — there is no missing record to notice later.

Rejecting at the request layer also keeps the review atomic. Nothing is written, so the admin fixes the request and resubmits against a report that is still `PENDING`, instead of discovering the outcome is already recorded and the freeze is not.

### One resolution, shared

The guard needs to answer "is this report's target an agent?", and reports can point at a **listing** — in which case the answer is its owner. `ReportService::resolveTargetUserId()` already did exactly that mapping for the reputation penalty, so it was exposed as `targetUser()` rather than reimplemented. Two implementations of "whose report is this really" would eventually disagree, and the disagreement would be silent.

The predicate matches `AgentPublishingService::assertIsAgent()` verbatim for the same reason: if the guard and the service ever diverge, validation passes and the service throws — a 500 on a request the API just called valid.

### The freeze runs outside the review transaction

`revoke()` opens its own transaction and notifies the agent **after** committing it. Called from inside `review()`'s transaction, that mail would go out while the outer transaction was still open — and a rollback would leave an agent told their publishing was frozen when it was not.

The cost is that a failure in the freeze leaves an upheld report without one. That is the right way round: **a visible error an admin can retry beats an email that cannot be recalled.**

### Linking the freeze to its cause

`revoke()` gained an optional `$context` array merged into its audit metadata; the report review passes `report_uuid`. `audit_logs.metadata` is JSONB, so the row is reachable from both ends — by target user, or by the report that caused it — with no schema change and no second audit row to keep in step.

### Live listings stay visible

The freeze does **not** take listings down. `revoke()`'s own default, and its reasoning holds here: most investigations end in nothing, and pulling an innocent agent's listings costs visibility that cannot be given back. An admin who wants the take-down still has `POST /admin/agents/{user}/publishing/revoke` with `take_down_listings`.

⚠️ **Worth a product decision later:** a report specifically alleging the *listings* are fraudulent is exactly the case that flag exists for, and it currently takes two API calls. Not added here because the issue did not scope it.

## [2026-08-27] Deploy guard — FRONTEND_URL must be exactly one absolute origin

**Scope:** `VerifyProductionSafety::frontendUrlProblem()`, 6 tests, `.env.example` documentation. Suite **753 → 759 tests / 2057 → 2069 assertions**.

### The near-miss that prompted it

While wiring the two Nuxt apps, `FRONTEND_URL` was set to `"https://drim-home-fo.test, https://drim-home-fo-admin.test"` — two origins in one variable, which reads as reasonable because *something* in this codebase does treat it as a list.

**Six call sites read `FRONTEND_URL`. Exactly one splits it.**

| Consumer | Treatment | Result with a comma |
|---|---|---|
| `config/cors.php` | `explode(',')` + `trim` | ✅ correct |
| Email-verification redirect | string concat | ❌ malformed |
| Email-change redirect | string concat | ❌ malformed |
| Password-reset link | string concat | ❌ malformed, **and it leaves by email** |
| OAuth callback URIs | env interpolation | ❌ won't match the registered URI |
| `PaymentService::resolveReturnUrl` | `parse_url(…, PHP_URL_HOST)` | ❌ host parses as `drim-home-fo.test, https` |

### Why the CORS row is the dangerous one

CORS is the only consumer a human would exercise in a browser, and it is the only one that works. So the misconfiguration **validates itself**: the check you would run passes, and five string-concatenation call sites quietly emit garbage.

The payment row deserves its own note. `resolveReturnUrl` compares the caller's host against the parsed frontend host as an open-redirect defence. A host of `drim-home-fo.test, https` can never match anything real, so the guard does not fail open — it fails **closed permanently**, silently rejecting every legitimate return URL in favour of a default that is itself malformed. A security control that stops working without stopping *running* is worse than one that throws.

### The guard

`app:verify-production-safety` gains check 6. Rejects: empty, any comma, no scheme/host, a non-http(s) scheme, a path component, a query or fragment. Accepts a trailing slash, since every caller already `rtrim`s one.

**A path is rejected deliberately.** Every consumer appends its own (`/auth/reset-password`, `/subscriptions`), so a base path would be dropped by all of them and doubled by none — a silent truncation rather than a visible error.

### The durable fix is the guard, not the value

The `.env` value was corrected in minutes. The guard is what stops the next person — or the next environment — repeating it, and it follows the pattern the audit work kept arriving at: convert a rule someone must remember into one the build enforces. `.env.example` now states the scalar-vs-list distinction outright rather than leaving it to be inferred from two adjacent variables.

### Also fixed

`CORS_ALLOWED_ORIGINS` was never set locally, so it fell back to `FRONTEND_URL` — meaning the admin app would have been blocked at preflight with a message pointing at neither variable.

## [2026-08-27] #101 · Slice 1 — plan entitlements become admin-editable, free allowance drops to 2

**Scope:** `AdminPlanController`, `UpdatePlanFeatureRequest`, `FeatureValueType::validationRule()/serialize()`, `AuditAction::PlanFeatureUpdated`, 2 routes, `PlanSeeder` (default + clobbering fix). Suite **740 → 753 tests / 2010 → 2054 assertions**.

### Why this had to come before the sweep

Slice 2 unpublishes agents who sit over their allowance. That is only defensible if the allowance is a number someone can actually set — sweeping people against a figure that can only be changed by a deploy is a policy nobody owns. So the knob ships first, and the sweep is written against "active > current limit" rather than "plan expired", which covers both causes (a lapsed plan, and an admin lowering the number).

### `PlanSeeder` was rewriting admin configuration on every run

It called `$plan->features()->sync($sync)`, which rewrites every pivot row. Harmless for as long as feature values were seed-only — and a live bug the instant this slice made them editable, because any deploy that seeded would silently revert an operator's configuration with no error and no log line.

Now create-only: a pivot value is written only when the row does not exist. Fresh installs and the test suite are unaffected (no pivots exist yet, so seeded defaults still apply — pinned by a test that detaches the row and re-seeds).

**The cost, taken knowingly:** a feature *removed* from the seeder array no longer detaches on the next run. That is the right trade — un-granting an entitlement should be a migration or an admin action, not a side effect of seeding.

This is the same rule as #105, third seeder: **a seeder must not write a column an admin can edit.** One owner per field.

### The trap: Laravel scoped a nested binding without being asked

`PATCH /admin/plans/{plan}/features/{feature:slug}` 404'd on every feature a plan did not already carry, while working fine for ones it did.

Declaring a custom route key (`:slug`) on a parameter nested under a parent turns on **automatic scoped implicit binding** — Laravel resolves `{feature}` through `$plan->features()` instead of `Feature::query()`. So the endpoint silently became "edit a feature this plan already has", which removes the ability to grant a feature to a tier that never had one — half of what it exists for.

Fixed with `->withoutScopedBindings()`. Caught only because a test covered the not-yet-attached case; the happy path passed throughout. Worth remembering for any future nested admin route.

### `-1` is a floor, not just a sentinel

INT features validate `min:-1`. `-1` means unlimited; nothing below it has a meaning, and an unguarded `-5` would be stored happily and then read by `ListingQuotaService` as a limit no agent can ever be under — blocking publishing entirely, with no error anywhere to explain it. The floor lives in `FeatureValueType` so every INT feature inherits it, not just `max_active_listings`.

### Audit metadata stores decoded values, not raw JSON text

`PlatformSetting` records `from`/`to` as the stored strings. Here they are `json_decode`d first, so the trail reads `2 → 3` and `null → true` rather than `"2" → "3"`. The audit log is read by a human during an incident, and `"true"` vs `true` is exactly the ambiguity that costs them time.

### The gate flush is defensive, not load-bearing

`FeatureGateService` memoizes `{plan}:{feature}` per request, so it is flushed after a write. Note that `ListingQuotaService::limitFor()` reads the pivot **directly** and never consults that cache — so nothing in the quota path was actually stale. The flush protects any future caller that does use the gate later in the same request.

### Tests

13 new in `AdminPlanFeatureConfigTest`, including the pattern this repo uses for config endpoints — **prove the edit changes behaviour at the call site**: an agent blocked at the seeded allowance of 2 publishes successfully after an admin raises it to 3, through the real publish endpoint.

Three existing tests pinned the old default of 5 (`FeatureGateServiceTest`, `ListingQuotaTest` ×2) and were updated to 2. They stay hardcoded on purpose — changing the free allowance *should* break a test and make whoever changed it look at the free tier's shape.

### ▶️ Slice 2 will contradict one existing test

`ListingQuotaTest` → *"leaves listings live when the allowance shrinks, but blocks new ones"* documents today's behaviour: nothing is retroactively unpublished. The sweep is precisely the change to that, so this test is rewritten in slice 2, not deleted quietly.

---

## [2026-07-26] Epic #83 · Slice 3 (#79) — agent registration + publishing gate. **Closes audit #25 [SEC-13].**

**Scope:** `profiles.publishing_enabled_at` migration, `RegisterAgentRequest`, `AuthController::registerAgent`, `EnsureAgentApproved` middleware, `MarketActivityPolicy::publish`, `AuthService::register` signature, `RegisterRequest`. Suite **672 → 681 tests / 1838 → 1863 assertions**.

### The defect, restated

`RegisterRequest` accepted `"role": "agent"` on a public unauthenticated endpoint, and the publish route was gated on `role:agent` alone. So a stranger could self-declare as an agent and put live listings in front of renters — who are themselves KYC-gated to *book*. The platform demanded ID from the victim and not from the perpetrator, and under Pure SaaS the visit fee is cash, agent-to-renter, with no escrow to reverse.

### Gate the capability, not the role

The role stays a UX label granted at signup; **publishing** is what requires clearance. The rejected alternative — grant the agent role only after verification — was worse in two ways: it made onboarding wait on a human review queue before an agent could do anything at all, and it could not express "verified agent, publishing frozen pending an investigation", which is the case that actually matters once someone is already inside.

### The role is now a typed parameter, not payload

`AuthService::register()` takes `UserRole $role` (default Renter) plus a `$profileAttributes` array. `$data['role']` is gone entirely. The point is structural: the route decides the role, and a route cannot be forged. A `role` key posted to either endpoint is now inert — covered by a test on both.

### Two gates, deliberately

`agent.approved` middleware sits on the publish route, where it is **visible at the route table**, and returns `403 AGENT_NOT_APPROVED` so a client can render something useful. `MarketActivityPolicy::publish` *also* checks the clearance, so any future call site reaching `authorize('publish', …)` inherits the rule. That duplication is the point: #25 happened because a route group looked sufficient and was not.

**The invariant to carry forward:** `role:agent` no longer implies vetted, so every future agent capability that reaches renters must check the publishing right — not just the role.

### Only the publish route is gated

Properties, draft listings and media stay open to any agent, so a new signup builds inventory while their identity sits in the review queue. That is the whole benefit of gating the capability rather than the role, and gating the group would have thrown it away.

### `publishing_enabled_at` is a timestamp, not a boolean

It records *when* clearance was given, which a flag cannot, and matches how this schema already models state (`profile_completed_at`, `reviewed_at`, `cooldown_until`). The reason for a later revocation goes to `admin_audit_logs`, which already accepts one and is already append-only — so no second column. Not mass-assignable, per the SEC-11 rule for capability-gating columns.

### ⚠️ Deferred to slice 4: what happens to live listings when publishing is revoked

Revocation lands with the admin endpoints in #80. Today, gating `publish` alone means a revoked agent's **already-active listings stay live and remain editable** — `update` is not gated, because an unapproved agent only ever has drafts. Once revocation exists that stops being true, and the answer (auto-archive? freeze edits? leave live pending review?) is a product decision that belongs with the endpoint that creates the situation.

---

## [2026-07-26] Epic #83 · Slice 2b (#78) — safe email change

**Scope:** `users.pending_email` migration, `EmailChangeService`, `ChangeEmailRequest`, `EmailChangeController`, 2 notifications, 3 routes. Suite **660 → 672 tests / 1788 → 1838 assertions**.

### Why not "write the new address and revoke verified"

That is the obvious implementation and it **hands the account to whoever performed the change**. Anyone with a session — a stolen token, a borrowed laptop, an XSS payload — sets the address to their own. Even unverified, the login identity has moved: the real owner can no longer sign in as themselves and has no way to discover why, because every notice the platform sends now goes to the attacker.

So the account's identity never moves on request. `users.email` is untouched until the new mailbox proves itself, and the **current** address is told immediately, with a cancel link. The window in which an attacker controls the account is the window in which the owner is being actively warned and can end it themselves.

### The hash makes links self-revoking

Both links carry `sha1(pending_email)`. Confirm and cancel each re-derive that from the row and compare, so **any link in flight dies the moment the pending change is cancelled or replaced** — no token table, no revocation list, no expiry sweep. Cancelling is a single column write that invalidates every outstanding link by construction. Same property slice 2 relied on to stop a pre-change link confirming a post-change address.

### `pending_email` is deliberately not unique

Two people may legitimately request the same address; only the first to *confirm* should get it. A unique index would reject the second request outright, which also leaks that someone else is mid-claim. The arbiter is the existing unique constraint on `users.email`, checked at confirmation time with a `UniqueConstraintViolationException` catch as the race backstop — the same shape `VerificationService::approve` uses for the document-hash invariant.

### Social-only accounts are refused, for now

They have no password (see the SEC-9 constant-hash fix), so there is nothing to re-authenticate against, and an email change with no re-auth is exactly the takeover this slice exists to prevent. They get `422 EMAIL_CHANGE_REQUIRES_PASSWORD` rather than a silent failure. **The follow-up that unblocks them is a set-a-password flow for social accounts** — worth filing when someone actually needs it. Note the change would otherwise be safe: `SocialAuthService` matches on `social_provider_id` first and only falls back to email for account linking, so a local address change does not break social sign-in.

### The change endpoint sits outside the verified-email gate

On purpose. Someone who mistypes their address at registration can never confirm it — they cannot read the mailbox — and slice 2 gates every other route. Without this escape hatch a typo is an unrecoverable account. Re-authentication by password is what keeps it safe despite being reachable unverified.

### The warning email masks the new address

It reports `n***@example.test`, not the full address. The notice needs to say *that* a change was requested, not *what to* — otherwise it becomes a way to read back an address someone else typed into your account.

---

## [2026-07-26] Epic #83 · Slice 2 (#77) — email verification

**Scope:** `User` implements `MustVerifyEmail`; new `VerifyEmailNotification`, `EnsureEmailVerified` middleware, `EmailVerificationController`; route regrouping; `AuthService::register` sends the link; new factory state. Suite **648 → 660 tests / 1758 → 1788 assertions**. **The platform's first outbound email.**

### The link points at the API, not the SPA

The obvious design — mail a link to the frontend, let the SPA pull `id`/`hash`/`expires`/`signature` off its own URL and rebuild the API call — was rejected. A signed URL is validated against the **exact** URL that was signed, so the SPA would have to reproduce it byte for byte; any difference in parameter order, encoding, or trailing slash invalidates it, and the failure is a 403 the user reads as "your link is broken".

Instead the mail links straight to `GET /api/v1/auth/email/verify/{id}/{hash}`, which verifies and then **redirects** to `FRONTEND_URL/auth/email-verified?status=…`. The signature is checked against the URL it was issued for, the link works from any inbox on any device without the SPA holding a token, and the frontend only needs a static result page reading one query param.

### Public, and why that is not a hole

The endpoint has no `auth` middleware, because it is opened from a mail client where no bearer token exists. The credential is the temporary signature: the URL cannot be forged without `APP_KEY`, and possession of it implies access to the mailbox — which is precisely the fact being proven. The `hash` (a SHA-1 of the address) additionally binds a link to the address it was sent to, so a link issued before an address change cannot confirm the new one. That property is what slice 2b's pending-email flow will rest on.

### Signature validated in the controller, not by `signed` middleware

`ValidateSignature` aborts with a 403 whose body is JSON. This URL is opened by a human in a mail client, so every failure path — bad signature, expired, unknown user, wrong hash — redirects to the SPA with a `status` instead. One consistent surface for the user, rather than a raw error page for two of the four cases.

### Custom middleware rather than Laravel's `verified`

Laravel's redirects to a named `verification.notice` route this API does not define. `EnsureEmailVerified` mirrors `EnsureIdVerified` exactly and returns `403 EMAIL_VERIFICATION_REQUIRED`, so a client branches on a stable code for both gates instead of parsing prose.

### Routes were regrouped rather than re-indented

`verified.email` was added to the main authenticated group's middleware array, and the authenticated `auth/*` block was lifted into its own group **without** the gate. Everything in that exempt group is account identity (`/me`), account exit (`logout`, sessions), or the means to finish confirming (`email/resend`) — gating those would leave an unverified account with no way forward and no way back. Doing it this way kept the diff to a few lines instead of re-indenting ~150.

### Why the existing suite barely moved

`UserFactory` already set `'email_verified_at' => now()`, so every factory-built user was already verified and ~650 tests passed untouched. Only **two** broke, both in `EndToEndLifecycleTest`, and both for the right reason: they register through the API and then use the platform, which now requires confirming first. Fixed by calling `markEmailAsVerified()` in the test — standing in for the user clicking the link — rather than by weakening the gate. New `emailUnverified()` factory state covers the negative cases; named for the email to stay unambiguous next to the unrelated `identityVerified()` KYC state.

### Test gotcha worth remembering

`actingAs()` authenticates with a `TransientToken`, which has no `delete()` — so any test hitting `/auth/logout` (which revokes the current access token) must use a real bearer token instead. `actingAs()` also persists for the whole test, so mixing it with an `Authorization` header does not work: the guard state wins. The logout case had to become its own test.

---

## [2026-07-26] Epic #83 · Slice 1 (#76) — notification delivery moved onto the queue

**Scope:** new `App\Notifications\QueuedNotification` base class, 8 notification classes rebased onto it, `config/queue.php`, 1 new test file. **Closes the open half of audit #32.** Suite **644 → 648 tests / 1745 → 1758 assertions**, all green.

### This reverses a decision recorded in this changelog, deliberately

On 2026-05-24 (Phase 10) notifications were made synchronous on purpose, and on 2026-07-26 the audit's `ShouldQueue` recommendation was rejected for the same reason. Both were correct **on the facts available at the time**: the only channel was `database`, so "async" meant deferring a single cheap insert onto a queue that no worker was draining. Queueing would have stopped delivery silently.

Two facts have since changed, and both come from the product side rather than the audit:

1. **The deployment will run a queue worker** (confirmed with the user, 2026-07-26).
2. **Mail is joining the channel list** — epic #83 puts email verification and KYC-rejection notices on the critical path. Third-party SMTP inside a user-facing request is exactly the failure mode that must not exist: when the provider is slow, registration is slow; when it times out, registration *fails* and the user cannot tell whether their account exists.

The finding did not change. Its premise did. That is worth recording precisely, because a future reader comparing the 2026-05-24 entry with this one will otherwise read it as drift.

### Why a base class rather than `implements ShouldQueue` on each of the 8

All eight already imported `Illuminate\Bus\Queueable` without implementing `ShouldQueue` — the trait alone queues nothing, so the original design clearly anticipated this step. A shared abstract parent keeps the retry policy in **one** place, which matters because that is a number you tune once and want applied everywhere. `tries = 3` with `backoff = [10, 60, 300]`: escalating, because the usual causes (provider rate limit, transient outage) resolve over minutes; finite, because a notification that has failed three times is something to investigate, not to retry forever.

### `after_commit` is set on the connection, not on the class

The first attempt declared `public bool $afterCommit = true;` on the base class and **fataled at boot**: `Illuminate\Bus\Queueable` already declares `$afterCommit`, and PHP requires a class property that collides with a trait property to match its visibility *and* initial value. Typing it, or giving it a different default, is a composition error.

Setting `'after_commit' => true` on the `database` queue connection is better anyway. Several services dispatch domain events inside `DB::transaction()`, so without it a worker can pick up a job while the creating transaction is still open and read a row that does not exist yet — or one about to be rolled back. Audit #32 already had to restructure `VisitNoShow` out of a `lockForUpdate` block for a neighbouring reason. A safety property that must be remembered on every new job class is one that will eventually be missed; at the connection it covers everything by default.

### The test suite cannot catch the thing this change risks

`phpunit.xml` sets `QUEUE_CONNECTION=sync`, so queued jobs run inline and **all 644 existing tests passed without modification** — which is precisely why "tests are green" was never evidence either way on this question. The danger lives only in an environment with a real queue and no worker, which the suite cannot reach.

So the first test pins the contract structurally: it reflects over every class in `app/Notifications` and asserts each non-abstract one implements `ShouldQueue`. Any notification added later that forgets to extend the base class fails immediately. The remaining three cover the queue push, the connection-level after-commit setting, and the retry bounds.

---

## [2026-07-26] Wave 3 · #31 [MED-1] + #32 [MED-3] — chat inbox index + bounded scheduled scans

**Commit:** `32d646d`. **Scope:** 1 new migration, `VisitConfirmationService`, `CheckExpiringSubscriptions`, 2 new test files, shared test helper. Epic #61 → **30/59**.

### #31 — why a unique index did not help

`listConversations` asks "every conversation this user takes part in", which compiles to:

```sql
WHERE EXISTS (SELECT 1 FROM conversation_participants
              WHERE conversation_id = conversations.id AND user_id = ?)
```

The only index was `unique(conversation_id, user_id)`. **A btree can only be searched from its leading column**, so that index serves `ensureParticipant()` — which knows both ids — but cannot enumerate one user's rows. The lookup fell back to scanning `conversation_participants`, a table that grows with *total platform* conversations, not with the user's own. The inbox therefore got slower for every user as the platform grew.

Same root cause as #30: **on PostgreSQL a foreign key does not create an index**, unlike MySQL/InnoDB. That trap has now produced two Medium/High findings in this schema; worth checking any future FK that appears in a `WHERE`.

Added `(user_id, conversation_id)` — the trailing column lets the join back to `conversations` resolve from the index rather than a heap fetch — plus `conversations.updated_at`, which backs the inbox's `latest('updated_at')` ordering (otherwise a sort over every conversation row per request).

### #32 — two separate defects behind one finding

**Unbounded reads.** Both scheduled jobs did `->get()` then `foreach`. Neither result set is bounded in principle: a paused scheduler or a booking spike makes the overdue-visit batch as large as the backlog, and `--days` widens the subscription window arbitrarily. Both now use `chunkById(200)`.

**`chunkById` rather than `chunk` is load-bearing in `processOverdue`.** `penalize()` transitions each row out of `SCHEDULED`, so rows leave the result set as the scan proceeds. Offset pagination would then skip rows — page 2 of a set that just lost its first 200 entries is not the rows you wanted. An id cursor is unaffected. (In `CheckExpiringSubscriptions` rows stay in the set, so either would be correct; `chunkById` is used anyway for consistency and stability.)

**A lock held across a write.** `processOverdue` dispatched `VisitNoShow` *inside* its `lockForUpdate` transaction. The listener writes a notification row synchronously by design, so the visit row stayed locked for the duration of that write — and would stay locked for the duration of any slower listener added later. `penalize()` now returns the offender out of the transaction and dispatches after commit. The null return distinguishes "already processed by a concurrent run" from "penalised", so no event fires on the short-circuit path.

Restructuring rather than `ShouldDispatchAfterCommit` was chosen deliberately: it is explicit at the call site, carries no dependency on how `RefreshDatabase` interacts with the transaction manager, and does not change behaviour at any future dispatch site of the same event.

### ⚠️ The audit's third recommendation was rejected — and it is a decision, not an oversight

MED-3 also says to make the notification listeners `ShouldQueue`. **That reverses an explicit Phase 10 design decision.** From this changelog, 2026-05-24:

> Notifications don't implement `ShouldQueue` — the `database` channel write is a cheap synchronous insert in the dispatching request/command. This avoids requiring a running queue worker for notifications to appear.

And `prodLog` makes an operational promise to whoever deploys this: *"Notifications are written synchronously — **no queue worker required** for them to appear."*

Production runs `QUEUE_CONNECTION=database`, and **no class in `app/` implements `ShouldQueue`** — the application has never queued anything. Flipping the listeners would route every notification onto a queue with no documented worker, and notifications would simply stop being delivered, silently, with no error anywhere.

That is a deployment decision (does this platform run a queue worker?), not a performance fix. The two acceptance criteria that don't depend on it — flat memory under a backlog, and no notification write while a row lock is held — are both met. **Raised with the user as a separate call.** Note also that the notification channel is `database` only, so the "synchronous notification I/O" this recommendation targets is a single cheap insert, not mail or SMS.

### Tests

9 new, TDD with red verified first.

**The lock test states the defect precisely rather than approximately.** It registers a listener on `VisitNoShow` that records `DB::transactionLevel()` at dispatch time and asserts it equals the `RefreshDatabase` baseline. Before the fix it read one level deeper — literally "this event fires inside a transaction" — and the red output was `Failed asserting that 2 is identical to 1`. Note the baseline is 1, not 0: `RefreshDatabase` wraps each test in its own transaction, so an assertion against 0 would have been permanently red for the wrong reason.

Chunking is asserted through the SQL the scan issues — a bounded `limit 200` with an `order by "id" asc` cursor, a shape an unbounded `->get()` cannot have. Measuring real memory movement would need thousands of factory rows per run and would still be noisy.

**One test-setup trap worth recording:** `Event::fake()` placed *before* the factories made the inserts die with `null value in column "uuid" violates not-null constraint`. Eloquent's own `creating`/`created` hooks ride the same dispatcher `Event::fake()` replaces, so the `HasUuid` trait never fired. The rule is fake *after* factory setup — and the tell is that it surfaces as a confusing database error rather than an obviously event-related one.

`indexDefinitionsFor()` moved from `SearchIndexTest` into `tests/Pest.php`; the remaining Wave 3 findings pin indexes the same way.

**644 passed (1745 assertions)**, Pint clean repo-wide.

---

## [2026-07-26] Wave 3 · #29 [HIGH-1] + #30 [HIGH-2] — listing query performance

**Commit:** `4fdbb4d`. **Scope:** 6 query sites, `MarketActivityResource`, 1 new migration, 2 new test files. **Closes the last two `sev:high` findings in the audit** and opens Wave 3.

### #29 — the N+1, and why the recommended fix was the wrong one

`MarketActivityResource::toArray()` reads `$this->currency` and `$this->country` on every item. None of the five list queries eager-loaded them, so each row lazily fired two extra queries. Measured before the fix — adding 6 listings to each endpoint:

| Endpoint | queries at 2 rows | at 8 rows |
|---|---|---|
| `GET /v1/listings` | 12 | 24 |
| `GET /v1/my-listings` | 12 | 22 |
| `GET /v1/visits` | 14 | 25 |
| `GET /v1/conversations` | 11 | 22 |
| `GET /v1/saved-listings` | 11 | 23 |

A 100-row page therefore cost ~200 avoidable round-trips on the busiest public endpoint in the application.

**The audit recommends gating `currency`/`country` behind `whenLoaded()` and adding them to each list query. The first half of that is wrong here, and acting on it would have shipped a regression.**

Two facts the finding did not account for:

1. **`market_activities.currency_id` and `.country_id` are both `NOT NULL`** (set in the `2026_04_27` migration, which backfills then flips them). Every listing has both. They are *guaranteed* fields, not optional embeds like `property`, `user` or `media` — which is precisely what `whenLoaded()` exists to express.
2. **The audit enumerates 5 of the 11 `MarketActivityResource` construction sites.** The other six are single-item responses — `show`, `store`, `update`, `publish`, `archive` — plus three nested embeds. Under `whenLoaded()` those five mutation responses would have **silently dropped `currency` and `country`** from their payloads, because nothing there eager-loads them.

Gating a guaranteed field on eager-loading discipline converts a performance bug into a contract bug: the failure mode changes from "slow" to "a documented field vanished, and no test noticed". That is strictly worse. So the fields stay unconditional, the six *query* sites gained the eager loads, and the resource's `loadMissing` is kept — now documented as a safety net rather than a loading strategy. It is a no-op on every collection path, and on the single-model responses it costs two queries for one row instead of two per row.

Note the `loadMissing` was never itself the bug. Removing it changes nothing: `$this->country->iso_code` lazy-loads on attribute access regardless. The bug was always the missing `with()`.

### #30 — why `country_id` had no index

The geo-fenced browse always runs `WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC`, and the fence applies to every guest and every non-admin.

**On PostgreSQL `foreignId()->constrained()` creates the foreign key but not an index** — unlike MySQL/InnoDB, where the engine indexes FK columns automatically. This is a recurring trap in this schema (MED-1 `conversation_participants.user_id` is the same defect) and worth internalising: on PG, an FK is not an index.

None of the existing indexes served the path either. Single-column `status` is barely selective (most rows are active) and the `(property_id, status, type)` composite leads with the wrong column. New migration adds `(country_id, status, created_at)`.

**Column order is load-bearing** and is documented in the migration: `country_id` leads because it is the equality predicate present on every request; `status` follows as the second equality; `created_at` trails so the default ordering is satisfied by the index rather than a sort node. `created_at` is indexed ASC despite the `DESC` sort — a btree scans backwards for free, so a second DESC index would be redundant.

### Tests — asserting the shape of a cost, not a number

9 new tests, TDD with red verified first.

The N+1 tests assert that **query count does not change as rows are added**, rather than pinning an absolute count. An absolute number would break on every unrelated eager-load edit while proving nothing about scaling — the property under test is the derivative, not the value.

**A test-isolation bug found while going green, worth remembering.** After the fix, three endpoints reported *fewer* queries with *more* rows (10→8, 12→11, 9→8) — impossible if the test measured what it claimed. Cause: `$this->actingAs($agent)` passes the *same in-memory User instance* to both requests. The first request's auth middleware calls `hasRole()` and loads `profile`, Eloquent memoizes those relations onto that instance, and the second request skips them. The comparison was measuring model warm-up, not row count. Each measured request now acts as `$user->fresh()`, which is also what production does — every request rehydrates the user from the database.

Worth noting the fix was proven independently of that: the public-browse and saved-listings tests went red→green with **no test change at all**, and the magnitudes (+10 to +12 queries for 6 rows) were an order of magnitude beyond the ±2 warm-up artifact.

For #30, the index tests assert the index definition (pinning **column order**, the thing a future edit could silently break) and use `SET LOCAL enable_seqscan = off` before an `EXPLAIN` to prove the planner *can* serve the predicate and ordering from the index without a sort node. A plain "must not Seq Scan" assertion would have been meaningless — the planner correctly prefers a sequential scan on a near-empty test table, so such a test would either fail honestly or require thousands of seeded rows per run.

**635 passed (1730 assertions)**, Pint clean repo-wide.

---

## [2026-07-26] Wave 2 · #26 [SEC-14] + #27 [SEC-15] + #28 [SEC-16] — config hardening

**Commit:** `50268ee`. **Scope:** `config/cors.php`, `config/sanctum.php`, both auth services' token mint, `VerifyProductionSafety`, `.env.example`, 3 new test files. Closes the last three config-only findings in Wave 2; **#25 remains, blocked on a product decision.**

All three are `sev:info` hardening — none was exploitable as shipped. They are grouped because each one closes a gap that only opens on a *future* mistake: a token leaked into a log, a frontend that trusts a permissive preflight, an `.env.example` copied onto a server.

### #26 — the useful half of the finding, and the half that would have been theatre

The audit asks for two things. Only one of them does anything today.

**Token prefix (shipped).** Sanctum can stamp a prefix on every issued token so secret scanners recognise one in a public repo or a log dump. It was configured as `env('SANCTUM_TOKEN_PREFIX', '')` — i.e. off unless someone remembers a variable. The default is now `drymh_` in `config/sanctum.php`, so it applies everywhere without deploy-time ceremony. **A hardening measure that depends on someone setting an env var is a hardening measure that will be missing in production.**

Backward compatible, and worth knowing *why*: `generateTokenString()` prepends the prefix and `createToken` stores `hash('sha256', $plainTextToken)` — the prefix is inside the hash. `findToken()` splits the wire format on `|` and re-hashes whatever it receives. Mint and lookup therefore always agree, and tokens issued under the old empty prefix keep authenticating. Verified in vendor source before changing it, because guessing wrong here breaks every authenticated request in the application.

**Ability scoping (deliberately not shipped).** Tokens are minted with wildcard abilities. Narrowing them was considered and rejected for now: **there is no `tokenCan` or `abilities:` middleware anywhere in `app/` or `routes/`**, so a scoped ability would be an unenforced string in a database column. It would look like a control and behave like a comment. The audit's own acceptance criteria says the same — "N/A for first-party flow; tracked as hardening."

What shipped instead is the wildcard made *explicit* at both mint sites, with the reasoning recorded at `AuthService::issueToken`: these are first-party SPA tokens, the client legitimately needs the full capability set, and authorization is enforced by policies and middleware. The day a restricted or integration token exists, narrow the list **and** gate the routes — one without the other is not a fix.

### #27 — what a wildcard CORS config actually does

`allowed_methods` and `allowed_headers` were `['*']` with `supports_credentials => true`.

The behaviour that matters is not what the config says but what `php-cors` emits. **Given a wildcard it does not send a `*` — it reflects back whatever the browser asked for.** Request `TRACE` and the preflight answers `Access-Control-Allow-Methods: TRACE`; request `X-Anything` and it is echoed as allowed. Bounded lists are now returned verbatim instead, so an unsupported verb or header is simply absent from the response and the browser blocks the call.

Methods are the six verbs in `routes/api.php`. Headers are `Accept, Authorization, Content-Type, X-Requested-With, X-XSRF-TOKEN` — `Authorization` carries the bearer token and `application/json` is not a CORS-safelisted `Content-Type`, so omitting either would break every authenticated cross-origin request. **Consequence for the frontend: a new custom request header must be added here too, or the browser rejects it at preflight with a message that does not obviously point back to this file.**

`allowed_origins` previously hardcoded `localhost:3000` and `localhost:3001` alongside `FRONTEND_URL`. Now built from `CORS_ALLOWED_ORIGINS` (comma-separated, falling back to `FRONTEND_URL`), so developer origins cannot ride into production. `supports_credentials` stays `true`: `sanctum/csrf-cookie` is in `paths` and needs it, and the dangerous pattern is credentials plus a *reflected arbitrary* origin — impossible here, since the list is explicit with no `allowed_origins_patterns`.

### #28 — most of this finding was already fixed

The recommendation is a deploy assertion for `APP_DEBUG=false` and a non-default Reverb secret. **`app:verify-production-safety` has asserted `APP_DEBUG` since it was written** — so the correct move was extending that command, not adding a boot-time guard that would duplicate an invariant already enforced.

Two checks added:

- **Reverb secret** — fails on empty or the literal `.env.example` value. This secret signs broadcast auth responses; deployed verbatim it is a publicly-known signing key.
- **CORS origins** — fails on `*` or any loopback origin (`localhost`, `127.0.0.1`, `::1`, `*.localhost`), which is what makes #27's env-driven allow-list *enforced* rather than merely documented.

`.env.example` keeps `APP_DEBUG=true`, which is correct for local and what the audit recommends. It gains a header saying it is a development template, not a production starting point, and naming the command that checks.

### Tests — 16 new, and two that had to be thrown away

TDD throughout, red verified before any production code: 11 genuinely failing, 3 preservation guards, 2 rewritten.

**The two rewritten ones are the lesson.** The obvious assertion for #27 is "the preflight response does not contain `*`". Both wildcard tests written that way **passed against the unfixed config** — because `php-cors` reflects rather than emitting a star, so no response ever contains one. They could not have failed for any change to the code. Rewritten to assert the real property: request `TRACE`, assert it is *not* in `Access-Control-Allow-Methods`; request `x-smuggled-header`, assert it is not echoed. Both then failed correctly. Same trap as the `Hash::check` assertion in #23 two days earlier — an assertion that is green over a live bug is worse than no test, because it stops the next reader looking.

One more that failed for a useful reason: the preservation test pinned `http://localhost:3000` as the allowed origin and broke once origins became env-driven, since this machine's `.env` sets `FRONTEND_URL=https://drim-home.test`. It would have passed in CI (where `.env` comes from `.env.example`) and failed on every developer machine. The test now pins `cors.allowed_origins` in a `beforeEach` instead of inheriting ambient environment.

That fix surfaced a `php-cors` behaviour worth recording: **with exactly one allowed origin it echoes that origin unconditionally, without comparing it to the request's `Origin`**, leaving enforcement to the browser. Spec-correct, but it means a single-origin allow-list cannot demonstrate a refusal in a test — hence two origins in the fixture.

**626 passed (1698 assertions)**, Pint clean repo-wide.

---

## [2026-07-24] Wave 2 · #23 [SEC-9] + #24 [SEC-12] — login timing leak + brute-force budget

**Commit:** `c381e57`. **Scope:** `AuthService::login`, two new named limiters, auth route split, 1 new test file. Closes two findings on the same code path.

### #23 — why the timing leak existed

```php
$user = User::where('email', $email)->first();
if (! $user || ! Hash::check($password, $user->password ?? '')) { … }
```

`||` short-circuits. When the email didn't exist, `! $user` was already true and the deliberately-slow bcrypt compare **never ran** — so unregistered addresses answered measurably faster than real ones. Same JSON body, same status; only the clock differed. That's enough to enumerate which emails hold accounts.

Two subtleties the naive fix misses:

1. **`?? ''` is not a fix.** `password_verify()` rejects an empty or malformed hash immediately without doing any work, so comparing against `''` is just as fast as skipping. The fallback has to be a *real* digest.
2. **Social-only accounts leaked the same way.** `User.password` is `string|null`, and those rows hit the same `?? ''` path. The fallback covers them.

The fix reads the comparison target into a variable *before* the boolean test, so `Hash::check` always runs against a real cost-12 digest.

### Why the placeholder digest is a constant, not `Hash::make()`

The work factor is baked into a bcrypt string, and `password_verify` reads cost from the hash rather than from config. A constant therefore costs the same everywhere, while `BCRYPT_ROUNDS` differs by environment (**12** in `.env.example`, **4** in `phpunit.xml` for speed). Generating it at runtime would make the placeholder path cheaper than the real path in any environment whose rounds are lower than the stored users' — re-opening a smaller version of the same leak. The constant's docblock says to regenerate it if 12 ever moves.

### #24 — the three-layer budget

The auth group shared one `throttle:10,1` keyed by IP. ~600/hr permitted slow credential stuffing, and distributed sources bypassed it entirely.

| Layer | Limit | Catches |
|---|---|---|
| `login` — per (email + IP) | 5/min | ordinary brute force; no human makes 5 attempts a minute on one account from one device |
| `login` — per IP | 20/min | spraying *many* accounts from one source, which the first layer misses (each email gets its own bucket) |
| per-account counter (in `AuthService`) | 10 failures / 15 min | distributed attack on **one** account — the only layer that sees it, since every such request lands in a different per-IP bucket |
| `register` | 5/min per IP | bulk signup, on its own budget so tightening login doesn't constrain it |

Numbers confirmed with the user.

### Load-bearing decision — the per-account layer is a real tradeoff

Counting failures per email is the *only* way to see a distributed attack on a single account. It also means an attacker can burn a targeted account's budget with wrong passwords and slow that user for up to 15 minutes.

Chosen deliberately, with the user, and softened three ways: **only failures count** (a success calls `RateLimiter::clear`, so a legitimate user never spends their own budget); it's a **backoff not a lockout** (429 carrying the seconds remaining, via `auth.throttle`); and **10 failures is far above** realistic human error. The alternative — omitting the layer — leaves exactly the gap the finding names.

### Tests

TDD, red verified first. 9 tests in `tests/Feature/Security/LoginHardeningTest.php`.

Worth noting how the hash tests are written: an initial version asserted only that `Hash::check` *was called*, and it **passed before the fix** — because for an existing user `Hash::check` always ran, just with `''`. Strengthened to assert the compare receives a real bcrypt digest (`str_starts_with($hash, '$2y$')`), which made it genuinely red. Asserting the call alone would have been a test that proved nothing.

**610 passed (1661 assertions)**, Pint clean repo-wide.

---

## [2026-07-24] Wave 2 · #22 [SEC-11] — `Profile.status` + `country_id` were mass-assignable

**Commit:** `c9e1bac`. **Scope:** `Profile` model attribute, 3 service writers, 1 new test file, 6 fixture updates.

### Why this existed as a problem

`profiles.status` drives suspension (`EnsureActiveAccount` / `User::isSuspended`) and `country_id` drives the listing geo-fence. Both sat in the `#[Fillable]` attribute, shielded only by `UpdateProfileRequest` omitting them from its rules. Not exploitable through the profile endpoint as written — but there was **no model-level guard**, so any future path filling a Profile with less-filtered data (`update($request->all())`, a bulk importer, an admin form reusing the model) would let a user self-lift a suspension or move themselves between country scopes.

### The part the finding understated

Two docblocks already asserted the guard existed:

| Location | Claim |
|---|---|
| `ProfileService::update` | "status, country, and referral_code are intentionally excluded from the Fillable set" |
| `UpdateProfileRequest` | "status, country_id and referral_code are deliberately absent" |

The attribute listed **both**. Only `referral_code` was genuinely excluded. So the intent had been written down and never implemented, and the comments actively misled anyone auditing the model — the failure mode where documentation makes a gap *harder* to spot than silence would. Both statements are now true.

### What shipped

Removed `status` and `country_id` from `#[Fillable]`, and made the four legitimate writers force-write explicitly:

- `UserModerationService::suspend` / `reactivate` → `forceFill([...])->save()`
- `AuthService::register` and `SocialAuthService` → `forceCreate([...])`

Every value at those sites is server-derived and never request-shaped, so an explicit unguarded write is the honest expression of intent. Model factories needed no change — Laravel runs them inside `Model::unguarded()`.

### Tests

TDD, red verified first: *"Failed asserting that `ProfileStatus` SUSPENDED is null"* proved `status` was mass-assignable. New `tests/Feature/Security/MassAssignmentTest.php`, 6 tests — three asserting the guard at model level (independent of any form request), one end-to-end via `PATCH /profile`, two regression-guarding the moderation and registration writers.

Six existing fixtures across three admin test files used `profile->update(['status' => …])` as *setup*; they now use the same `forceFill` path. Their assertions are untouched — only the privileged-write mechanism changed.

**601 passed (1623 assertions)**, Pint clean repo-wide.

---

## [2026-07-24] Wave 2 · #20 [SEC-10] + #21 [QUAL-15] — typing broadcast had no participation check

**Commit:** `bb849e6`. **Scope:** `ConversationController::typing` → new `ChatService::broadcastTyping`. Closes two issues — the same defect filed from both the security and quality passes.

### Why this existed as a problem

`typing()` fired `TypingStarted`/`TypingStopped` directly, with no participation check, while `show`/`markRead`/`listMessages` all route through `ChatService::ensureParticipant`. A non-participant could therefore spoof a typing indicator at real participants and confirm that a given conversation UUID existed.

Rated **low** by the audit for good reason: no data is disclosed, and `routes/channels.php` still gates who actually *receives* the broadcast. The leak is an existence oracle plus a nuisance write.

### Load-bearing decision — the audit's literal fix wasn't reachable

Both issues recommend "call `ChatService::ensureParticipant()` at the top of `typing()`". That method is **private**, and the 2026-05 audit deliberately tightened exactly this kind of encapsulation (the D3 item). Widening it to public to satisfy one caller would undo that work.

The real defect underneath is architectural: `typing()` reached *around* the service to fire events itself, while every sibling action delegates. So the broadcast moved into `ChatService::broadcastTyping(Conversation, User, bool)`, which calls `ensureParticipant` first. That closes the authorization hole and the inconsistency in one move — no visibility change, no route change, no response-shape change. The controller's now-unused `TypingStarted`/`TypingStopped` imports went with it.

### Tests

TDD, red verified first — all three non-participant cases returned **200** before the fix. Five tests in `tests/Feature/Chat/ChatBroadcastTest.php` (which previously had no typing coverage at all):

- participant dispatches `TypingStarted`
- participant dispatches `TypingStopped` when `started=false`
- non-participant is refused and **neither** event is dispatched
- non-participant cannot spoof `typing-stopped` either (the `started=false` arm needs its own guard proof)
- a participant who left — soft-deleted row — is refused, pinning `ensureParticipant`'s `whereNull('deleted_at')`

**595 passed (1611 assertions)**, Pint clean repo-wide.

---

## [2026-07-24] Wave 2 · #19 [QUAL-1] — IDOR in `createConversation`

**Commit:** `818d571`. **Scope:** `ChatService::createConversation` + `ConversationTest`. Closes the only `sev:high` **security** finding open from the 2026-07 audit.

### Why this existed as a problem

`createConversation`'s `visit_id` branch ran its duplicate-conversation short-circuit **before** the "are you a party to this visit?" guard:

```php
$existing = Conversation::where('visit_id', $visit->id)->first();
if ($existing) {
    return $existing->load(['participants.user', 'latestMessage']); // ← returned first
}
if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) { … }  // ← checked second
```

So when a conversation already existed for a visit, any authenticated user holding that visit UUID received the conversation **with both parties' user objects and the newest message body** eager-loaded. `POST /conversations` has no policy, so the service was the only gate.

The leak was bounded — follow-on message reads are still blocked by `ensureParticipant`, so what escaped was the conversation envelope, not the thread. But it was a real IDOR, and the `market_activity_id` branch was never affected because its existence check is already scoped by participation. That asymmetry is what made the bug visible to the audit.

### What shipped

The party check moved above the short-circuit. Only the renter or agent now reach the lookup. One-line reorder; no signature, contract or response-shape change.

### Load-bearing decision — half the audit recommendation was deliberately skipped

The audit recommended *two* changes: reorder **and** scope the visit lookup with `whereHas('participants', user_id = $user->id)` to mirror the listing branch. Only the reorder shipped.

Once the party check runs first, the only callers reaching the lookup are the renter and agent — exactly the people entitled to the conversation — so the scoping buys no security. It would, however, introduce a failure mode: `ConversationParticipant` uses `SoftDeletes`, so a party whose participant row had been trashed would get `$existing = null`, fall through to `create`, trip the Wave-1 `conversations_visit_unique` index, and receive their result via the `UniqueConstraintViolationException` catch block. Routing a normal read path through an exception is worse than the redundancy is worth.

### Tests

TDD, red verified first — before the fix the outsider received **201 with the full envelope**, not a 403. Three tests in `tests/Feature/Chat/ConversationTest.php`:

- a non-party is refused an existing visit conversation (the IDOR itself)
- a non-party is refused before any conversation exists (previously-correct path, pinned)
- the other party still receives the existing conversation and no second row is created (guards the reorder)

**590 passed (1600 assertions)**, Pint clean repo-wide.

---

## [2026-07-24] Merge train unblocked + CI trigger hardening

**Commits:** merges `b982189` (#62), `0f5b72f` (#63), `c1ced5b` (#64); this entry on `chore/ci-hardening`. **Scope:** CI workflow triggers + action versions; no application logic changed.

### Why this existed as a problem

Three finished PRs (#62 audit docs, #63 Wave 0, #64 Wave 1) had been sitting open for ~2 months with **zero CI runs between 2026-05-25 and 2026-07-24**. Root cause: all three were opened against `feature/profile-update` as their base, but `.github/workflows/tests.yml` triggered on `pull_request: branches: [main]`.

The failure mode is unusually quiet — a base-branch filter that doesn't match produces **no check runs at all**: no red X, no "pending", just an empty `statusCheckRollup`. Nothing on the PR page indicates verification was skipped, so "Waves 0 and 1 are done and green" was true locally and entirely unverified in CI.

Compounding it: `feature/profile-update` had already been merged to `main` via PR #1 back on 2026-05-25, then kept collecting 4 doc commits that never returned to `main`. So the whole stack was built on a merged, diverged branch. Wave 0 and Wave 1 were also **siblings, not stacked** — Wave 1 had never been tested against Wave 0's upgraded dependency tree.

### What shipped

**Untangling (no history rewrite).** A rebase was considered and rejected: `git merge-tree --write-tree` proved all three branches merged into `main` cleanly, so retarget-and-merge reached the same end state without rewriting 6 commit SHAs or force-pushing. Merging #62 first put the shared base into `main`, which collapsed #63 and #64 to exactly one unique commit each.

Ordering mattered: because GitHub Actions checks out `refs/pull/N/merge` (the *result* of merging head into base), landing Wave 0 first meant CI on #64 exercised Wave 1 against the upgraded dependencies — closing the untested-combination gap for free.

Retargeting alone did not wake CI. `on: pull_request:` with no `types:` key defaults to `[opened, synchronize, reopened]`, and changing a base fires `edited`, which isn't in that set. `gh pr close && gh pr reopen` triggered runs without an empty commit.

**Workflow hardening** (`.github/workflows/tests.yml`):

- Dropped the `branches: [main]` filter from `pull_request` so **every** PR gets CI regardless of base. This is the actual fix — no PR can silently skip verification again.
- `actions/checkout@v4` → `@v7` and `ramsey/composer-install@v3` → `@v4`. Both were pinned to Node 20, which GitHub force-migrated to Node 24 on 2026-06-02 — every run since had been emitting deprecation annotations. `composer-install@v4` is the fix for the transitive `actions/cache` half of that annotation (v4.0.0 bumps it to cache v5). Verified: the annotation is present on the last `main` run and absent on this branch's.

### Tried and reverted — `edited` re-trigger

An `edited` trigger was added so that retargeting a PR would re-verify it, then removed after testing on PR #65 exposed two problems:

1. `edited` also fires on title/body edits, so it needs a job-level `if` to avoid burning a full run on every description tweak. That guard works — both jobs skip, no compute — **but a skipped job still publishes a check run under the same name**, and GitHub shows the latest check run per name. The skipped `tests`/`lint` overwrote the real green ones, so the PR displayed "skipping" for checks that had genuinely passed. Strictly worse than the problem it solved.
2. Concurrency is evaluated at the *run* level, before the job-level `if`. Sharing `ci-${{ github.ref }}` with `cancel-in-progress: true` meant a mid-run title edit cancelled the real verification. Isolating the group fixed that specific interaction, but problem 1 is unfixable at the job level, so both changes were dropped.

**Residual gap, accepted and documented in the workflow:** retargeting a PR leaves checks describing the old merge result. After a base change, push a commit or `gh pr close <N> && gh pr reopen <N>`. Since no PR can now skip CI at open time, this is a much narrower window than the one that caused the incident.

### Result

- All three PRs merged; **zero open PRs**; `main` green at `c1ced5b` with **587 passed / 1591 assertions**, lint clean.
- Four fully-merged branches deleted from the remote, including the `feature/profile-update` trap.
- Local `main` was also found stale at `784b10d` with **no upstream tracking** — reset to track `origin/main`.

### Process lesson carried forward

Never trust "tests green" on a PR without confirming `gh pr checks <N>` actually reports something, and confirm `baseRefName` is `main` when opening a PR. Recorded in memory `[[project_ci_pr_base_trap]]`.

---

## [2026-07-07] Wave 1 — concurrency / data-integrity backstops (audit #10–#18)

**Commit:** `b335c38` (PR #64, merged `c1ced5b` on 2026-07-24). **Scope:** 7 service classes + 1 migration + 1 test file.

### Why this existed as a problem

The 2026-07 audit's second-ranked risk was a **recurring check-then-act pattern**: nine separate places read a row, decided an action was legal, then wrote — with no lock and no database constraint in between. Under concurrent requests each of those windows is exploitable, and several are economic: QUAL-2 duplicate grant issuance, QUAL-4 two accounts KYC-verifying on one identity, QUAL-5 a `DISPUTED → COMPLETED` TOCTOU, QUAL-6 a last-admin race that could strip every admin, QUAL-3 booking double-submit.

### What shipped

One migration (`2026_07_07_120000_add_wave1_concurrency_constraints.php`) adding **7 PostgreSQL partial unique indexes** — grants ×3, KYC, booking, media, conversation — as the database-level backstop, plus race-safe service code above them: transactional issuance with catch-unique-violation, a post-lock status re-check in `confirm()` blocking `DISPUTED → COMPLETED`, an admin-set lock in `stripRole`, and a renter-row lock in `book()`.

Key design decision: the referral grant indexes are **role-scoped** (`inviter_id` vs `referred_user_id`) because a naïve `(user_id, campaign_id)` unique would break inviters who legitimately refer multiple people.

### Tests

10 new regression tests in `tests/Feature/Concurrency/Wave1ConstraintsTest.php`. **587 total, all green** (verified in CI 2026-07-24), Pint clean. All 9 issues closed; epic #61 at 17/59.

### ⚠️ Maintenance coupling

The partial indexes embed enum **string values** in raw SQL and Postgres knows nothing about the PHP enums. Most fragile: `visits_renter_listing_active_unique` on `(renter_id, market_activity_id) WHERE status NOT IN ('cancelled','completed','expired')`, which mirrors `VisitService::assertBookable`. **A new terminal `VisitStatus` must be added to both the index (new migration) and `assertBookable`'s `whereNotIn`**, or renters get wrongly blocked from re-booking. Same coupling for `user_grants` (`source <> 'referral'`) and `identity_verifications` (`status = 'approved'`). See memory `[[project_visits_active_index_invariant]]`.

---

## [2026-07-07] Wave 0 — dependency refresh (audit #2–#9)

**Commit:** `ffab170` (PR #63, merged `0f5b72f` on 2026-07-24). **Scope:** `composer.json` + `composer.lock` only.

### Why this existed as a problem

The audit's top-ranked risk: `composer audit` reported **24 advisories across 12 packages**, including a `dedoc/scramble` RCE (`CVE-2026-44262`, installed 0.13.17) and a pre-auth Laravel CRLF issue (`CVE-2026-48019`, framework 13.3.0). Two dependencies were also pinned with wildcard `*` constraints, so the installed versions weren't reproducible.

### What shipped

One batched `composer update` — framework 13.3 → 13.19, symfony 8.0 → 8.1, plus guzzle/psr7, phpseclib and scramble — and the two `*` constraints pinned.

### Result

**`composer audit`: 24 advisories → 0.** 577 tests green, no application code touched.

### Friction worth remembering

`composer install` repeatedly hit Windows Defender / Search-Indexer file locks on `vendor/`. Recovered by retrying until it converged; the permanent fix is a Defender exclusion for `D:\laragon` (needs an elevated shell). See memory `[[project_windows_composer_lock]]`.

---

## [2026-05-25] CI green — fix first PR #1 run (env boot + repo-wide Pint)

**Commits:** `4c47c1c` (env), `0fae21b` (Pint). **Scope:** make the new CI workflow actually pass on PR #1; no application logic changed.

### Why this existed as a problem

The first two CI runs on PR #1 failed *both* jobs at `composer install`. The `post-autoload-dump` hook runs `php artisan package:discover`, which boots the full app. CI copies `.env` and runs `key:generate` in a *later* step, so at install time `APP_ENV` defaulted to `production` and the fail-fast guards in `AppServiceProvider` (`VERIFICATION_HASH_PEPPER`, then `MAXMIND_LICENSE_KEY`) threw `RuntimeException`. Local never saw this — the dev `.env` has `APP_ENV=local` + the pepper.

A second, independent issue surfaced once install succeeded: CI runs `vendor/bin/pint --test` over the **whole repo**, but the project workflow only ever ran `pint --dirty` on changed files. Six older files had never been formatted to current rules.

### What shipped

- **`4c47c1c`** — workflow-level `env: APP_ENV: testing` in `.github/workflows/tests.yml`. Both pepper and GeoIP guards early-return for `local`/`testing`, so `package:discover` boots cleanly during install. Semantically correct (CI *is* a test env) and the minimal diff; doesn't collide with the tests job's existing `env:` block or phpunit.xml.
- **`0fae21b`** — full `vendor/bin/pint` pass over the 6 non-conforming files: `app/Http/Traits/UtcDateFormatter.php`, two `2026_04_04_*` migrations, `routes/web.php`, `tests/Feature/Models/RoleTest.php`, `tests/Feature/Models/UserRoleRelationshipTest.php`. Mechanical only — arrow-fn spacing, phpdoc trims, quote/brace style, import ordering, one dropped unused import.

### Result

Both checks green on PR #1: **lint 24s, tests 2m49s** (run `26411508680`). Full suite still 577 green in CI.

### Follow-up noted (not actioned)

GitHub annotation: `actions/checkout@v4` + `actions/cache` run on Node 20, force-migrating to Node 24 on 2026-06-02. Bump action majors before then.

---

## [2026-05-25] Post-audit #4 — Rate limiting (closes the backend audit)

**Scope:** Fourth and final remediation item from the backend audit (see [[project-backend-audit-2026-05]]). Adds throttling beyond the lone `/auth` limiter. **The post-completion audit queue is now fully closed.**

### Why this existed as a problem

Only the `/auth` group was throttled (`throttle:10,1`). Every authenticated route and the public CinetPay webhook were unthrottled — a single token (or IP) could hammer the API, spam identity-verification submissions, or flood the webhook.

### What shipped

Three named limiters in `AppServiceProvider::configureRateLimiting()`, applied in `routes/api.php` (limits chosen with the user):

- **`api` — 60/min**, keyed per user (falls back to IP). Baseline on the whole `auth:sanctum` group.
- **`sensitive` — 5/min** per user. Layered on top of the baseline for the two deliberate, low-frequency writes: `POST /verification` and `POST /reports`.
- **`webhook` — 60/min** per IP. On the public `POST /payments/webhook` — high enough for legitimate gateway retries, low enough to blunt flooding. Signature verification still runs inside the handler.

### Load-bearing decisions

- **Baseline keyed per user, not per IP.** Authenticated traffic is attributable to a token/user; per-user keying avoids punishing many legitimate users behind one NAT. The `?? $request->ip()` fallback only guards the rare null-user edge so the key is never empty.
- **`sensitive` stacks on `api`.** Both must pass; the tighter 5/min governs verification/report spam while the 60/min still bounds everything else.
- **Public browse/reference GETs left unthrottled for now.** Read-only and idempotent; the audit prioritised the webhook (triggers writes) and the sensitive POSTs. Easy to add later with its own number if scraping shows up.
- **Test isolation fix:** the global `beforeEach` in `tests/Pest.php` now `Cache::flush()`es instead of forgetting only the settings key. With the `array` cache store persisting across in-process tests and `RefreshDatabase` resetting user ids to 1,2,3… each test, limiter counters keyed by user id would otherwise accumulate across tests and trip spurious 429s. Flushing also subsumes the old platform-settings-cache reset.

### Files

- EDITED: `app/Providers/AppServiceProvider.php` (+`configureRateLimiting`), `routes/api.php` (4 middleware attachments), `tests/Pest.php` (cache flush).
- NEW: `tests/Feature/Security/RateLimitTest.php`.

### Tests

3 new: `sensitive` returns 429 on the 6th report in a minute; the authed baseline and the webhook each stamp `X-RateLimit-Limit: 60`. **577 total, all green.**

---

## [2026-05-25] Post-audit #3 — PII chat-only fix (slim PublicUserResource for all cross-user embeds)

**Scope:** Third remediation item from the backend audit (see [[project-backend-audit-2026-05]]). Stops contact PII (email, phone, verification timestamps, social provider) from leaking in any payload one user receives about another, or on any public route.

### Why this existed as a problem

`UserResource` exposed `email`/`phone`/`phone_code`/`email_verified_at`/`phone_verified_at`/`social_provider`, and it was embedded in **10** other resources — including ones served on **public** routes (listing browse/show, agent reviews, trust scores) and **cross-user** routes (visits, chat messages, conversation participants). A public listing leaked the agent's contact **twice** (via `listing.user` *and* `listing.property.owner`). This directly undercuts the platform's model: contact is meant to be exchanged in-app via chat, never published.

### What shipped

- **`App\Http\Resources\V1\PublicUserResource`** — the slim cross-user/public shape: `id`, `first_name`, `last_name`, `roles`, embedded `profile` (which already excludes business contact), `created_at`. No email/phone/verification/social fields.
- **`UserResource` now spreads `PublicUserResource` + appends** the six PII fields. The profile/roles block is defined once → the two shapes can't drift.
- All **10** embedding resources switched from `UserResource` to `PublicUserResource`: `Visit` (renter/agent + the agent-facing trust-signal merge), `MarketActivity` (user), `Property` (owner), `Review` (reviewer/agent), `TrustScore` (user), `Message` (sender), `ConversationParticipant` (user), `Report` (reporter/reviewer), `IdentityVerification` (user/reviewer), `AdminAuditLog` (admin actor).

### Load-bearing decisions

- **Slim everywhere embedded; full only on the dedicated self/admin views.** Full `UserResource` (with PII) is kept *only* on the self endpoints — `AuthController` register/login/me, `SocialAuthController` callback, and the `/api/user` route. The admin detail view stays on `AdminUserResource` (already contact-bearing by design).
- **Admin embeds slimmed too.** `AdminAuditLogResource.admin` and `ReportResource.reporter`/`reviewer` are admin-only, but they're *references* (who acted), not contact views — slimming them costs nothing and keeps "PII appears in exactly two places" true.
- **The agent-facing renter trust shape is unchanged apart from the base.** `VisitResource::renterWithTrustSignals` merges `PublicUserResource` + `trust_score`/`completed_visits_count`/`no_show_count`/`identity_verified` — agents still get every signal they need to vet a visit request, minus the renter's phone/email.
- **Embedded `profile` was already clean.** The profile sub-object in the user shape never included `business_phone`/`business_name` (those live only in the self `ProfileResource`), so no profile-level change was needed.

### Files

- NEW: `app/Http/Resources/V1/PublicUserResource.php`, `tests/Feature/Security/PiiExposureTest.php`.
- EDITED: `UserResource` (reuse slim + PII) and the 10 embedding resources.

### Tests

5 new regression tests pinning the contract: public listing, visit (both directions, incl. the agent's trust-enriched renter view), public agent reviews, chat messages — all assert `email`/`phone` are absent; plus one asserting the self endpoint **still** returns own contact. No existing test asserted embedded-user contact (the leak was untested), so nothing else changed. **574 total, all green.**

---

## [2026-05-25] Post-audit #2 — Auth & error standardization (403 via policies, 422 via BusinessRuleException)

**Scope:** Second remediation item from the backend audit (see [[project-backend-audit-2026-05]]). Replaces the ~45 bare `RuntimeException` throws that surfaced as HTTP 500 with two precise outcomes — **403** for "you can't touch this resource" and **422** for "valid resource, invalid action" — and moves authorization to Laravel policies. Folds in the D3 encapsulation fix.

### Why this existed as a problem

The audit found 30 tests asserting `500` for what are really client errors. Domain-rule violations (booking an inactive listing, double-confirming a visit, reviewing an incomplete visit) and authorization failures (cancelling someone else's visit, editing another user's message) all bubbled up as uncaught `RuntimeException` → 500. A 500 tells a client "server broke, retry later" when the correct signal is "fix your request" (422) or "you're not allowed" (403). Authorization was also duplicated: some controllers had inline `return 403` blocks **and** services re-checked the same ownership.

### What shipped

- **`App\Exceptions\BusinessRuleException`** (renderable 422 + machine code, follows the existing `Auth`/`Payment`/`Admin` exception pattern) — for state/domain-rule violations. Every throw carries a `code` (e.g. `VISIT_NOT_CANCELLABLE`, `DOCUMENT_ALREADY_USED`, `CANNOT_REPORT_SELF`) so the frontend can map a precise message.
- **`App\Exceptions\Auth\InvalidOAuthStateException`** (renderable 403, code `INVALID_OAUTH_STATE`) — `OAuthStateService::consume()` now throws this for all five untrusted-input failures (malformed / signature mismatch / bad payload / expired / replayed) instead of a 500.
- **6 policies** (`Property`, `MarketActivity`, `Media`, `Visit`, `SearchPreference`, `Review`) + a `Message` policy, all auto-discovered. The base `Controller` now uses `AuthorizesRequests`. The 15 inline `return 403` blocks across 6 controllers became `$this->authorize(...)` calls.
- **Service-level 403 without a clean route-bound model** (participant checks resolved inside the service) throw Laravel's `AuthorizationException`: `ChatService::ensureParticipant`, createConversation "not a party to visit", `ReviewService` "not the renter" / "not verified".

### Load-bearing decisions

- **403 = authorization, 422 = business rule.** A resource you may touch but an action that's invalid *right now* (state machine, "already reviewed", "own listing") is 422; "this isn't yours" is 403. Applied per-throw, not per-service.
- **No double-checking.** Where a policy now guards authorization, the duplicate service check was *removed* (not left as defense-in-depth) — per the audit decision. This let `VisitService::cancel()`/`dispute()` and `ChatService::editMessage()` drop their now-unused `User` params; callers updated.
- **Genuine 500s stay 500.** Server/config/seed faults are not client errors and keep throwing `RuntimeException`: `VERIFICATION_HASH_PEPPER` empty, `ReportService` unsupported reportable type, `PaymentService` gateway-not-implemented, `SocialAuth`/`CountryInference` "CM not seeded", and the `SubscriptionService` webhook invariants. The `VERIFICATION_HASH_PEPPER`-empty test still asserts 500 on purpose.
- **D3 encapsulation (rode along):** `PaymentService::verifyTransaction` and `GrantService::issueForCampaign` are now `private` — confirmed only internal callers, no tests touch them.

### Files

- NEW: `app/Exceptions/BusinessRuleException.php`, `app/Exceptions/Auth/InvalidOAuthStateException.php`, `app/Policies/{Property,MarketActivity,Media,Visit,SearchPreference,Review,Message}Policy.php`.
- EDITED: base `Controller` (+`AuthorizesRequests`); 6 controllers (inline 403 → `authorize()`); services `Visit`, `VisitDispute`, `Verification`, `Review`, `Report`, `Chat`, `OAuthState`, `Payment`, `Grant`.

### Tests

The 30 `assertStatus(500)`/`assertInternalServerError()` across 9 files were rewritten to `assertForbidden()` (403) or `assertUnprocessable()` + `assertJsonPath('code', …)` (422); the `OAuthStateServiceTest` unit expectations switched to `InvalidOAuthStateException`. No new tests added; the contract assertions moved. **569 total, all green.**

---

## [2026-05-25] Post-audit #1 — Profile update feature (closes the ProfileCompleted gap)

**Scope:** First remediation item from the backend audit (see [[project-backend-audit-2026-05]]). Adds self-service profile management and gives the never-fired `App\Events\Grants\ProfileCompleted` event its dispatch site.

### Why this existed as a gap

The audit found that a `Profile` was created **only** at registration (`AuthService::register`, `SocialAuthService`) — there was no controller, route, or service to update any profile field, despite `username`/`bio`/`avatar_url`/`agency_name`/`zone_coverage`/`years_experience`/`active_name`/`business_*`/`tz` all being fillable. As a side effect, `ProfileCompleted` and its two auto-discovered listeners (`IssueGrantOnProfileCompleted`, `SendProfileCompletedNotification`) were dead — wired but never triggered. This was a missing feature, not dead code: the agent-formalization pillar depends on agents editing their agency/zone/experience.

### What shipped

- `GET /api/v1/profile` — the authenticated user's own full profile (`ProfileResource`, includes referral code + completion state; **not** used cross-user).
- `PATCH /api/v1/profile` — partial update via `UpdateProfileRequest`. Editable: `username`, `active_name`, `business_*`, `agency_name`, `zone_coverage`, `years_experience`, `bio`, `avatar_url` (URL string), `tz`.
- `App\Services\Profile\ProfileService::update()` — fills the profile, and the **first** time it crosses the completion threshold, stamps `profile_completed_at` and dispatches `ProfileCompleted`.

### Load-bearing decisions

- **Completion threshold = `bio` + `avatar_url` + `business_phone`** — taken verbatim from the `ProfileCompleted` docblock's documented contract, so the event fires exactly as the original design intended.
- **`profiles.profile_completed_at` (new nullable timestamp)** persists the crossing so the event fires **once** — re-saving a complete profile never re-triggers the grant/notification listeners. It also doubles as a frontend "profile complete" signal.
- **`profile_completed_at` is NOT mass-assignable** — set only by the service. A test initially tried to seed it via `update([...])` and the dispatch fired anyway, confirming a client cannot forge completion.
- **`status`, `country_id`, `referral_code` are excluded from the editable set** — status is admin-only (moderation), `country_id` drives the listing geo-fence, the referral code is immutable.
- **Avatar binary upload deferred** — `avatar_url` accepts a validated URL string now; the multipart upload endpoint is a follow-up. The completion threshold is still satisfiable via the URL field.
- Note: no `profile_completed` promotional campaign is seeded, so `issueForAction('profile_completed')` is currently a graceful no-op (no grant); the notification still sends. A campaign can be added later with zero code change.

### Files

- NEW: `app/Services/Profile/ProfileService.php`, `app/Http/Controllers/Api/V1/Profile/ProfileController.php`, `app/Http/Requests/Profile/UpdateProfileRequest.php`, `app/Http/Resources/V1/ProfileResource.php`, migration `add_profile_completed_at_to_profiles`, `tests/Feature/Profile/ProfileTest.php`.
- EDITED: `app/Models/Profile.php` (cast + property doc), `routes/api.php` (2 routes).

### Tests

13 new (569 total, all green). Covers auth gate, field updates, validation rejects, status-immutability, once-only completion dispatch, idempotency, and end-to-end notification delivery.

---

## [2026-05-25] Phase 12.7 — Cross-module e2e wrap (Phase 12 closes)

**Scope:** No production code. Three integration tests that each drive a real admin action through the HTTP API and assert the effect lands in a *different* subsystem. This is the last sub-phase of Phase 12 — **the backend is now complete**.

### The three seams

1. **Suspension → auth (12.1/12.2 × Sanctum).** A user's live token works → admin `POST /admin/users/{uuid}/suspend` (audited) → the live token is revoked (401) → a fresh login mints a token but `EnsureActiveAccount` blocks every authed request (403 `ACCOUNT_SUSPENDED`).
2. **Launch-promo flip → grant + gate (12.4 × Phase 11).** A signup before the flip gets no `LAUNCH`-sourced grant → admin `PATCH /admin/campaigns/{uuid}` activates `launch-promo-renter` (audited `campaign.updated`) → a signup after the flip receives a `LAUNCH` grant and the `FeatureGateService` resolves `renter-premium` + `can(ai_alerts)`.
3. **Muted type → Phase 10 delivery gate (12.5 × verification).** A user mutes `identity_verified` via `PUT /notification-preferences/identity_verified` → admin approves both that user's and a control user's pending verification via `POST /admin/verifications/{uuid}/review` (real `IdentityVerified` event) → muted user gets 0 notifications, control gets 1.

### The Sanctum multi-identity footgun

Mixing two bearer identities in one feature test fails: the sanctum guard caches the **first-resolved** user for the rest of the test, so a later request with a different bearer reuses the stale (wrong) user → admin requests 403'd under `role:admin`. Fix: `app('auth')->forgetGuards()` before each identity switch forces re-resolution from the current bearer. (Tests with a single authed identity — e.g. the launch-promo test, where signups are public and only the admin authenticates — are unaffected.)

### Files NEW

- `tests/Feature/Admin/AdminCrossModuleE2ETest.php` — 3 e2e tests + local helpers (`e2eGateFor`, `e2eRegister`, `e2eLaunchGrantCount`; uniquely named to avoid clashing with the global Pest helpers in `EndToEndLifecycleTest.php`).

### Tests

3 new (556 total / 1479 assertions, all green, single-threaded). **Phase 12 (Admin Dashboard) complete — 12.1 through 12.7 shipped.**

---

## [2026-05-25] Phase 12.6 — Slim platform_settings (DB override store)

**Scope:** A thin DB-backed override layer on top of the static config files for six operational knobs. Closes the last additive sub-phase of Phase 12 before the e2e wrap.

### Coverage decision (the open question)

Six **operational** knobs go behind the override, keyed identically to their config dot-paths so the helper's fallback is a plain `config($key, $default)`:
`subscription.grace_days`, `visits.confirmation_grace_hours`, `visits.max_concurrent_pending`, `visits.max_schedule_days`, `verification.max_attempts`, `verification.cooldown_hours`.

**Trust weights deliberately stay in `config/trust.php`** — they're an interdependent set (must tune together to keep the 0–100 band), security-adjacent (gates badge/ranking), and a change only takes effect after a full `TrustScoreService::recompute`, which a settings PATCH doesn't model. **Secrets/infra stay in config too:** `verification.hash_pepper` (rotating it breaks duplicate-detection), `verification.disk`/`path_prefix`.

### The override mechanism

- `platform_settings` (`key` unique, `value` text **nullable**, `value_type`, `description`) — `value = null` means "no override, use config". No SoftDeletes (config table, append-only convention).
- `SettingValueType` enum (`integer`/`boolean`/`float`/`string` — only integer used at launch) owns `validationRule()`, `serialize()` (→ text), and `cast()` (→ native type). Headroom for non-int tunables later.
- `PlatformSettingService` caches the whole table as one collection keyed by `key` (`rememberForever`), busted on write via `flush()`. `get($key, $default)` returns the cast override when `value !== null`, else `config($key, $default)`.
- Global `platform_setting($key, $default)` helper (new `app/helpers.php`, wired into composer `autoload.files`). Symmetric with `config()`.

### The retrofit (6 call sites)

Swapped `config(...)` → `platform_setting(...)` in: `FeatureGateService` (grace_days), `VisitService` (max_concurrent_pending), `VisitConfirmationService` (confirmation_grace_hours), `BookVisitRequest` (max_schedule_days), `VerificationService` (max_attempts ×2, cooldown_hours). Existing tests that do `config()->set('visits.max_concurrent_pending', N)` stay green — the seeded override is null, so the helper falls through to the (test-mutated) config value.

### Admin API (audited)

- `GET /admin/settings` — registry with `value`, `effective_value`, `is_overridden`, `value_type`, `description`.
- `PATCH /admin/settings/{platformSetting}` — implicit binding by `key` (`getRouteKeyName() = 'key'`; dotted keys match fine). `value` is `present|nullable|<type-rule>`; null clears the override. Cache-bust + audit `setting.updated` with `{key, from, to}`.

### The test-cache footgun

`CACHE_STORE=array` persists across tests in a process, so a cached settings collection (or an override a prior test wrote) could leak. Fixed by `Cache::forget(PlatformSettingService::CACHE_KEY)` in the global Pest `beforeEach` (after seeding), so every test reads from its freshly-seeded state.

### Files NEW

- `database/migrations/..._create_platform_settings_table.php`, `app/Enums/SettingValueType.php`, `app/Models/PlatformSetting.php`.
- `app/Services/Setting/PlatformSettingService.php`, `app/helpers.php`.
- `database/seeders/PlatformSettingSeeder.php`.
- `app/Http/Controllers/Api/V1/Admin/AdminPlatformSettingController.php`, `app/Http/Requests/Admin/UpdatePlatformSettingRequest.php`, `app/Http/Resources/V1/PlatformSettingResource.php`.
- `tests/Feature/Admin/AdminSettingsConfigTest.php` — 7 tests (fallback/override/revert, registry, authz, type validation, audit, real enforcement via the booking 429).

### Files CHANGED

- 6 enforcement call sites (above) + `FeatureGateService` docblock.
- `app/Enums/AdminActionType.php` — `setting.updated`.
- `composer.json` (`autoload.files`), `routes/api.php`, `database/seeders/DatabaseSeeder.php`, `tests/Pest.php`.

### Tests

7 new (553 total / 1456 assertions, all green, single-threaded).

---

## [2026-05-25] Phase 12.5 — Notification config + preferences (the Phase 10 deferral)

**Scope:** The notification registry + per-user mute preferences that Phase 10 deliberately punted. The one sub-phase that retrofits existing code — the 8 Phase-10 listeners now pass through a delivery gate.

### Two tables

- `notification_types` — registry keyed on the notification's `databaseType()` slug: `name`, `description`, `category` (`NotificationCategory`: critical/important/informational), `default_channels` jsonb (`['database']` at launch), `is_active`. Seeded for the 8 shipped types via `NotificationTypeSeeder` (added to `DatabaseSeeder` + Pest auto-seed).
- `user_notification_preferences` — `(user, type)` unique; a row exists only when a user expresses a preference. `is_muted` + an unused-for-now `channels` override.

### The delivery gate (the retrofit)

New `NotificationDispatcher::send($user, $notification)` is the single delivery path. It reads the type key from the notification's **own `databaseType()`** (no slug duplication at call sites) and consults `NotificationPreferenceService::isAllowed()` before writing. **All 8 listeners** were changed from `$user->notify(...)` to `$this->dispatcher->send($user, ...)`. `isAllowed` is permissive for unregistered types (never silently drops a new emitter), denies when the type is globally disabled (`is_active = false`) or the user muted it.

Because every shipped type is seeded `is_active = true` and nobody is muted by default, the existing Phase 10 notification tests stayed green unchanged.

### Critical types can't be muted

`NotificationCategory::isMutable()` returns false for `critical`. `login_from_new_device` is critical — a mutable security alert is a contradiction. The user mute endpoint returns **422 `NOTIFICATION_TYPE_NOT_MUTABLE`** (reusing the self-rendering `AdminGuardException`) if a user tries to silence one. The other seven are mutable.

### Endpoints

- **User:** `GET /api/v1/notification-preferences` (active types + the user's mute state + `is_mutable`), `PUT /api/v1/notification-preferences/{key}` (`{is_muted}`).
- **Admin:** `GET /api/v1/admin/notification-types` (all, incl. disabled), `PATCH /api/v1/admin/notification-types/{uuid}` (toggle `is_active`, edit copy/category — audited `notification_type.updated`).

### Files NEW

- `app/Enums/NotificationCategory.php`.
- 2 migrations + `app/Models/{NotificationType,UserNotificationPreference}.php` + `database/seeders/NotificationTypeSeeder.php`.
- `app/Services/Notification/{NotificationPreferenceService,NotificationDispatcher}.php`.
- `app/Http/Controllers/Api/V1/Notification/NotificationPreferenceController.php` + `app/Http/Controllers/Api/V1/Admin/AdminNotificationTypeController.php`.
- `app/Http/Requests/Notification/UpdatePreferenceRequest.php` + `app/Http/Requests/Admin/UpdateNotificationTypeRequest.php`.
- `app/Http/Resources/V1/NotificationTypeResource.php`.
- `tests/Feature/Admin/NotificationConfigTest.php` — 10 tests (gate: delivers / muted-suppressed / disabled-suppressed; user prefs incl. critical-not-mutable; admin registry + audit).

### Files CHANGED

- All 8 `app/Listeners/Notifications/Send*.php` — routed through `NotificationDispatcher`.
- `app/Models/User.php` — `notificationPreferences()` relation.
- `app/Enums/AdminActionType.php` — `notification_type.updated`.
- `routes/api.php`, `database/seeders/DatabaseSeeder.php`, `tests/Pest.php`.

### Tests

10 new (546 total / 1421 assertions, all green).

---

## [2026-05-25] Phase 12.4 — Trial-grant config API

**Scope:** Admin API over the existing grant machinery (`promotional_campaigns`, `user_grants`, `GrantService`). Edit-only campaign management + manual grant issuance + per-user grant view. All mutations audited.

### Campaigns — edit-only

`type`, `plan`, and `slug` are immutable (they define the grant contract; new structures still come via seeders). Admins get:

- `GET /admin/campaigns` — all 8 seeded campaigns with `grants_count`.
- `GET /admin/campaigns/{campaign}`.
- `PATCH /admin/campaigns/{campaign}` — `is_active`, `starts_at`, `ends_at`, and a **`config` merge-patch**. This is what flips launch-promo live (previously a tinker job).

The config merge is safe by construction: `GrantService::resolveExpiry` reads every config key with a `?? 30` (or `?? false`) fallback, so a partial/oddly-keyed config can never break a campaign — worst case a value reverts to its default. That removed the need for per-type config validation, keeping the edit endpoint simple. `CampaignService::update` only touches provided keys (`array_key_exists`, so clearing `ends_at` to null works) and audits the diff.

### Manual grants

- `POST /admin/grants` — `{user, plan, days, reason}` over `GrantService::issueManual` (records `granted_by` + the mandatory reason). 201 with the grant.
- `GET /admin/users/{user}/grants` — a user's grants, newest first, paginated.

New `AdminActionType` cases: `campaign.updated`, `grant.issued`. New `CampaignResource` + `GrantResource`.

### Second flaky-test fix + the factory footgun

`AdminMetricsTest` (12.3) failed intermittently with `plans_audience_tier_rank_unique` violations. Root cause: **`PaymentTransactionFactory`, `UserGrantFactory`, and `UserSubscriptionFactory` all default `plan_id => Plan::factory()`** — so any call that doesn't override `plan_id` rolls a random `(audience, tier_rank)` that can collide with the seeded plans (ranks 0–2). The metrics test's two `PaymentTransaction::factory()` calls were unpinned; now pinned to the test's existing plan. (Also note: several full-suite "failures" during this session were PostgreSQL **deadlocks** from accidentally running two `php artisan test` processes against the same `drim_home_test` DB concurrently — not real failures. Run the suite single-threaded.)

**Rule going forward:** any test creating a `PaymentTransaction`/`UserGrant`/`UserSubscription` must pin `plan_id` to a seeded/known plan (or use `forAgents($n)`/`forRenters($n)` with `tier_rank ≥ 3`).

### Files NEW

- `app/Services/Admin/CampaignService.php`.
- `app/Http/Controllers/Api/V1/Admin/AdminCampaignController.php`, `AdminGrantController.php`.
- `app/Http/Requests/Admin/UpdateCampaignRequest.php`, `IssueGrantRequest.php`.
- `app/Http/Resources/V1/CampaignResource.php`, `GrantResource.php`.
- `tests/Feature/Admin/AdminGrantConfigTest.php` — 10 tests.

### Files CHANGED

- `app/Enums/AdminActionType.php` — `campaign.updated`, `grant.issued`.
- `routes/api.php` — `admin/campaigns`, `admin/grants`, `admin/users/{user}/grants`.
- `tests/Feature/Admin/AdminMetricsTest.php` — pinned the PaymentTransaction plan_id.

### Tests

10 new (536 total / 1396 assertions, all green).

---

## [2026-05-24] Phase 12.3 — Dashboard metrics overview

**Scope:** One read-only aggregate endpoint for the admin dashboard. No new tables, no audit (nothing mutates). Computed live, per the scoping decision.

### `GET /api/v1/admin/metrics/overview` (`role:admin`)

Returns a single snapshot via `AdminMetricsService::overview()`:

- **users** — `total`, `by_role` (renter/agent/admin counts), `suspended`, `new_last_7_days`, `new_last_30_days`.
- **queues** — moderation backlogs that need attention: `pending_verifications`, `pending_reports`, `disputed_visits`.
- **subscriptions** — `active`, `by_audience` (agent/renter via a join on `plans.audience`), `expiring_within_7_days`.
- **grants** — `active` (UserGrant `expires_at > now`).
- **revenue** — per-currency `all_time` + `last_30_days` from **completed** `payment_transactions` only (joined to `currencies` for the iso code; the 30-day window is a `SUM(CASE WHEN created_at >= ? …)` so it's one grouped query, not N).
- `generated_at` timestamp so the client can show snapshot freshness.

### Why live, no cache

Plain aggregate count queries — exact and trivial at launch volume. A short-TTL cache can be layered behind the same response contract later if the endpoint ever gets hot; nothing here locks that out. (Confirmed at scoping.)

### Files NEW

- `app/Services/Admin/AdminMetricsService.php`.
- `app/Http/Controllers/Api/V1/Admin/AdminMetricsController.php`.
- `tests/Feature/Admin/AdminMetricsTest.php` — 4 tests: 401 / non-admin 403 / structure / a precise-count assertion over a seeded dataset (roles, suspended, all three queues, active+expiring subscriptions, active grant, completed-vs-pending revenue).

### Files CHANGED

- `routes/api.php` — `admin/metrics` route group.

### Note

The metrics test pins its subscription/grant plan to `Plan::factory()->forAgents(5)` — same `(audience, tier_rank)` unique-index hazard called out in 12.2; any test creating subscriptions/grants must pin the plan rather than let the factory roll a random tier.

### Tests

4 new (526 total / 1357 assertions, all green).

---

## [2026-05-24] Phase 12.2 — User management & moderation

**Scope:** Admin user directory + moderation actions (suspend/reactivate, role assign/strip), each writing an audit row via the 12.1 `AdminAuditService`. This is the surface that backs "the admin role-strip path" `ReportService` always referred to but never had.

### Endpoints (all `role:admin`)

- `GET /admin/users` — paginated directory. Search across name/email/phone (Postgres `ilike`), filter by `role`, profile `status`, and `verified` (identity-verification state, via `whereHas`/`whereDoesntHave` on approved verifications).
- `GET /admin/users/{user}` — full detail: roles, profile, trust breakdown, subscriptions.
- `POST /admin/users/{user}/suspend` — flag profile `SUSPENDED`, **revoke all tokens** (immediate lockout; the 12.1 `active` middleware then blocks any re-login), audit with optional reason.
- `POST /admin/users/{user}/reactivate` — back to `ACTIVE` (tokens not restored — fresh login required), audit.
- `POST /admin/users/{user}/roles` — assign a role (body `{role: <uuid>}`), audit.
- `DELETE /admin/users/{user}/roles/{role}` — strip a role (uuid-bound), audit.

### Role removal = hard detach

The `role_user` pivot carries a `deleted_at` column, but it is **not** wired into the `roles()` relation (no `wherePivotNull`, no soft-deleting pivot model) — so soft-deleting a pivot row wouldn't actually remove the role. Removal therefore hard-`detach()`es the pivot. The `(user_id, role_id)` unique index has no soft-delete component, so re-assigning later just re-inserts cleanly.

### Guard ordering (last-admin before self-demote)

Both guards live in `UserModerationService::stripRole`. The **last-admin** check runs first, then **self-demote**:
- Sole admin removing their own admin role → `CANNOT_STRIP_LAST_ADMIN` (the system would be left with zero admins — that's the real problem, takes precedence).
- One of several admins removing their own → `CANNOT_SELF_DEMOTE`.
- Admin removing another admin while others remain → allowed.

This ordering makes both guards independently reachable through the endpoint (with the reverse order, the last-admin case would always be intercepted by self-demote and become untestable). Suspending oneself → `CANNOT_SUSPEND_SELF`. All three are `AdminGuardException` → **422** with a machine code (self-rendering exception, the project's convention — no global handler change).

### New action vocabulary

`AdminActionType` enum (`user.suspended`, `user.reactivated`, `user.role_assigned`, `user.role_stripped`) — typo-safety for writer call-sites; the audit column and API stay slug strings. Grows in later sub-phases.

### Drive-by: fixed a latent flaky test

`NotificationListenersTest` (Phase 10.1) created a subscription plan via bare `Plan::factory()->create()`, which rolls a random `tier_rank` 0–9. The `plans` table has `unique(audience, tier_rank)` and the seeder occupies ranks 0–2 for both audiences → a ~30% chance of `UniqueConstraintViolationException` every run. It had passed earlier full-suite runs by luck and surfaced here. Pinned to `->forAgents(7)`. Confirmed no other test uses an unpinned `Plan::factory()->create()` or argument-less `UserSubscription::factory()->create()`.

### Files NEW

- `app/Enums/AdminActionType.php`, `app/Exceptions/Admin/AdminGuardException.php`.
- `app/Services/Admin/UserModerationService.php`.
- `app/Http/Controllers/Api/V1/Admin/AdminUserController.php`.
- `app/Http/Requests/Admin/{ListUsers,SuspendUser,AssignRole}Request.php`.
- `app/Http/Resources/V1/AdminUserResource.php`.
- `tests/Feature/Admin/AdminUserManagementTest.php` — 15 tests.

### Files CHANGED

- `routes/api.php` — `admin/users` route group.
- `tests/Feature/Notification/NotificationListenersTest.php` — flaky-plan fix.

### Tests

15 new (522 total / 1321 assertions, all green).

---

## [2026-05-24] Phase 12.1 — Admin foundations: audit log + suspension enforcement

**Scope:** First leg of Phase 12 (Admin Dashboard — **admin REST API only**; the admin UI is a separate later Nuxt project). Builds the two cross-cutting foundations every later sub-phase leans on: an append-only admin audit trail, and actual enforcement of account suspension. No moderation endpoints yet (that's 12.2) — this is the scaffolding plus the read side of the audit log.

### Why suspension enforcement comes first

`ProfileStatus::SUSPENDED` has existed since Phase 1 and `ReportService` already refers to "the existing admin role-strip path" — but **nothing enforced it**: a suspended user's Sanctum token kept working, and since the login endpoint is public, they could even mint a fresh one. `EnsureActiveAccount` (alias `active`) now sits on the whole `auth:sanctum` group and returns `403 ACCOUNT_SUSPENDED` for any suspended account, regardless of token state. This had to land before 12.2 can meaningfully "suspend" anyone. `User::isSuspended()` added (mirrors `isIdentityVerified()`).

Existing tests unaffected: `ProfileFactory` defaults to `ACTIVE`, so only explicitly-suspended users hit the gate.

### Audit trail design

`admin_audit_logs` is **append-only** (no edit/delete flow, matching the Phase 9 reputation-audit convention). One `AdminAuditService::record()` entry point so the row shape lives in one place; every mutating admin action in 12.2–12.6 will call it.

- `action` is a **slug string** (`user.suspended`, `grant.issued`, …), not an enum — same convention as notification `databaseType()` slugs: the frontend maps copy, and we don't churn an enum every sub-phase. A typo-safety `AdminActionType` enum can back the writer calls when 12.2 introduces them, but the column and API contract stay string.
- `target` is a **nullable morph** so one table covers actions against users, campaigns, notification types, settings — whatever 12.2+ act on. `metadata` jsonb carries the reason / before-after context; empty array normalises to `null`.
- Indexes: `(admin_id, created_at)` and `(action, created_at)` for the two obvious filters; the morph index comes free from `nullableMorphs`.

### Read endpoint

`GET /api/v1/admin/audit-logs` (`role:admin`) — newest first, paginated, optional `action` and `admin_uuid` filters. `AdminAuditLogResource` serialises `target` as a `{type, id}` pair (short morph alias + the target's uuid when loaded, else raw key), mirroring `ReportResource`'s target shape.

### Files NEW

- `database/migrations/..._create_admin_audit_logs_table.php`.
- `app/Models/AdminAuditLog.php` (+ `AdminAuditLogFactory` with a `forTarget()` state).
- `app/Services/Admin/AdminAuditService.php` — `record(admin, action, ?target, metadata)`.
- `app/Http/Middleware/EnsureActiveAccount.php` (+ `active` alias in `bootstrap/app.php`).
- `app/Http/Controllers/Api/V1/Admin/AdminAuditLogController.php` + `app/Http/Requests/Admin/ListAuditLogsRequest.php` + `app/Http/Resources/V1/AdminAuditLogResource.php`.

### Files CHANGED

- `app/Models/User.php` — `isSuspended()` + `ProfileStatus` import.
- `routes/api.php` — `active` middleware on the auth group; `admin/audit-logs` route.

### Tests

11 new (507 total / 1272 assertions, all green): suspension gate (active passes / suspended 403 on `/auth/me` and `/notifications` / `isSuspended()` model check) + audit service (records with target+metadata / null metadata) + endpoint (401 / non-admin 403 / list newest-first / filter by action / polymorphic target serialisation).

### Settled at kickoff (the four open questions)

Audit log: **build it** (this commit). Metrics: **compute live**. Trust config: **stays in `config/trust.php`** (not admin-tunable — changing reputation math live needs a backfill we won't build at launch). Campaigns (12.4): **edit-only** over the 8 seeded campaigns (no freeform create, which would risk silently-dead `type↔config` combos).

---

## [2026-05-24] Phase 10.3 — New-device login + no-show triggers. Phase 10 closes.

**Scope:** The two notification triggers that needed new events to exist (everything else in 10.1 reused events Phases 9/11 already dispatched). Adds `LoginFromNewDevice` and `VisitNoShow`, their notifications + listeners, and an e2e test driving both through real flows. Phase 10 closes here.

### `LoginFromNewDevice` (the deferred D1 security signal)

`AuthService::issueToken` gained a `bool $detectNewDevice` flag, passed `true` only from `login()` — never `register()`, where every device is trivially new and a security ping would be noise. When set, the event fires if the account has no live token under the resolved device name.

**Detection rides on active Sanctum tokens, not a persistent device registry.** Consequence: a full logout (which deletes that device's token) followed by a re-login on the same device re-notifies. Accepted launch trade-off — it errs toward *more* security signals, which is the safe direction, and avoids new schema. A durable device-history table can land in Phase 12 if the noise warrants it. Documented inline on `issueToken`.

Payload: `{ device_name }`. The notification fires inside the same flow as token issuance (synchronous), so it lands before the login response returns.

### `VisitNoShow`

Dispatched from `VisitConfirmationService::penalize` **inside the existing transaction**, after the EXPIRED transition + trust recompute, carrying the resolved offender as a `User`. Same transaction means a rolled-back penalty also rolls back the notification — no penalty, no notice. Only the **offender** (the penalised party) is notified, per the phase plan; the confirming party isn't pinged today (easy to extend to both with an audience flag, mirroring `DisputeResolved`, if product wants it). Offender resolution is unchanged — `renter`/`agent` per the existing rule table. Payload: `{ visit_id, scheduled_at }`.

### Files NEW

- `app/Events/Auth/LoginFromNewDevice.php` — `(User, deviceName)`.
- `app/Events/Visit/VisitNoShow.php` — `(Visit, offender User)`.
- `app/Notifications/{LoginFromNewDevice,VisitNoShow}Notification.php`.
- `app/Listeners/Notifications/Send{LoginFromNewDevice,VisitNoShow}Notification.php` (auto-discovered).
- `tests/Feature/Notification/NotificationTriggersE2ETest.php` — 6 e2e tests: login notifies on new device / not on same device / again on different device / not on registration; no-show notifies the offending agent (renter-only-confirmed) and the renter (neither confirmed).

### Files CHANGED

- `app/Services/Auth/AuthService.php` — new-device detection in `issueToken`, flagged from `login()`.
- `app/Services/Visit/VisitConfirmationService.php` — dispatch `VisitNoShow` after the penalty lands.

### Tests

6 new (496 total / 1247 assertions, all green).

### Phase 10 summary

Three commits: 10.1 (infra + 6 listeners on existing events), 10.2 (read/list API), 10.3 (2 new triggers + e2e). Eight notification types total, all in-app (`database` channel), one-per-event, on Laravel's built-in `notifications` table. The DB-driven config registry + per-user preferences remain deferred to Phase 12 (see strategy.md). Next backend mini-phase: **Phase 12 — Admin Dashboard**.

---

## [2026-05-24] Phase 10.2 — Notification read/list API

**Scope:** Read side of Phase 10. Three `auth:sanctum` endpoints over the rows 10.1 writes: list (paginated, optional unread filter), mark-one-read, mark-all-read.

### Endpoints

- `GET /api/v1/notifications?unread_only=&per_page=` — the caller's own notifications, newest first. `unread_only=1` swaps the base query to `unreadNotifications()`. `per_page` 1–100 (default 15). The response is the standard paginated resource envelope (`data`/`links`/`meta`) **plus a top-level `unread_count`** so the client can render a badge without a second round-trip.
- `POST /api/v1/notifications/{notification}/read` — marks one read.
- `POST /api/v1/notifications/read-all` — marks every unread read in a single `update`, returns `marked_read` count.

### Ownership scoping (security)

Mark-as-read resolves the target through `$request->user()->notifications()->findOrFail($id)` rather than route-model binding on `DatabaseNotification`. Binding would fetch any user's notification by id and force a separate authorization check; scoping through the relation means another user's id simply isn't in the set → `ModelNotFoundException` → 404. A 404 (not 403) also avoids confirming the notification exists at all. The list and read-all endpoints are inherently scoped — both read off the authenticated user's relation.

### Route ordering

`read-all` is declared before `{notification}/read`. They don't actually collide (one segment vs two), but keeping the literal route first is the defensive habit for any future single-segment action under the same prefix.

### `databaseType()` slug surfaced as `type`

`NotificationResource` returns the stored `type` column verbatim — which is the stable slug from each notification's `databaseType()` (10.1), not the PHP FQCN. This is the discriminator the frontend keys its copy off, so it stays decoupled from class names.

### Files NEW

- `app/Http/Controllers/Api/V1/Notification/NotificationController.php` — index / read / readAll.
- `app/Http/Requests/Notification/ListNotificationsRequest.php` — `unread_only` (bool) + `per_page` (1–100).
- `app/Http/Resources/V1/NotificationResource.php` — id / type / data / is_read / read_at / created_at.
- `tests/Feature/Notification/NotificationApiTest.php` — 8 tests: auth, newest-first + unread_count, unread filter, pagination, cross-user isolation, mark-one, cross-user 404, mark-all.

### Files CHANGED

- `routes/api.php` — `notifications` prefix group inside `auth:sanctum`.

### Tests

8 new (490 total / 1233 assertions, all green).

---

## [2026-05-24] Phase 10.1 — Notification infrastructure + event listeners

**Scope:** First leg of Phase 10 (Notifications). Adds the `notifications` table, six `database`-channel `Notification` classes, and six auto-discovered listeners that turn the domain events Phases 9 & 11 left dangling into in-app notifications. Dispatch side only — no read/list API yet (that's 10.2).

### Architecture: per-event classes now, DB-driven config deferred to Phase 12

`strategy.md` originally specced a DB-driven notification system: a `notification_types` registry, a `user_notification_preferences` table, and a generic `DrimNotification` that reads config at dispatch ("adding a notification = insert a row"). We deliberately **superseded** that for launch (confirmed 2026-05-24) in favour of concrete per-event classes.

**Why:** faster to ship, each notification's payload shape is explicit and directly testable, and nothing is locked in — Phase 12 can layer the registry + preferences on top, at which point these classes gain a config lookup rather than being discarded. The accepted trade-off: until Phase 12, a new notification type needs a code change (class + listener), not a DB insert. This mirrors how Phase 11 evolved away from its own original strategy.md spec. The deferred design is preserved in `strategy.md` under "Original design (deferred to Phase 12)".

### Decisions (confirmed at kickoff)

- **In-app only** at launch (`database` channel). Email/SMS deferred — no SES/Resend/SMTP setup until there's a clear ROI signal.
- **One notification row per event.** Aggregation is a Phase 12 polish item.
- **Laravel's built-in `notifications` table** (`php artisan notifications:table`) + the `Notifiable` trait already on `User`. Only users are notifiable and the payload is jsonb, so the framework defaults fit — no custom table.
- **All listed events** notify, including the grant-reward events. Category muting lands in Phase 12.

### Stable `databaseType()` slugs

Each notification overrides `databaseType()` to return a stable slug (`subscription_expiring`, `dispute_resolved`, `report_resolved`, `identity_verified`, `profile_completed`, `review_milestone`) stored in the `type` column instead of the default class FQCN. This decouples the frontend's type discriminator from PHP class names so we can rename/move classes without breaking the client contract.

### Recipient resolution

- **DisputeResolved** → both `visit->renter` and `visit->agent`, each with an `audience` flag (`renter`/`agent`) so the frontend renders side-appropriate copy for the same outcome.
- **ReportResolved** → the reporter always (`audience: reporter`); the reported party only when **upheld** (`audience: target`). A dismissed report carries no signal to the accused — surfacing it would just invite retaliation. Target user is resolved User→self / MarketActivity→owner, mirroring `ReportService::resolveTargetUserId`; resolves to `null` (skip) if the account/listing no longer exists (the reputation penalty still landed by id — we just don't notify a missing account).
- **ReviewSubmitted** → the milestone listener gates on `reviewerReviewCount === 5`, mirroring the grant listener, so only the milestone review notifies.

### Co-existence with grant listeners

`IdentityVerified`, `ProfileCompleted`, and `ReviewSubmitted` now have **two** listeners each — the existing `Listeners/Grants/Issue…` plus the new `Listeners/Notifications/Send…`. Laravel's auto-discovery binds both; they're independent, so the notification listener cannot see the grant listener's result. The reward amount is therefore intentionally left out of the payload (the frontend renders reward copy) until the Phase 12 config registry can supply it.

### Synchronous by design

Notifications don't implement `ShouldQueue` — the `database` channel write is a cheap synchronous insert in the dispatching request/command. This avoids requiring a running queue worker for notifications to appear, which matters for the daily `subscriptions:check-expiring` command and admin actions.

### Index

`notifications` gets a composite index `(notifiable_id, notifiable_type, read_at, created_at)` to back the 10.2 list endpoint (a user's notifications, unread-first, newest-first, with an optional unread-only filter).

### Files NEW

- `database/migrations/..._create_notifications_table.php` — Laravel default + the listing index.
- `app/Notifications/{SubscriptionExpiring,DisputeResolved,ReportResolved,IdentityVerified,ProfileCompleted,ReviewMilestone}Notification.php`.
- `app/Listeners/Notifications/Send{…}Notification.php` (six, auto-discovered).
- `tests/Feature/Notification/NotificationListenersTest.php` — 9 tests asserting each event produces the right DB notification (recipient, type slug, payload, and the dismissed/non-milestone negative cases).

### Tests

9 new (482 total / 1208 assertions, all green).

---

## [2026-05-17] Phase 9.3 — User-submitted reports + admin review. Phase 9 closes.

**Scope:** Final leg of Phase 9. Adds a polymorphic `reports` table backing user-submitted reports against either another user (scam agent, abusive renter) or a listing (fake / duplicate / misleading). Admins triage via two new endpoints; upheld reports increment `reports_against` on the target user (or listing owner) and trigger a trust-score recompute.

### Polymorphic target choice

One table backs both target types. Alternatives considered + rejected:

- **Two tables (`user_reports`, `listing_reports`).** Duplicates the audit columns + idempotency unique + review flow. Admins would need a UNION view to triage both, and the listing case ultimately punishes the owner (a User) anyway — so we'd cross the boundary either way.
- **Three columns (`reported_user_id`, `reported_listing_id`, nullable).** Forces a CHECK constraint to enforce "exactly one set", and the report -> punished-user resolution still has to branch. Polymorphic is a wash on storage and cleaner at the service layer.

Idempotency is `UNIQUE(reporter_id, reportable_type, reportable_id)` — the same user submitting a second report against the same target returns the existing row instead of creating a duplicate. This keeps the frontend simple (safe retry, no client-side dedupe) and prevents a single user from spamming reports to inflate `reports_against`.

### Submission rules

- Reporter must be authenticated.
- Reporter cannot report themselves (`User` target with own id) or their own listing (`MarketActivity` with `user_id === reporter.id`).
- `reason` is a `ReportReason` enum: scam / fake_listing / misleading / inappropriate / harassment / other. Lightweight categorization for admin triage; free-text `details` carries the actual rationale.
- 404 with code `REPORT_TARGET_NOT_FOUND` when the target UUID is unknown — uses the explicit code instead of route-model binding so a malicious uuid doesn't leak target existence via Laravel's default 404 timing.

### Admin review

- `GET /api/v1/admin/reports?status=pending&per_page=15` — paginated triage list. Status filter defaults to `pending` (the triage queue); admins can filter by `upheld`/`dismissed`/`withdrawn` for retroactive review.
- `POST /api/v1/admin/reports/{report:uuid}/review` with `{ status: 'upheld'|'dismissed', notes?: '...' }`. Only `upheld` and `dismissed` are accepted as outcomes (the request validator constrains this; you can't review-to-pending or review-to-withdrawn).
- Upheld → reputation penalty on the target user (for `User` targets, themselves; for `MarketActivity`, the listing's `user_id`) + trust recompute. Reuses the existing `reports_against` counter and `weights.reports_against = -3` from `config/trust.php`.
- Dismissed → audit row stamped, no reputation effect. Chronic spam reporters are handled via the existing admin role-strip path; we don't add a "reporter accuracy" counter today.

### Trust-score row firstOrCreate inside `penalize`

Same defensive pattern from Phase 9.1 / 9.2: a report target may be a user whose `trust_scores` row hasn't been materialised yet. `firstOrCreate` before `increment()` so the UPDATE has a row to find. Without this, the `reports_against++` silently affects zero rows and the penalty never lands.

### Resource layer

`ReportResource` hides `reviewer` / `reviewed_at` / `resolution_notes` from non-admin viewers. Exposing the moderator's identity to the reporter would invite retaliation; the `whenAdmin` gates here are critical even though the user-facing route currently only returns *your own* reports (the polymorphic listing endpoint may surface third-party reports later — better to bake the policy in now).

### Files NEW

- `app/Enums/ReportStatus.php` — PENDING / UPHELD / DISMISSED / WITHDRAWN.
- `app/Enums/ReportReason.php` — SCAM / FAKE_LISTING / MISLEADING / INAPPROPRIATE / HARASSMENT / OTHER.
- `database/migrations/2026_05_17_003742_create_reports_table.php`
- `app/Models/Report.php` + `database/factories/ReportFactory.php`
- `app/Services/Report/ReportService.php`
- `app/Events/Reports/ReportResolved.php`
- `app/Http/Controllers/Api/V1/Report/ReportController.php`
- `app/Http/Requests/Report/SubmitReportRequest.php`, `ReviewReportRequest.php`, `ListReportsRequest.php`
- `app/Http/Resources/V1/ReportResource.php`
- `tests/Feature/Report/SubmitReportTest.php` (10 tests)
- `tests/Feature/Report/AdminReviewReportTest.php` (9 tests)

### Files CHANGED

- `routes/api.php` — `POST /reports` (auth) + admin `GET /admin/reports` + `POST /admin/reports/{report}/review`.

### Test suite

454 → 473 tests / 1136 → 1188 assertions, all green.

### Phase 9 — final tally

Three commits over 2026-05-17:

| # | Commit | Sub-phase |
|---|---|---|
| 1 | `e64195e` | 9.1 — No-show penalty mechanic |
| 2 | `c85173e` | 9.2 — Admin dispute resolution |
| 3 | (this commit) | 9.3 — User-submitted reports + admin review |

Test trajectory: 433 → 473 (+40 tests, +102 assertions). Phase 9 net result: the reputation system has teeth. Three feedback loops now feed `trust_scores`:

1. **No-show mechanic** (scheduled): SCHEDULED visit ages past `scheduled_at + grace` → unconfirmed party gets `no_show_count++` + visit EXPIRED.
2. **Dispute resolution** (admin): renter disputes a SCHEDULED visit → admin upholds (agent.disputes_lost++) or dismisses (renter.reports_against++).
3. **Report system** (user → admin): any user reports a user/listing → admin upholds (target.reports_against++) or dismisses (no-op).

All three integrate with the existing `TrustScoreService::recompute` pipeline that's been in place since Phase 8. Weights are tunable per environment via `config/trust.php`.

### What's next

Phase 10 — Notifications (DB-driven). The wiring targets are already in place:

- `App\Events\Subscriptions\SubscriptionExpiring` (Phase 11.5)
- `App\Events\Visit\DisputeResolved` (Phase 9.2)
- `App\Events\Reports\ReportResolved` (Phase 9.3)
- `App\Events\Grants\IdentityVerified` / `ProfileCompleted` / `ReviewSubmitted` (Phase 11.3 — these fire grant listeners now and can also fire notification listeners)

Phase 10 will register notification listeners against these events and ship a `notifications` table + `GET /notifications` endpoint. After Phase 10 → Phase 12 (Admin Dashboard, which closes out the backend roadmap).

---

## [2026-05-17] Phase 9.2 — Admin dispute resolution

**Scope:** Wires `POST /api/v1/admin/visits/{visit}/resolve-dispute` so a moderator can close out a DISPUTED visit with a binding outcome. Symmetric reputation effects: upheld punishes the agent, dismissed punishes the renter for raising a false claim. Audit row in `visit_dispute_resolutions` is the single source of truth on who decided and when.

### Outcome semantics

| Outcome | Visit final state | Reputation effect |
|---------|-------------------|-------------------|
| `upheld` | `CANCELLED` | `agent.trust_scores.disputes_lost++` (renter "won" — legitimate concern) |
| `dismissed` | `COMPLETED` | `renter.trust_scores.reports_against++` (false dispute → same penalty as a third-party report) |

The dismissed→reports_against mapping reuses the existing reports_against counter and weight (`-3` in `config/trust.php`) rather than introducing a `false_disputes` column. Same reputational message — "this user makes unfounded accusations" — so collapsing into the existing counter keeps the weighting tractable. If launch data shows false disputes warrant a steeper penalty than third-party reports, we'll split them then.

### Schema

One new table: `visit_dispute_resolutions`

- `visit_id` (FK + **unique** — one resolution per visit, ever).
- `admin_id` (FK to users).
- `outcome` (string-backed `DisputeOutcome` enum: `upheld` / `dismissed`).
- `notes` (text, nullable — moderator's free-text rationale).
- `resolved_at`, timestamps.

Append-only by design — no edit flow, no soft delete. A single decision is final. The unique constraint on `visit_id` is the structural enforcement; the service-layer `status === DISPUTED` guard is the convenience check that surfaces a clean error instead of a Postgres unique-violation.

### Service shape

- **`App\Services\Visit\VisitDisputeService::resolve(Visit, User $admin, DisputeOutcome, ?notes): Visit`** is the single entry point. Wraps the whole thing in `DB::transaction(attempts: 3)` with `lockForUpdate` on the Visit row. Re-checks `status === DISPUTED` inside the lock so two concurrent admin actions can't both write a resolution.
- Inside the transaction: ensure trust_scores row exists via firstOrCreate (same defensive pattern as Phase 9.1 — admins may resolve disputes for users whose trust row hasn't been materialised yet) → increment the relevant counter → write audit row → flip visit status → recompute the affected user's trust score → dispatch `App\Events\Visit\DisputeResolved`.
- `DisputeResolved` carries `(Visit, DisputeOutcome, admin User)`. No listener wired today; Phase 10 (Notifications) will register one that surfaces the outcome to both parties.

### Endpoint shape

`POST /api/v1/admin/visits/{visit:uuid}/resolve-dispute`

- Auth: `auth:sanctum` + `role:admin` middleware.
- Body: `{ "outcome": "upheld" | "dismissed", "notes"?: "string up to 2000 chars" }`.
- Response: `200 OK` with the updated `VisitResource`.
- `422` on bad outcome value or missing field.
- `500` (via `RuntimeException`) when the visit is not DISPUTED (e.g. already resolved, or never disputed). Phase 12 admin dashboard will wrap this in a friendlier error class; for now the bare exception is sufficient since the admin UI doesn't exist yet.

### Files NEW

- `app/Enums/DisputeOutcome.php` — `UPHELD` / `DISMISSED` + label().
- `database/migrations/2026_05_17_001951_create_visit_dispute_resolutions_table.php`
- `app/Models/VisitDisputeResolution.php` + `database/factories/VisitDisputeResolutionFactory.php`
- `app/Services/Visit/VisitDisputeService.php`
- `app/Events/Visit/DisputeResolved.php`
- `app/Http/Requests/Visit/ResolveDisputeRequest.php`
- `tests/Feature/Visit/ResolveDisputeTest.php` (10 tests)

### Files CHANGED

- `app/Http/Controllers/Api/V1/Visit/VisitController.php` — `resolveDispute()` action + constructor wires VisitDisputeService.
- `routes/api.php` — `admin/visits/{visit}/resolve-dispute` route inside the existing admin group structure.

### Test suite

444 → 454 tests / 1107 → 1136 assertions, all green.

### What's still ahead in Phase 9

- **9.3 — Report system.** New polymorphic `reports` table (target User or MarketActivity). User-facing `POST /reports` + admin `GET /admin/reports` + `POST /admin/reports/{report}/review`. Upheld reports increment `reports_against` on the target user (or owner of the listing) and trigger recompute. Phase 9 closes when this lands.

---

## [2026-05-17] Phase 9.1 — No-show penalty mechanic

**Scope:** Makes the `no_show_count` field on `VisitResource` (published as hard-zero in Phase 14) real. A daily scheduled command scans SCHEDULED visits past `scheduled_at + visits.confirmation_grace_hours` and applies a no-show penalty to whichever party failed to confirm, then transitions the visit to EXPIRED and triggers a trust-score recompute.

### Penalty rules

- Only renter confirmed → agent no-showed → `agent.trust_scores.no_show_count++`.
- Only agent confirmed → renter no-showed → `renter.trust_scores.no_show_count++`.
- Neither confirmed → renter holds the bag (renter booked the slot, absent any signal we hold them responsible).
- Both confirmed → never reaches this service; handled by the existing `confirm()` flow which marks the visit COMPLETED.

### Schema

One additive migration on `trust_scores`:

- `no_show_count` — `unsignedInteger` `default 0`, positioned after `reports_against` so it keeps the reputation-counters cluster contiguous. No backfill needed; existing rows default to zero.

### Service + command shape

- **`App\Services\Visit\VisitConfirmationService`** — owns the policy. `processOverdue(?Carbon $at = null): int` scans + applies the penalty for every overdue visit, returns the processed count. `penalize(Visit): void` is public so future flows (admin "force-expire" action, manual retry) can reuse the single-visit path.
- **`App\Console\Commands\ProcessVisitConfirmations`** — signature `visits:process-confirmations`, no options. Calls the service, prints the count. Scheduled in `routes/console.php` to run daily at 02:00 UTC (deliberately the lowest-traffic window so trust recomputes don't compete with peak load).

### Trust integration

- `config/trust.php` gains a `weights.no_show = -4` entry. Lighter than `disputes_lost = -5` because a single no-show is forgivable (calendar mistakes happen); the negative weight compounds quickly across repeat offenders, which is what we want.
- `TrustScoreService::recompute` adds `+= no_show_count * weights['no_show']` alongside the existing disputes/reports terms. No new code paths — fits cleanly in the existing pipeline.
- `TrustScoreService::getScore` + `recompute` `firstOrCreate` defaults now include `no_show_count => 0` so new trust rows materialise complete.

### Idempotency + concurrency

The service does its work inside a `DB::transaction(attempts: 3)` block with `lockForUpdate` on the Visit row. If the row's status has already moved off SCHEDULED inside the lock (e.g. another command instance just processed it, or a confirm() call slipped in), the transaction is a no-op. Concurrent command runs are safe.

### Trust-score row creation inside `penalize`

A user can be the target of a no-show penalty before they've otherwise had reason to materialise their `trust_scores` row (specifically: nothing in the trust pipeline auto-creates rows for renters; only agents who receive reviews get auto-created). The penalize() path explicitly `firstOrCreate`s the row before the `increment()` so the `UPDATE` is guaranteed to find a target. Without this guard the increment silently affects zero rows and the count never lands.

### Resource layer

`VisitResource::renterWithTrustSignals` no longer hard-codes `no_show_count => 0`; it reads `$renter->trustScore?->no_show_count ?? 0`. The eager loader already pulls `trustScore` so this is zero-cost.

### Files NEW

- `database/migrations/2026_05_16_235742_add_no_show_count_to_trust_scores_table.php`
- `app/Services/Visit/VisitConfirmationService.php`
- `app/Console/Commands/ProcessVisitConfirmations.php`
- `tests/Feature/Visit/NoShowMechanicTest.php` (11 tests)

### Files CHANGED

- `app/Models/TrustScore.php` — fillable + property doc.
- `database/factories/TrustScoreFactory.php` — default `no_show_count => 0`.
- `app/Services/Review/TrustScoreService.php` — `recompute()` folds no-show weight, both factory paths default the new column.
- `config/trust.php` — `weights.no_show = -4`.
- `config/visits.php` — new `confirmation_grace_hours` (env `VISIT_CONFIRMATION_GRACE_HOURS`, default 24).
- `app/Http/Resources/V1/VisitResource.php` — real `no_show_count` from `trustScore`.
- `routes/console.php` — daily 02:00 UTC schedule for `visits:process-confirmations`.

### Test suite

433 → 444 tests / 1086 → 1107 assertions, all green.

### What's still ahead in Phase 9

- **9.2 — Dispute resolution (admin endpoint).** Symmetric reputation effects: upheld → `agent.disputes_lost++`; dismissed → `renter.reports_against++` (false-dispute penalty). Recompute fires after either outcome. New audit row in `visit_dispute_resolutions` (TBD: separate table vs columns on `visits`).
- **9.3 — Report system.** New polymorphic `reports` table (target User or MarketActivity). User-facing `POST /reports` + admin `GET /admin/reports` + `POST /admin/reports/{report}/review`. On upheld, increments `reports_against` on the target user (or owner of the listing) and triggers recompute.

---

## [2026-05-17] Phase 11.6 — End-to-end lifecycle verification + Phase 11 close

**Scope:** No production code changes. Adds `tests/Feature/Subscription/EndToEndLifecycleTest.php` — 6 integration tests that wire every Phase 11 subsystem together (signup → grants → gate-service → soft paywall → CinetPay charge → webhook → reminder command → admin CLI). Per-subsystem unit tests are intentionally left as-is; the new file only covers the seams between them.

### What the tests verify

1. **Full grant lifecycle.** Register a user (which fires signup-trial grants for both audiences), confirm `effective_plan=renter-premium` + `can('ai_alerts')=true`. Travel 31 days — confirm `is_in_grace_period=true`, `effective_plan` still resolves to premium, `can()` still returns true. Travel another 10 days (past `grace_days=7`) — confirm `effective_plan=null`, `can()=false`, `graceUntil=null`.
2. **Pay during grace.** Register, travel 31 days into grace, POST `/subscribe`, mock `Http::fake` for `/payment` + `/payment/check` → ACCEPTED, fire webhook with valid HMAC signature. Confirm `payment.status=COMPLETED`, `UserSubscription` row exists keyed on `cinetpay_ref`, `/subscriptions/current` flips `is_in_grace_period=false` and populates `paid_plan`.
3. **Webhook replay safety.** Subscribe + activate. Capture `ends_at`. Travel 5 days, replay the same webhook payload + signature. Confirm the row count stays at 1 and `ends_at` is unchanged (not reset by the replay).
4. **Reminder command fires.** Subscribe + activate, travel 28 days (sub now 2 days from expiry), `Event::fake([SubscriptionExpiring::class])`, run `subscriptions:check-expiring`, assert one dispatch for this subscription.
5. **Referral signup.** Existing user A's referral_code consumed during B's registration. Confirm both A and B have `REFERRAL`-source grants and both can hit `/subscriptions/current` with `is_in_grace_period=false`.
6. **Admin CLI.** `php artisan grants:issue user@email plan-slug 14 --reason=...` → next `effectivePlan` call sees the granted plan.

### Test-isolation gotchas

- **`gateFor()` helper flushes the FeatureGateService cache** before returning the service. The service is a container singleton with per-instance memoization; a test that mutates DB state mid-flight (insert a grant, time-travel, query the gate) needs a fresh resolution or it gets stale cache. Calling `flush()` between assertions keeps every check authoritative against the current DB + clock state.
- **`Http::fake()` covers both `/payment` and `/payment/check`** in a single setup helper (`mockCinetPayAccepted`). The historical instinct is to stub them separately, but the e2e tests always need both, so collapsing them into one helper keeps tests readable.
- **`RoleSeeder` is seeded explicitly in `beforeEach`.** Pest auto-seeds plans/features/campaigns but not roles; `AuthService::register` looks up Role-by-name when assigning the default `renter` role, so any test that hits `/auth/register` must seed roles first.

### Why all 6 in one file

These are integration tests, not parameterized unit tests. Splitting them across files would obscure the shared mocking + setup, and a single Phase-11 wrap file is easier to maintain than 6 micro-files. If Phase 12+ adds more lifecycles (e.g. dispute resolution → reputation drop → grace), they can co-exist here or split off later.

### Test suite

427 → 433 tests / 1043 → 1086 assertions, all green. Phase 11 net total across the 10 commits: 327 → 433 (+106 tests), 806 → 1086 (+280 assertions).

### Phase 11 closing tally

Across 10 commits (`b3a159a` through this commit), Phase 11 shipped:

- 5 new tables (`plans`, `features`, `plan_feature`, `user_subscriptions`, `promotional_campaigns`, `user_grants`, `payment_transactions` rebuild) + `profiles.referral_code` column
- 11 new enums (`PlanAudience`, `BillingPeriod`, `FeatureValueType`, `SubscriptionStatus`, `CampaignType`, `GrantSource`, `PaymentStatus`, `PaymentMethod`, `PaymentPurpose`)
- 7 new models (`Plan`, `Feature`, `UserSubscription`, `PromotionalCampaign`, `UserGrant`, `PaymentTransaction`)
- 3 new services (`FeatureGateService`, `GrantService`, `SubscriptionService`) + slim `PaymentService` rebuild
- 4 new domain events (`IdentityVerified`, `ProfileCompleted`, `ReviewSubmitted`, `SubscriptionExpiring`) with auto-discovered listeners for the first three
- 2 admin/scheduled commands (`grants:issue`, `subscriptions:check-expiring`)
- 2 new endpoints (`GET /subscriptions/current`, `POST /subscriptions/{plan_uuid}/subscribe`) + the public webhook (`POST /payments/webhook`)
- 2 new resources (`PlanResource`, `SubscriptionResource`)
- 1 new config file (`config/subscription.php` with `grace_days`)
- 8 seeded promotional campaigns + 6 seeded plans + 16 seeded features
- 10 new test files / 106 new tests / 280 new assertions

The platform now has a working launch growth lever (4 grant mechanisms, soft paywall) AND a working revenue path (CinetPay subscription charges with idempotent webhook activation). Phase 9 (Disputes + Reports, reframed as reputation events) is next.

---

## [2026-05-17] Phase 11.5 — CinetPay direct subscription charge flow

**Scope:** Wires the launch revenue floor. Users can now pay for a plan: `POST /api/v1/subscriptions/{plan_uuid}/subscribe` returns a CinetPay redirect URL; the gateway calls back to `POST /api/v1/payments/webhook` with a signed payload; the slim `PaymentService` reconciles the charge and `SubscriptionService` activates the `user_subscriptions` row idempotently on `cinetpay_ref`. A daily scheduled command dispatches `SubscriptionExpiring` events 3 days before expiry — Phase 10 will turn those into user notifications.

### Schema

Greenfield `payment_transactions` table (the pre-pivot one was dropped in Phase 14):

- `user_id`, `currency_id`, `plan_id` (FK, nullable so future purposes can leave it null)
- `gateway` (default `cinetpay`), `gateway_transaction_id` (unique — idempotency anchor)
- `purpose` (string-backed enum, currently `subscription_charge` only)
- `amount` (decimal:2), `payment_method` (nullable, mapped to enum), `status` (enum), `gateway_response` (jsonb)
- Indexes on `status` and `(user_id, created_at)`

No `wallet_id`, no `visit_id`, no `idempotency_key`, no `idempotency_key`-shaped composite uniques. The lone uniqueness guarantee that matters is `gateway_transaction_id`, and the resulting `user_subscriptions.cinetpay_ref` is also unique-indexed — together they make webhook replays a no-op end-to-end.

### Service shape

- **`App\Services\Payment\PaymentService`** rebuilt slim. Public API: `initializeSubscriptionCharge(User, Plan, ['return_url'?])` returns `{payment_url, payment_transaction_id}`; `handleWebhook(payload)`; `verifyTransaction(id)`. No top-up, no wallet, no booking settlement. CinetPay gateway-specific code remains a private `dispatchCinetPayCharge` branch behind a `match($gateway->code)` so additional gateways slot in without touching callers.
- **`App\Services\Subscription\SubscriptionService::activateFromPayment(PaymentTransaction)`** is the only activation path. Guards: payment must be `COMPLETED`, `purpose=SUBSCRIPTION_CHARGE`, and have a non-null `plan_id`. Idempotency: `user_subscriptions::query()->where('cinetpay_ref', $tx)->first()` short-circuits when a row already exists. Flushes the FeatureGateService cache on creation so the same request that processed the webhook sees the new sub on subsequent `effectivePlan` calls.
- **Webhook idempotency** has two layers:
  1. The handler's outer fast-path early-returns when the row is already `COMPLETED`.
  2. Inside a `DB::transaction(attempts: 3)`, the row is `lockForUpdate`-reloaded and the check is re-applied — protects against concurrent webhooks during retries.
- **Amount mismatch** between our recorded amount and the gateway's reported amount is treated as a fraud signal: payment marked `FAILED`, no subscription created, `Log::critical` written.

### Endpoints

- **`POST /api/v1/subscriptions/{plan:uuid}/subscribe`** — auth-required, route-model-binds the Plan by `uuid` column. Rejects free plans (`PLAN_NOT_PURCHASABLE`) and inactive plans (`PLAN_NOT_AVAILABLE`) before touching the gateway. Accepts optional `return_url`; foreign hosts fall back to `config('app.frontend_url').'/subscriptions'` (open-redirect defense).
- **`POST /api/v1/payments/webhook`** — public, named `api.v1.payments.webhook`. HMAC-SHA256 signature in `X-CinetPay-Signature` verified against `services.cinetpay.secret_key` BEFORE the body is parsed. Invalid signatures get a flat `403` with no detail; unknown transaction IDs get a `200 OK` (so CinetPay stops retrying) and a server-side `Log::warning`.

### Scheduled command

`subscriptions:check-expiring` runs daily at 09:00 UTC. Selects `user_subscriptions` with `status=ACTIVE` and `ends_at BETWEEN now AND now+--days` (default 3), dispatches `App\Events\Subscriptions\SubscriptionExpiring` per row. No listener wired yet — Phase 10 (Notifications) will subscribe a mail/in-app dispatcher. Putting the boundary on an event (not a direct Log/Notification call) means the command code never changes when notification channels evolve.

### Error surfaces

Three new exception classes under `App\Exceptions\Payment`:

- `MissingProfileCountryException` → `422 PROFILE_COUNTRY_REQUIRED`. Country drives gateway resolution; without it we cannot route the charge.
- `PaymentInitializationException` → `502 PAYMENT_INITIALIZATION_FAILED`. Generic message to the user; the upstream payload is preserved in `payment_transactions.gateway_response` for debugging.
- Existing `NoGatewayConfiguredException` from Phase 5.5 stays as-is; subscriptions inherit its behavior.

### Files NEW

- `app/Enums/PaymentStatus.php`, `app/Enums/PaymentMethod.php` — recreated from the historical shape.
- `app/Enums/PaymentPurpose.php` — new; `SUBSCRIPTION_CHARGE` only.
- `database/migrations/2026_05_16_225206_create_payment_transactions_table.php`
- `app/Models/PaymentTransaction.php`, `database/factories/PaymentTransactionFactory.php`
- `app/Services/Payment/PaymentService.php` (slim rebuild)
- `app/Services/Subscription/SubscriptionService.php`
- `app/Http/Controllers/Api/V1/Payment/PaymentWebhookController.php`
- `app/Http/Requests/Subscription/SubscribeRequest.php`
- `app/Exceptions/Payment/MissingProfileCountryException.php`, `app/Exceptions/Payment/PaymentInitializationException.php`
- `app/Console/Commands/CheckExpiringSubscriptions.php`
- `app/Events/Subscriptions/SubscriptionExpiring.php`
- `tests/Feature/Subscription/SubscribeEndpointTest.php` (7 tests)
- `tests/Feature/Subscription/SubscriptionWebhookTest.php` (7 tests)
- `tests/Feature/Subscription/CheckExpiringSubscriptionsTest.php` (7 tests)

### Files CHANGED

- `app/Http/Controllers/Api/V1/Subscription/SubscriptionController.php` — `subscribe()` action added alongside `current()`.
- `routes/api.php` — webhook route (public) + subscribe route (inside auth:sanctum).
- `routes/console.php` — daily 09:00 UTC schedule for `subscriptions:check-expiring`.

### Test suite

406 → 427 tests / 985 → 1043 assertions, all green. Phase 11 net so far: +100 tests, +237 assertions across 9 new test files in `tests/Feature/Subscription/`.

### What's still ahead in Phase 11

- **11.6 — End-to-end verification tests** covering the full lifecycle: signup → signup-trial grant → grant expires → grace → grace expires → user pays → webhook → subscription active → renewal reminder fires.

---

## [2026-05-16] Phase 11.4 — Soft paywall signals + `GET /subscriptions/current`

**Scope:** Closes out the backend half of the launch-growth paywall. After a subscription or grant expires, `FeatureGateService` now keeps the previous plan effective for a configurable grace window (default 7 days); during grace `can()`/`limit()` still pass but the new `SubscriptionResource` flips `is_in_grace_period=true` so the frontend renders the upgrade banner.

### Grace resolution

`FeatureGateService::effectivePlan` was a strict "currently active or null" query. It now:

1. Looks for the highest-tier currently-active plan (sub or grant). Returns it if found.
2. Otherwise, finds the most recently expired record (sub OR grant) whose expiry falls inside `now() - grace_days`. Returns its plan as the effective plan with `is_in_grace_period=true`.
3. Otherwise returns null.

The UNION query the service previously used to pick the best active plan was replaced with two ordered queries (one per table) merged in PHP, because we need both the plan and the underlying record's expiry (`ends_at` / `expires_at`) and UNIONs make returning that pair awkward. Per-instance memoization caches the full resolution tuple (`plan`, `ends_at`, `in_grace`, `grace_until`) under one key per `{user, audience}`.

### New service methods

- `effectiveUntil(user, audience, at)` — `ends_at` when active, `grace_until` when in grace.
- `isInGracePeriod(user, audience, at)` — bool.
- `graceUntil(user, audience, at)` — `expires_at + grace_days` when in grace, null otherwise.
- `paidPlan(user, audience, at)` — highest-tier active *paid* subscription only (ignores grants and grace). Lets the resource distinguish "Premium because they paid" from "Premium because of a launch grant".

### Soft-paywall semantics

During grace, the service deliberately answers `can()`/`limit()` as if the plan were still live. The frontend sees `is_in_grace_period=true` and shows the banner; the user is not hard-locked. After the grace window closes, both `effectivePlan` and the gate predicates revert to null/0/false. This matches the "soft" framing — friction now, lockout later.

### Active-beats-grace tie-break

If an expired record sits within the grace window AND a different active record exists (even at a lower tier), the active record wins. Resolves the awkward case where a user re-subscribed to a cheaper plan after their Premium grant expired — they're not in grace, they're on Free (or whatever they signed up for).

### Files NEW

- `config/subscription.php` — single key `grace_days`, env-overridable via `SUBSCRIPTION_GRACE_DAYS`.
- `app/Http/Resources/V1/PlanResource.php` — id (uuid), slug, name, audience, tier_rank, price, currency, billing_period, description, features (when loaded; pivot value is JSON-decoded into the map).
- `app/Http/Resources/V1/SubscriptionResource.php` — non-conventional resource that takes `(User, PlanAudience)` and computes the state via FeatureGateService. Exposes `audience`, `effective_plan`, `effective_until`, `is_in_grace_period`, `grace_until`, `paid_plan`.
- `app/Http/Controllers/Api/V1/Subscription/SubscriptionController.php` — `current()` action only for 11.4; subscribe/index land in 11.5.
- `app/Http/Requests/Subscription/ShowCurrentSubscriptionRequest.php` — `audience` query param, validated via `Rule::enum(PlanAudience::class)`.
- `tests/Feature/Subscription/GracePeriodTest.php` — 8 tests covering the in-grace flag, `grace_until` math, hard-lock after the window, `can()`/`limit()` during grace, active-beats-grace, most-recently-expired tie-break, custom `grace_days`, audience scoping.
- `tests/Feature/Subscription/SubscriptionResourceTest.php` — 7 tests covering shape per state (no-plan, grant-only, paid sub, in-grace, active, audience scoping).
- `tests/Feature/Subscription/SubscriptionCurrentEndpointTest.php` — 5 tests covering auth, audience validation, and response shape.

### Files CHANGED

- `app/Services/Subscription/FeatureGateService.php` — rewrote resolution as described; cache structure changed from single `planCache` to `resolutionCache` + `paidPlanCache` + `featureCache`. `flush()` updated.
- `app/Models/User.php` — `activePlan()` docblock clarified to reflect grace-window inclusion (no behavior change; the gate service is the single source of truth).
- `routes/api.php` — `GET /api/v1/subscriptions/current` wired inside the `auth:sanctum` group.

### Test suite

386 → 406 tests / 925 → 985 assertions, all green. Phase 11 net so far: +79 tests, +179 assertions.

### What's still ahead in Phase 11

- **11.5 — Direct CinetPay subscription charge flow:** rebuild a slim `App\Services\Payment\PaymentService`, fresh `payment_transactions` migration with subscription-shaped columns, `POST /subscriptions/{plan_uuid}/subscribe` → CinetPay redirect, webhook that writes `user_subscriptions` idempotently on `cinetpay_ref`, `subscriptions:check-expiring` reminder command.
- **11.6 — End-to-end verification tests:** full signup → grant → expiry → grace → lock cycle with `Carbon::setTestNow`; CinetPay sandbox via mocked HTTP; admin grant flow via CLI.

---

## [2026-05-16] Phase 11.3 wrap — context.md + memory sync

**Scope:** No code changes. Documentation/memory sync to close out the Phase 11.3 work cleanly so next session can pick up Phase 11.4 (soft paywall signals) without re-deriving state.

### Files touched

**Memory (`C:\Users\jtuku\.claude\projects\D--laragon-www-drim-home\memory\`):**
- `project_implementation_progress.md` — Phase 11 in-progress section expanded with all 7 commits, design contracts called out (tier_rank, JSONB pivot, pivot table name, UNION resolver, issueForAction return shape, referral two-column model, 8 seeded campaigns, Pest auto-seed list).
- `project_next_implementation_sequence.md` — Phase 11 row updated from "NEXT" to "IN PROGRESS 7/10 commits, Phase 11.3 complete." `How to apply` now defaults to 11.4 (paywall signals) rather than 14.

**Plan docs:**
- `plan/context.md` — Phase 11.3 wrap entry appended. Captures the commit chain, test-suite delta, load-bearing design decisions, what's NOT done yet (11.4/11.5/11.6 in detail), pre-11.4 reminders, and why we stopped here.
- `plan/changelog/devLog.md` — this entry.
- `plan/changelog/prodLog.md` — no entry (no deployment-relevant changes; the wrap is descriptive only).

### Why a separate commit

The Phase 11.3 implementation commits each include their own devLog entries — that's per-commit changelog discipline. This entry is the session-level wrap that lives in `plan/context.md` plus the memory file refresh. Keeping it as its own commit lets the next session see "Phase 11.3 done" in one isolated commit rather than buried inside a code commit.

### What's next

Phase 11.4 — Soft paywall signals on `SubscriptionResource`. Detailed plan at `C:\Users\jtuku\.claude\plans\i-have-thought-it-snoopy-marshmallow.md`. Next session can run `git log --oneline -10` and reach for the Phase 11 plan immediately.

---

## [2026-05-16] Phase 11 commit #7 — `php artisan grants:issue` admin command

**Scope:** Closes out Phase 11.3 (the grant mechanism work). Operators can now issue arbitrary manual grants from the CLI until Phase 12's admin dashboard lands. Reason is mandatory for the audit trail; user/plan accept both human-friendly identifiers (email, slug) and UUIDs.

### Identifier resolution

`Str::isUuid()` switches the lookup: UUID-looking input queries `uuid`, anything else queries `email` (for users) or `slug` (for plans). Postgres rejects non-UUID strings against UUID columns with a `22P02 invalid input syntax for type uuid` error, so the `orWhere` approach that would work on MySQL/SQLite needs this branching on Postgres.

### Signature

```
php artisan grants:issue {user} {plan} {days} --reason="..." [--by=admin@email]
```

All four positional args required; `--reason` required option; `--by` optional (records the granter on the grant row for audit).

### Files NEW

- `app/Console/Commands/GrantsIssue.php` — signature/description via PHP 8 attributes, calls `GrantService::issueManual` after resolution.
- `tests/Feature/Subscription/GrantsIssueCommandTest.php` — 7 tests / 12 assertions: happy path, granted_by recorded, missing reason fails, non-positive days fails, unknown user fails, unknown plan fails, UUID-as-user identifier works.

### Phase 11.3 wrap

Five sub-commits cover the entire grant mechanism layer:

1. `dddb636` — schema (campaigns + grants tables) + grants folded into resolver
2. `513aff9` — GrantService + signup grant wiring + 8 seeded campaigns
3. `aca65ea` — domain events + action-earned listeners
4. `d017c4d` — referral codes on profiles + signup acceptance
5. `<this commit>` — manual `grants:issue` admin command

The next sub-phase (11.4) surfaces the soft-paywall signals on `SubscriptionResource` so the frontend can render the upgrade banner during the 7-day grace period.

### Test suite

379 → 386 tests / 913 → 925 assertions, all green.

---

## [2026-05-16] Phase 11 commit #6 — Referral codes on profiles + accept at registration

**Scope:** Wires the referral mechanism end-to-end. Every profile auto-generates an 8-char alphanumeric `referral_code` on creation; the registration endpoint accepts an optional `referral_code` and (when valid) fires `GrantService::issueReferralPair` so both inviter and new user receive a referral grant.

### Code length & uniqueness

8 chars from `Str::random()` (upper-cased) gives a `36^8 ≈ 2.8 trillion` keyspace. The migration adds a `UNIQUE` index, and `Profile::generateReferralCode()` retries in a `do/while` until a free code lands. At launch volumes (10s of thousands of users) the expected number of retries is essentially zero. The migration backfills existing rows before flipping the column to `NOT NULL` so the constraint applies uniformly.

### Why 8 alphanumeric chars rather than a UUID

UUIDs are 36 chars with dashes — bulky for share-links and copy/paste. 8 upper-case chars feel like a coupon, which matches the mental model. Trade-off: if the platform grows past ~100M users the entropy gets uncomfortable; revisit the code length then, not now.

### Registration validation

`RegisterRequest` adds `referral_code => ['nullable', 'string', 'size:8', 'exists:profiles,referral_code']`. Unknown codes 422 the request rather than silently dropping the grant — quiet failures hide misconfiguration during the launch period when ops need to verify the loop works.

### AuthService wiring

Inside the existing registration transaction, after `applySignupGrants($user)` runs, the service:
1. Looks up the inviter via `Profile::where('referral_code', ...)`.
2. Guards against the `inviter_id === new_user_id` case (impossible via the validated endpoint but defended in depth).
3. Calls `$grantService->issueReferralPair($inviter, $newUser)`.

The transaction wrapping the whole flow means a referral-pair issuance failure rolls back the entire registration, so partial states are not possible.

### Files NEW

- `database/migrations/2026_05_16_172401_add_referral_code_to_profiles.php` — nullable column + backfill + NOT NULL flip via raw `ALTER TABLE` to avoid pulling in doctrine/dbal.
- `tests/Feature/Subscription/ReferralSignupTest.php` — 7 tests / 16 assertions: auto-generation length, uniqueness across users, end-to-end pair issuance via `/register`, unknown-code 422, registration without code still gets signup-trial grants, validation rejects fake codes, direct service-call self-referral guard.

### Files MODIFIED

- `app/Models/Profile.php` — adds `referral_code` to PHPDoc + `Str` import, `booted()` hook to generate the code on creation, `generateReferralCode()` static helper, `user()` BelongsTo relation.
- `app/Http/Requests/Auth/RegisterRequest.php` — adds the `referral_code` validation rule.
- `app/Services/Auth/AuthService.php` — accepts `referral_code` in the data array, looks up the inviter profile, fires `issueReferralPair` when applicable.

### Test suite

372 → 379 tests / 897 → 913 assertions, all green.

---

## [2026-05-16] Phase 11 commit #5 — Domain events + action-earned grant listeners

**Scope:** The action-earned mechanism. Three new domain events (`IdentityVerified`, `ProfileCompleted`, `ReviewSubmitted`) plus three matching listeners that call `GrantService::issueForAction`. Existing dispatch sites: `VerificationService::approve()` fires `IdentityVerified`; `ReviewService::submit()` fires `ReviewSubmitted` with the new review count attached. `ProfileCompleted` is defined and listened-for now so future profile-update flows can dispatch it without revisiting this commit.

### API change to `GrantService::issueForAction`

`issueForAction` previously returned `?UserGrant` — picking just the first matching campaign. Each action-earned trigger maps to TWO campaigns (one per audience), so the single-campaign signature was silently dropping the second grant. New signature: `issueForAction(User, string): array<UserGrant>` — issues across every live campaign whose `config.trigger` matches. Still idempotent at the per-campaign level via `issueForCampaign`. The grant-service test was updated to assert two grants per trigger fire.

### ReviewSubmitted gating

The listener requires `reviewerReviewCount === 5` (exact match, not `>= 5`). Reason: the "crossing the threshold" semantic — re-firing on review 6, 7, … shouldn't try to grant again. Combined with `issueForCampaign` idempotency, even if the listener double-fires on the 5th submission, only one grant lands. If a review later moves the count back below 5 (deletion) and the user re-submits to land on 5 again, the existing grant remains in place; no second grant is issued because the (user, campaign) pair already has a row.

### Events not yet dispatched

`ProfileCompleted` has no natural dispatch site yet — there is no profile-update flow in the codebase. The event/listener exist so the next code path that mutates a profile (likely a Phase 12 admin or settings-page feature) can dispatch it without revisiting Phase 11. The seeder includes no `profile_completed` campaign by default, so even if the event fires today, the listener finds no matching campaign and issues nothing.

### Files NEW

- `app/Events/Grants/IdentityVerified.php`
- `app/Events/Grants/ProfileCompleted.php`
- `app/Events/Grants/ReviewSubmitted.php`
- `app/Listeners/Grants/IssueGrantOnIdentityVerified.php`
- `app/Listeners/Grants/IssueGrantOnProfileCompleted.php`
- `app/Listeners/Grants/IssueGrantOnReviewSubmitted.php`
- `tests/Feature/Subscription/ActionEarnedListenersTest.php` — 6 tests / 8 assertions: auto-discovery wiring on all three event→listener pairs, dual-audience IdentityVerified grant emission, idempotency on re-fire, `<5` gates `reviews_count_5` correctly, `=5` triggers the grant, and `VerificationService::approve` dispatches the event.

### Files MODIFIED

- `app/Services/Subscription/GrantService.php` — `issueForAction` signature change (single grant → array of grants).
- `app/Services/Verification/VerificationService.php` — imports + dispatches `IdentityVerified` after approval.
- `app/Services/Review/ReviewService.php` — imports + dispatches `ReviewSubmitted` with the running review count after submission.
- `app/Listeners/Grants/IssueGrantOnReviewSubmitted.php` — exact-`5` gate rather than `>=5`.
- `tests/Feature/Subscription/GrantServiceTest.php` — two tests updated to match the array return.

### Test suite

366 → 372 tests / 889 → 897 assertions, all green.

---

## [2026-05-16] Phase 11 commit #4 — GrantService + signup grants wired into registration

**Scope:** Service layer for the grant system, plus the launch-revenue knobs (8 campaigns across two audiences) seeded as the canonical reference data. Every user signing up via password or social OAuth now receives an automatic 30-day Premium signup-trial in BOTH audiences. Launch-promo, identity-verified bonus, and referral campaigns are seeded but only some are active at rest (see seeder doc-block).

### What landed

- `App\Services\Subscription\GrantService` — five entry points, each idempotent:
  - `applySignupGrants($user)` — fired from AuthService + SocialAuthService after profile creation. Loops every live `launch_promo` and `signup_trial` campaign and calls `issueForCampaign`.
  - `issueForAction($user, $trigger)` — used by 11.3.c listeners (identity_verified, profile_completed, reviews_count_5). Picks the campaign whose `config.trigger` matches; idempotent on (user, campaign).
  - `issueReferralPair($inviter, $invitee)` — used by 11.3.d at registration when a referral code is presented. Creates the two-row pair atomically. Three idempotency rules baked in: self-referral rejected, invitee can only redeem once (any inviter), per-pair (inviter, invitee) reward limited to one.
  - `issueManual($user, $plan, $days, $reason, $by)` — used by 11.3.e admin command. Reason is mandatory for audit.
  - `issueForCampaign($user, $campaign)` — internal idempotency core. Other entry points compose it.
- `Database\Seeders\PromotionalCampaignSeeder` — 8 campaigns total, four per audience (agent/renter):
  - `launch-promo-{audience}` — INACTIVE at rest. Admin flips `is_active=true` and sets `ends_at` to start the launch window. `config.grant_until_campaign_end=true` ⇒ grants expire on `ends_at`, not `+N days`.
  - `signup-trial-{audience}` — ACTIVE. 30 days from signup. The continuous knob outlasting the launch promo.
  - `verified-identity-bonus-{audience}` — ACTIVE. Action-earned with `trigger=identity_verified`, 30 days. Powers the Phase 14 KYC synergy.
  - `referral-{audience}` — ACTIVE. 30 days for both sides.

### Why both audiences get signup grants at registration

A user's role at signup (renter vs agent) is mutable — onboarding flows let users switch later. Granting both audiences' premium plans means a renter who later activates agent features finds them already unlocked; the `FeatureGateService` resolver scopes by audience, so the unused grant costs nothing. The alternative (gate grants on the user's current role) would force re-granting later and complicate the audit trail.

### How the launch-promo is started

Operator runs (until Phase 12 admin UI lands):

```
PromotionalCampaign::where('slug', 'launch-promo-renter')
    ->update([
        'is_active' => true,
        'starts_at' => '2026-06-01 00:00:00',
        'ends_at'   => '2026-09-01 00:00:00',
    ]);
```

From that moment until `ends_at`, every new signup also gets a launch-promo grant on top of the signup-trial grant. `FeatureGateService` picks whichever grant's expiry is later — typically the launch-promo, since it usually outlives 30 days.

### Files NEW

- `app/Services/Subscription/GrantService.php`
- `database/seeders/PromotionalCampaignSeeder.php` (8 campaigns)
- `tests/Feature/Subscription/GrantServiceTest.php` — 14 tests / 29 assertions covering: signup-grant emission for both audiences, idempotency on re-application, inactive launch-promo respected, calendar-window `ends_at` honored when `grant_until_campaign_end=true`, action-earned trigger matching + idempotency + null-on-unknown-trigger, referral pair issuance, self-referral block, second-redemption block, multiple-invitees allowed for one inviter, pair-idempotency, manual grant audit columns, manual rejection on non-positive days, end-to-end through `FeatureGateService::effectivePlan`.

### Files MODIFIED

- `app/Services/Auth/AuthService.php` — constructor-injects `GrantService`, calls `applySignupGrants` inside the registration transaction after profile creation.
- `app/Services/Auth/SocialAuthService.php` — same wiring for OAuth signup path in `createUserFromSocial`.
- `database/seeders/DatabaseSeeder.php` — adds `PromotionalCampaignSeeder` after `PlanSeeder`.
- `tests/Pest.php` — auto-seeds the campaign reference rows in every `RefreshDatabase` feature test.

### Test suite

352 → 366 tests / 860 → 889 assertions, all green.

---

## [2026-05-16] Phase 11 commit #3 — Grants schema + grants folded into FeatureGateService

**Scope:** Schema and models for the promotional grant system. Two tables (`promotional_campaigns`, `user_grants`) plus the two supporting enums. `FeatureGateService::resolveBestPaidPlan` is now `resolveBestEffectivePlan` in spirit — a UNION across active paid subscriptions and active grants, ordered by `tier_rank DESC`. Mechanism-level grant issuing (signup hooks, action listeners, referral wiring) lands in the next commits; this one is the foundation those will write to.

### Schema (2 new tables)

- `promotional_campaigns` — `slug`, `name`, `type` (one of `launch_promo` / `signup_trial` / `action_earned` / `referral` / `manual`), `plan_id` (the plan to grant), `config` (JSONB — type-specific knobs: `days_from_signup`, `trigger`, `days_inviter`/`days_invitee`, etc.), optional `starts_at` / `ends_at` for calendar windows, `is_active`, `created_by`. SoftDeletes. Index `(type, is_active)` for the lookup hot path.
- `user_grants` — `user_id`, `plan_id`, optional `campaign_id`, `source` (`launch` / `signup` / `action` / `referral` / `manual`), `granted_at`, `expires_at`, optional `reason`, optional `granted_by`. Referral mechanism uses two columns: `inviter_id` (on the invitee's row, points to whose code was used) and `referred_user_id` (on the inviter's reward row, points to who they referred). Both null for non-referral grants. Indexed on `(user_id, expires_at)` for the resolver's hot path and `(campaign_id)` for admin filtering.

### Why a two-column referral model

Idempotency was the deciding factor. A naive single `inviter_id` column would create ambiguity: when A invites both B and C, A ends up with two grant rows that look identical except for which referral triggered them. Splitting into `inviter_id` (set on the invitee row only) and `referred_user_id` (set on the inviter row only) makes the per-referral pair explicit. Idempotency keys can then be expressed precisely at the service layer:
- Invitee grant: `(user_id=B, inviter_id=A, source=referral)` — B can only redeem one code, ever.
- Inviter grant: `(user_id=A, referred_user_id=B, source=referral)` — A gets exactly one reward per unique invitee.

Uniqueness is enforced in `GrantService` (next commit) rather than as DB constraints because the keys are mechanism-specific and a partial-index approach would have bloated the migration with conditional indexes for each source type.

### Resolver change

`FeatureGateService::resolveBestPaidPlan` now performs a `UNION` between two `Plan` selects — one joined against `user_subscriptions` (status=active, ends_at>now), one joined against `user_grants` (expires_at>now) — then orders the union by `tier_rank DESC` and takes one. Paid subscriptions and grants are peers: whichever yields the higher tier wins. A user with `renter-explorer` paid + `renter-premium` granted ends up on `renter-premium`; a user with `renter-premium` paid + `renter-explorer` granted stays on `renter-premium`.

### Files NEW

- `app/Enums/CampaignType.php`, `app/Enums/GrantSource.php`
- `app/Models/PromotionalCampaign.php` — `plan()`, `creator()`, `grants()` relations; `isLive($at)` helper that combines `is_active` with the optional calendar window.
- `app/Models/UserGrant.php` — `user()`, `plan()`, `campaign()`, `inviter()`, `referredUser()` relations; `isActive($at)` helper.
- `database/factories/PromotionalCampaignFactory.php` — base state is signup-trial 30d; `launchPromo()`, `signupTrial(days)`, `actionEarned(trigger, days)`, `referral(daysInviter, daysInvitee)`, `inactive()` states.
- `database/factories/UserGrantFactory.php` — base state is signup grant 30d; `expired()` state.
- `database/migrations/2026_05_16_165613_create_promotional_campaigns_table.php`
- `database/migrations/2026_05_16_165614_create_user_grants_table.php`

### Files MODIFIED

- `app/Models/User.php` — adds `grants(): HasMany`.
- `app/Services/Subscription/FeatureGateService.php` — `resolveBestPaidPlan` now UNIONs `user_subscriptions` and `user_grants` joins.
- `tests/Feature/Subscription/FeatureGateServiceTest.php` — 4 new tests (grant-only baseline, grant beats lower-tier paid, paid beats lower-tier grant, expired grants ignored). Total in file: 16 → 20.

### Test suite

348 → 352 tests / 856 → 860 assertions, all green.

---

## [2026-05-16] Phase 11 commit #2 — FeatureGateService + User::activePlan resolver

**Scope:** The resolution layer over the schema landed in commit #1. `FeatureGateService` picks the highest-tier active plan for a user/audience pair, looks up feature pivot values, and answers two questions every call site needs: "can this user do X?" (`can()`) and "what's their numeric quota for X?" (`limit()`). Grants are not yet folded in — Phase 11.3 adds `user_grants` and updates `resolveBestPaidPlan` into a unified union. The contract is finalized here so 11.3 is purely additive.

### What landed

- `App\Services\Subscription\FeatureGateService` — registered as a container singleton (in `AppServiceProvider::register`). Two internal arrays memoize `effectivePlan()` and feature lookups per `(user, audience)` and `(plan, feature_slug)` keys, so repeated calls within a request only hit the database once. `flush()` is exposed for tests and future cache-busting flows.
- `App\Services\Subscription\FeatureGate` — thin fluent wrapper so call sites read `app(FeatureGateService::class)->for($user)->can('heatmaps')`. `defaultAudience()` picks the user's stronger-tier audience automatically when the caller doesn't specify one.
- `App\Models\User::activePlan(PlanAudience): ?Plan` — delegates to the singleton so model code can ask the simple question without injecting the service.

### Resolution rule

`resolveBestPaidPlan()` is a single join (`plans` × `user_subscriptions`) filtered by `user_subscriptions.status='active'`, `ends_at > now()`, `plans.audience = ?`, and ordered by `plans.tier_rank DESC LIMIT 1`. Soft-deleted plans and subscriptions are excluded. The `tier_rank` ordering is the load-bearing decision from this session — picking by `price DESC` would have been ambiguous on zero-priced grants (Phase 11.3) and brittle if pricing ever changed.

### Feature-value coercion

`plan_feature.value` is JSONB, so `featureValue()` runs `json_decode` once per `(plan, feature_slug)` pair, then memoizes. `can()` returns the bool verbatim for bool features and "any declared value is truthy" for non-bool features. `limit()` returns the int when stored as int, casts numeric strings to int, and returns 0 when no plan is active. Sentinel `-1` flows through `limit()` unchanged so callers (e.g. listing creation) can branch on "less than zero ⇒ unlimited."

### Why a singleton

The container singleton + internal cache combination is the simplest way to make memoization survive across resolver calls without inventing a request-scoped repository or polluting `User` with denormalized cache attributes. Tests that mutate subscriptions mid-test still see fresh results because `RefreshDatabase` resets the application between tests and each test resolves a fresh singleton from the container.

### Files NEW

- `app/Services/Subscription/FeatureGateService.php`
- `app/Services/Subscription/FeatureGate.php`
- `tests/Feature/Subscription/FeatureGateServiceTest.php` — 16 tests / 19 assertions: null-plan baseline, single-plan resolution, audience scoping, tier ordering across multiple subscriptions, expired/cancelled exclusion, `can()` on bool features (positive, missing-feature, no-plan), `limit()` on the listings counter (free=5, premium=-1, no-plan=0), in-request memoization (mutated DB still returns cached plan), `for()` fluent wrapper, `User::activePlan` delegation, and `flush()` semantics.

### Files MODIFIED

- `app/Models/User.php` — imports `PlanAudience` + `FeatureGateService`, adds `activePlan(audience): ?Plan`.
- `app/Providers/AppServiceProvider.php` — binds `FeatureGateService::class` as a singleton.

### Test suite

332 → 348 tests / 837 → 856 assertions, all green.

---

## [2026-05-16] Phase 11 commit #1 — Subscription core schema (plans, features, plan_feature, user_subscriptions)

**Scope:** Foundation layer for Phase 11. Adds plans/features/pivot/user-subscriptions tables, the four supporting PHP enums, models with relations, factories, two seeders, a 5-test schema sanity check, and auto-seed wiring in `tests/Pest.php` so subsequent Phase-11 tests can rely on the canonical six plans + sixteen features being present.

### Schema (4 new tables)

- `plans` — `audience` (agent/renter), `tier_rank` (0=Free, 1=Pro/Explorer, 2=Premium), `price`, `currency_id`, `billing_period`, `is_active`. Unique `(audience, tier_rank)` and index on `(audience, is_active)`. SoftDeletes.
- `features` — registry of feature slugs with `value_type` (bool/int/string) describing how `plan_feature.value` should be coerced.
- `plan_feature` — pivot with `jsonb` `value` column. Stores `true`, `false`, `5`, `-1` (sentinel for "unlimited"), or strings. Decision: JSON over per-type columns keeps the pivot narrow and the future-proofing free (a feature could store `{tier: "detailed"}` later without a migration). Pivot table name passed explicitly (`belongsToMany(..., 'plan_feature')`) because Laravel's alphabetical default would be `feature_plan`.
- `user_subscriptions` — `user_id`, `plan_id`, `status` (pending/active/expired/cancelled), `started_at`, `ends_at`, `cancelled_at`, `cinetpay_ref` (nullable + unique for webhook idempotency). Indexes on `(user_id, status)` and `ends_at` for the renewal-reminder command in 11.5.

### Enums (4 new)

`PlanAudience`, `BillingPeriod` (with `days()` helper used by subscription creation), `FeatureValueType`, `SubscriptionStatus`. All TitleCase per project convention; stored as strings in DB.

### Seeders

- `FeatureSeeder` — 16 canonical features covering both agent-tier capabilities (listings cap, analytics, lead management, featured placement, search priority, performance reports, response-time badge, zone coverage) and renter-tier intelligence layer (heatmaps, neighborhood scores, exit-review summaries, AI alerts, rent-trend analysis, commute overlays, find-my-neighborhood, priority alerts).
- `PlanSeeder` — six plans seeded with tentative launch prices from `plan/context.md`: Agent Free (0) / Pro (5,000) / Premium (10,000) and Renter Free (0) / Explorer (2,500) / Premium (6,000). All FCFA (XAF), monthly. Plan→feature mappings synced as JSON-encoded values.
- Both registered in `DatabaseSeeder` after `CountryCurrencyGatewaySeeder` (PlanSeeder depends on XAF currency existing) and auto-seeded by `tests/Pest.php` so factory-driven tests have plans available without explicit `$this->seed(...)`.

### Why `-1` for unlimited listings

The `max_active_listings` feature uses sentinel `-1` rather than a `string "unlimited"` so `FeatureGateService::limit()` can return `int` directly without parsing magic strings. `FeatureGateService` (next commit) will treat negative as "no cap" and clamp positive values normally.

### Why `user_subscriptions` is the paid-only table

`user_subscriptions` tracks **paid** subscriptions only. Grants live in their own `user_grants` table (next commit) because they have different lifecycle, different audit columns (campaign_id, granted_by, reason), and grants can coexist with subscriptions — `User::activePlan(audience)` picks the highest tier from the union. Keeping them in separate tables keeps each schema narrow and audit trails clean.

### Files NEW

- `app/Enums/PlanAudience.php`, `app/Enums/BillingPeriod.php`, `app/Enums/FeatureValueType.php`, `app/Enums/SubscriptionStatus.php`
- `app/Models/Plan.php`, `app/Models/Feature.php`, `app/Models/UserSubscription.php`
- `database/factories/PlanFactory.php` (with `forAgents()` / `forRenters()` states), `FeatureFactory.php`, `UserSubscriptionFactory.php` (with `expired()` / `cancelled()` states)
- `database/migrations/2026_05_16_163503_create_plans_table.php`
- `database/migrations/2026_05_16_163508_create_features_table.php`
- `database/migrations/2026_05_16_163509_create_plan_feature_table.php`
- `database/migrations/2026_05_16_163509_create_user_subscriptions_table.php`
- `database/seeders/FeatureSeeder.php`, `database/seeders/PlanSeeder.php`
- `tests/Feature/Subscription/PlanSchemaTest.php` — 5 tests / 31 assertions: tier ordering, feature pivot values, monthly billing on all plans, unique `(audience, tier_rank)` constraint, canonical feature slugs.

### Files MODIFIED

- `app/Models/User.php` — adds `subscriptions(): HasMany` relation.
- `database/seeders/DatabaseSeeder.php` — wires `FeatureSeeder` + `PlanSeeder` after `CountryCurrencyGatewaySeeder`.
- `tests/Pest.php` — adds `FeatureSeeder` + `PlanSeeder` to the auto-seed list so every `RefreshDatabase` feature test has plans available.

### Test suite

327 → 332 tests / 806 → 837 assertions, all green.

---

## [2026-05-15] Phase 14 wrap — context.md + memory sync

**Scope:** No code changes. Documentation/memory sync to close out the Phase 14 session cleanly so next session can pick up Phase 11 without re-deriving state.

### Files touched

**Memory (`C:\Users\jtuku\.claude\projects\D--laragon-www-drim-home\memory\`):**
- `MEMORY.md` — index entries refreshed for `project_implementation_progress`, `project_next_implementation_sequence`, and `project_agent_protection_mitigations` to reflect Phase 14 completion.
- `project_implementation_progress.md` — marked Phase 14 complete; Phase 11 elevated to NEXT.
- `project_next_implementation_sequence.md` — same.
- `project_agent_protection_mitigations.md` — KYC/trust/throttle marked LIVE with commit refs; no-show penalty explicitly noted as Phase-9-deferred; explanatory text rewritten to assume Phase 14 is past tense.

**Plan docs:**
- `plan/context.md` — Phase 14 wrap entry appended at the tail. Captures the commit chain, test-suite delta, what's structurally gone, what's structurally new, what's deferred, and a pre-Phase-11 reminders block for the next session.
- `plan/changelog/devLog.md` — this entry.
- `plan/changelog/prodLog.md` — no entry (no deployment-relevant changes; the wrap is descriptive only).

### Why a separate commit

The Phase 14 implementation commits already each include their own dev/prod log entries — that's per-commit changelog discipline. This entry is the session-level wrap that lives in `plan/context.md` plus the memory file refresh. Keeping it as its own commit lets the next session see "Phase 14 done" in one isolated commit rather than buried inside a code commit.

### What's next

Phase 11 — Subscriptions + Feature Gating + Trial System. Detailed plan at `C:\Users\jtuku\.claude\plans\i-have-thought-it-snoopy-marshmallow.md`. Next session can run `git log --oneline -10` and reach for the Phase 11 plan immediately.

---

## [2026-05-15] Phase 14 — Concurrent-booking throttle (final Phase 14 commit)

**Scope:** Third and final agent-protection mitigation. A renter is capped at `visits.max_concurrent_pending` visits in `PENDING` or `SCHEDULED` status. Booking past the cap returns `429 TOO_MANY_PENDING_VISITS`. Phase 14 is complete after this commit.

### Files MODIFIED

- `config/visits.php` — adds `max_concurrent_pending` (default 3, env `VISIT_MAX_CONCURRENT_PENDING`).
- `app/Services/Visit/VisitService.php`:
  - new private `assertPendingThreshold(User $renter)` method counting renter's `PENDING`/`SCHEDULED` visits and throwing `HttpResponseException` with 429 + `code: TOO_MANY_PENDING_VISITS` when at-or-over threshold.
  - `assertBookable()` now calls `assertPendingThreshold()` last (after listing-state, ownership, duplicate, and country guards).
- `tests/Feature/Visit/VisitTest.php` — adds six throttle tests.

### Why `HttpResponseException` instead of `RuntimeException`

Other domain-rule violations in `assertBookable()` (listing inactive, own listing, duplicate, country mismatch) throw `RuntimeException` and end up as 500s — the existing tests assert `assertStatus(500)`. That pattern is fine for "should never happen if the frontend is correct" cases but the throttle is different: it's a normal operational condition that clients need to detect and recover from. A dedicated 429 with a machine-parsable `code` makes the recovery flow ergonomic. The other RuntimeExceptions stay as-is — refactoring the broader pattern is out of scope for Phase 14.

### What slot a SCHEDULED visit occupies

Counted alongside PENDING. The plan's reasoning: SCHEDULED still represents the renter's claim on the agent's calendar, and a no-show on SCHEDULED hurts the agent just as much as a no-show on PENDING. CANCELLED/COMPLETED/EXPIRED/DISPUTED are terminal states and don't count.

### Test suite

321 → 327 tests / 806 assertions, all green.

### Phase 14 wrap

Seven sub-commits total (preface + 6 implementation commits):
1. `534c125` — Strategic pivot preface (docs + memory only)
2. `83efc3b` + `c74fbce` — Dismantle financial stack (the missed-staging pair)
3. `f62906d` — Drop wallet/escrow schema
4. `77e5151` — KYC gate at booking
5. `1bd4608` — Renter trust signals on agent's view
6. `<this commit>` — Concurrent-booking throttle

Test suite: 378/956 → 327/806 (51 wallet/escrow/fee-bounds tests removed; 12 new agent-protection tests added).

### What's next

Phase 11 — Subscriptions + Feature Gating + Trial System. Launch revenue floor.

---

## [2026-05-15] Phase 14 — Renter trust signals on agent's visit view

**Scope:** Second of three agent-protection mitigations. When the agent is the request's viewer, `VisitResource.renter` is enriched with `trust_score`, `completed_visits_count`, `no_show_count`, `identity_verified`. Renter view is unchanged.

### Files MODIFIED

- `app/Http/Resources/V1/VisitResource.php` — adds `renterWithTrustSignals()` helper. View detection compares `$request->user()->id` against `$this->agent_id`. The helper wraps the existing `UserResource` array with the four signal keys. `trust_score` is exposed as the model's decimal:2 string (matches `visit_fee` and the public `/trust-scores/{user}` shape); JSON encoding of floats normalizes trailing zeros (55.00 → 55) which would break agent UI parsers, so string-typed is the right choice. `no_show_count` is hard-coded `0` until Phase 9 wires the no-show mechanic; the field is published now so the contract is stable.
- `app/Services/Visit/VisitService.php` — new `renterWithTrustSignalsEagerLoader()` closure returning a relation loader that pulls `trustScore`, `latestVerification`, `profile`, plus a `completed_visits_count` aliased withCount subquery filtered by `VisitStatus::COMPLETED`. `listForUser`, `book`, `cancel`, `confirm`, and `dispute` all use this loader so every visit reaches the resource fully hydrated. Single source of truth for what an agent-facing visit needs to render.
- `app/Http/Controllers/Api/V1/Visit/VisitController.php` — `show()` switched to the new loader.
- `tests/Feature/Visit/VisitTest.php` — adds four trust-signal tests (agent sees signals on detail; renter does not on their own detail; signals present on list; null trust_score for renter with no TrustScore record).

### Why eager-load on every fetch (not just agent fetches)

Conditional eager-loading by viewer would mean two branches in every controller method plus the same in `book/cancel/confirm/dispute`. Always-load keeps it one branch, the cost is one HasOne JOIN + one HasOne subquery + one aliased COUNT — negligible at expected scale. Resource layer alone decides exposure.

### Why string trust_score (not float)

PHP encodes `(float) 55.00` as JSON `55` (no decimal point) — agent UIs parsing it as a fixed-decimal would break. The model's `decimal:2` cast already returns a string `"55.00"`; the resource passes it through unchanged. Matches how `visit_fee` is serialized (same decimal:2 → string).

### Test suite

317 → 321 tests / 795 assertions, all green.

### What's next

Task #7 of Phase 14 (final agent-protection mitigation): concurrent-booking throttle — a renter can have at most N pending visit requests at once (configurable, default 3). Returns `429 TOO_MANY_PENDING_VISITS` when exceeded.

---

## [2026-05-15] Phase 14 — KYC gate on visit booking

**Scope:** First of three agent-protection mitigations replacing escrow's safety net. The existing `verified.id` middleware (created in Phase 13) now also guards `POST /api/v1/visits`, returning `403 IDENTITY_VERIFICATION_REQUIRED` for renters without an APPROVED IdentityVerification record.

### Files MODIFIED

- `app/Http/Middleware/EnsureIdVerified.php` — adds `code: IDENTITY_VERIFICATION_REQUIRED` to the 403 response body. Additive — `message` text is unchanged, so existing consumers (`POST /api/v1/reviews`) keep working and inherit the new code field automatically.
- `routes/api.php` — applies `verified.id` middleware to `POST /api/v1/visits` only. `index/show/confirm/cancel/dispute` stay open so an unverified renter can still manage existing visits (you just can't book new ones).
- `database/factories/UserFactory.php` — adds `identityVerified()` state. Creates the user, then attaches an APPROVED `IdentityVerification` record via the existing `IdentityVerificationFactory::approved()` state. One-liner for tests that need a renter who can book.
- `tests/Feature/Visit/VisitTest.php` — 7 booking-success tests now use `User::factory()->identityVerified()->create()` for renters. Two new tests cover the gate behavior (unverified → 403, pending-verification → 403).

### Test suite

315 → 317 tests / 777 assertions, all green.

### Why no separate FormRequest::authorize() check

The middleware fires before the FormRequest even instantiates, so a redundant `authorize()` check would add a second 403 path that's harder to introspect (FormRequest's 403 is a generic `AuthorizationException` without our error code). One enforcement point, one error shape.

### What's next

Task #6 of Phase 14: expose renter trust signals (`trust_score`, `completed_visits_count`, `no_show_count`, `identity_verified`) on `VisitResource` when the resource is serialized for the agent — gives agents the info to evaluate incoming requests now that escrow no longer pre-screens.

---

## [2026-05-15] Phase 14 — Drop wallet/escrow schema

**Scope:** Five reversible migrations remove every wallet/escrow table and column from PostgreSQL, plus the orphaned `CurrencyVisitFeeBound` model + `WithinVisitFeeBounds` rule + their seeder/test. After this commit `migrate:fresh` returns a clean schema and `database-schema` confirms the financial tables are gone.

### Migrations

In dependency-safe order:
1. `2026_05_15_120547_drop_escrow_columns_and_currency_from_visits` — drops the `[status, escrow_deadline_at]` index first, then `escrow_status`, `escrow_deadline_at`, and the `currency_id` FK column.
2. `2026_05_15_120548_drop_payment_transactions_table` — drops the table (model already removed in commit `83efc3b`).
3. `2026_05_15_120549_drop_wallet_transactions_table` — drops the append-only ledger.
4. `2026_05_15_120550_drop_wallets_table` — only safe after the two FK-dependent tables above are gone.
5. `2026_05_15_120551_drop_currency_visit_fee_bounds_table` — bounds enforcement retired (visit_fee informational).

Each `down()` recreates the table/column with its cumulative pre-drop schema (final post-Phase-5.5 shape, not the original create migration). Tested with `migrate:rollback --step=5` followed by `migrate` — clean round-trip.

### Files DELETED (code)

- `app/Models/CurrencyVisitFeeBound.php`
- `app/Rules/WithinVisitFeeBounds.php`
- `database/seeders/CurrencyVisitFeeBoundSeeder.php`
- `tests/Feature/Seeders/CurrencyVisitFeeBoundSeederTest.php`
- `tests/Feature/Visit/VisitFeeBoundsTest.php`

### Files MODIFIED

- `app/Models/Visit.php` — drops `currency_id` from fillable + PHPDoc + the `currency()` BelongsTo relationship.
- `app/Services/Visit/VisitService.php` — `book()` no longer copies `currency_id` from the listing into the new Visit.
- `app/Http/Resources/V1/VisitResource.php` — drops `currency` field and the implicit `loadMissing('currency')`.
- `app/Models/Currency.php` — drops `visitFeeBounds()` HasOne relation and its now-unused `HasOne` import.
- `app/Http/Requests/Listing/StoreMarketActivityRequest.php` — `visit_fee` rule becomes `['required', 'numeric', 'min:0']` (was `['required', 'numeric', new WithinVisitFeeBounds(...)]`).
- `app/Http/Requests/Listing/UpdateMarketActivityRequest.php` — same.
- `database/seeders/DatabaseSeeder.php` — drops `CurrencyVisitFeeBoundSeeder` from the `run()` list.
- `database/factories/VisitFactory.php` — drops `currency_id` default and the unused `Currency` import.
- `tests/Pest.php` — drops `CurrencyVisitFeeBoundSeeder` from auto-seed list and the corresponding import.

### Test suite

321 → 315 tests / 772 assertions, all green (6 fee-bounds tests removed; suite shrinks again on schema cleanup).

### Verification done

- `php artisan migrate:fresh --seed --no-interaction` succeeds end-to-end.
- `php artisan migrate:rollback --step=5 --no-interaction` rolls back the five new migrations cleanly.
- `php artisan migrate --no-interaction` re-applies them.
- `php artisan test --compact` green.

### What's next

Task #5 of Phase 14: hard KYC gate at booking time — `BookVisitRequest` rejects users without `identity_verified=true` and returns `403 IDENTITY_VERIFICATION_REQUIRED`.

---

## [2026-05-15] Phase 14 — Dismantle financial stack + reduce Visit to pure scheduling

**Scope:** Strip out the wallet/escrow/booking-payment infrastructure entirely. Visit booking becomes pure scheduling — `visit_fee` is informational metadata, no funds move through the platform. Single atomic commit so the test suite stays green; tables stay intact and get dropped in the next commit (Task #2: schema drop).

### What was deleted

**Services:**
- `app/Services/Wallet/WalletService.php`
- `app/Services/Wallet/PaymentService.php` (CinetPay HTTP adapter — Phase 11 will rebuild a slim subscription-only PaymentService from the git-history shape)
- `app/Services/Visit/EscrowService.php`
- `app/Services/Visit/BookingPaymentService.php`

**Models:**
- `app/Models/Wallet.php`, `app/Models/WalletTransaction.php`
- `app/Models/PaymentTransaction.php` (Phase 11 will recreate with `subscription_charge` semantics)

**HTTP layer:**
- `app/Http/Controllers/Api/V1/Wallet/WalletController.php`
- `app/Http/Controllers/Api/V1/Wallet/PaymentWebhookController.php`
- `app/Http/Requests/Wallet/{TopUp,Withdrawal,TransactionHistory}Request.php`
- `app/Http/Resources/V1/{Wallet,WalletTransaction,PaymentTransaction}Resource.php`

**Enums (with `VisitStatus::AWAITING_PAYMENT` case also removed):**
- `app/Enums/WalletTransactionType.php`
- `app/Enums/EscrowStatus.php`
- `app/Enums/BookingPaymentMethod.php`
- `app/Enums/PaymentMethod.php`
- `app/Enums/PaymentStatus.php`

**Commands:**
- `app/Console/Commands/CancelAbandonedBookingPayments.php`
- `app/Console/Commands/ProcessEscrowDeadlines.php`

**Tests:**
- `tests/Feature/Wallet/{WalletTest,PerCurrencyWalletTest}.php`
- `tests/Feature/Models/WalletTest.php`

**Factories:**
- `database/factories/{Wallet,WalletTransaction,PaymentTransaction}Factory.php`

### What was reduced

- **`VisitService`** — `book()` is pure scheduling + chat-thread bootstrap (no payment method, no escrow hold). `cancel/confirm/dispute` keep state-machine semantics minus escrow side effects. Reputation-event side effects land in Phase 9.
- **`VisitController`** — no longer injects `BookingPaymentService`; `store()` returns `{ data: <visit>, message }` (Phase 5.6's `{ data: { visit, payment }, message }` envelope is gone).
- **`BookVisitRequest`** — drops `payment_method` and `return_url` fields.
- **`VisitResource`** — drops `escrow_status` and `escrow_deadline_at`.
- **`Visit` model** — drops `EscrowStatus` cast, fillable for `escrow_status` / `escrow_deadline_at`, and the `walletTransactions()` relationship. Columns still in DB until Task #2 migration; they sit ignored.
- **`User` model** — drops `wallets()` and `defaultWallet()`. `HasMany` import no longer needed for wallet relation but still used by 10+ other relations.
- **`TrustScore` model** — drops `isEscrowRevoked()` (no escrow to gate).
- **`config/visits.php`** — drops `escrow_deadline_hours` and `payment_timeout_minutes`. Only `max_schedule_days` survives.
- **`config/trust.php`** — drops `gates.escrow_revoked` (no escrow to revoke).
- **`VisitFactory`** — drops all escrow-status states; keeps lifecycle states (`pending`, `scheduled`, `agentConfirmed`, `renterConfirmed`, `bothConfirmed`, `cancelled`, `disputed`). `pastDeadline`/`pastDeadlineAgentConfirmed` states removed (reputation-deadline logic lands in Phase 9).
- **`UserFactory`** — drops `withWallet()` state and the `Wallet` / `Currency` imports it pulled in.
- **`routes/api.php`** — drops `Wallet` controller imports, `/api/v1/wallet/*` routes, `/api/v1/payments/webhook` route, `'wallet'` from the `/user` eager-load list.
- **`routes/console.php`** — drops both `escrow:process-deadlines` and `visits:cancel-abandoned-payments` schedules. Only `geoip:update` remains.
- **`tests/Feature/Visit/VisitTest.php`** — rewritten for pure-scheduling flow (booking, cancel, confirm, dispute, list, filter, validation). No wallet, no escrow, no gateway-flow tests.
- **`tests/Feature/Factories/UserFactoryTest.php`** — drops the two `withWallet` factory tests.
- **`tests/Feature/Models/UserTest.php`** — drops the `wallets()` relationship test.
- **`tests/Feature/Review/TrustScoreTest.php`** — drops the `isEscrowRevoked` assertion.
- **`tests/Pest.php`** — comment refreshed (wallet no longer in the factory dependency story).
- **`app/Services/Auth/AuthService.php`** + **`SocialAuthService.php`** — drops stale "wallets are not pre-created" comments.

### What stayed deliberately

- **`payment_transactions`, `wallets`, `wallet_transactions`, `currency_visit_fee_bounds` tables** — present in DB but unreferenced. Dropped in the next commit (Task #2: schema drop).
- **`visits.escrow_status`, `escrow_deadline_at`, `currency_id`** columns — same story. `escrow_status` is nullable so factory rows just leave it `NULL`; `currency_id` is NOT NULL with FK and is still populated from the listing's currency.
- **`market_activities.visit_fee`** — kept as informational display field (will be flagged as informational in Phase 9 once the agent UI surfaces it as "this agent typically charges X — paid offline").
- **`PaymentGatewayResolver`, `CountryInferenceService`** — both keep working; Phase 11 will reuse them for localized subscription pricing.
- **`currencies`, `countries`, `country_currency`, `payment_gateways`, `country_currency_gateway`** — still seeded; needed for subscription audience routing.

### Test suite

378 tests → 321 tests / 788 assertions, all green. Suite will grow again starting in Task #6 (KYC gate) and continuing through Phase 11.

### Why this was one big commit (not the planned split)

The original Phase 14 outline had this as two commits: (a) delete the wallet HTTP+service code, (b) reduce `VisitService` to pure scheduling. But `VisitService` injects `EscrowService` and `BookingPaymentService` and `VisitFactory` uses `EscrowStatus`, so any partial deletion leaves the test suite red between commits. One atomic commit keeps `git bisect` clean and matches the "always commit green" working norm. The remaining six Phase-14 commits stay individually atomic and small.

### What's next

Task #2 of Phase 14: drop the wallet/escrow schema via reversible migrations — `wallets`, `wallet_transactions`, `payment_transactions`, `currency_visit_fee_bounds` tables and `visits.{escrow_status,escrow_deadline_at,currency_id}` columns.

---

## [2026-05-15] Strategic pivot — preface to Phase 14 (Financial Restructure)

**Scope of this entry:** No code changes — this is a session-decisions checkpoint that frames the upcoming Phase 14 commits. Memory + `plan/context.md` updated to reflect the strategic pivot from Posture 1 (closed-loop wallet) to Pure SaaS (Alternative A). All wallet/escrow/visit-fee processing infrastructure is being dismantled in subsequent commits.

### Decisions ratified this session

1. **Pure SaaS architecture (Alternative A)** — platform never touches transactional money. Revenue comes only from subscriptions / featured listings / B2B data / verification badges paid TO US for OUR software.
2. **D3 cancelled** — no wallet to refund and no escrow accrual to pay out.
3. **Phase 14 inserted as next mini-phase** — financial restructure: dismantle wallet/escrow code, repurpose CinetPay for direct subscription charges, add three agent-protection mitigations (KYC gate at booking, trust signals on agent's incoming-request view, concurrent-booking throttle).
4. **Phase 11 moved to second-next** — subscriptions become the launch revenue floor, not a later add-on.
5. **Trial-grant system designed** for Phase 11 — 4 mechanisms (launch calendar promo, per-user signup trial, action-earned, referral) + manual grants, all admin-toggleable from day one. Soft paywall with 7-day grace.

### Why this happened

User consulted attorneys about the Cameroonian regulatory environment. Even technically-compliant practices leave attack surface for bad-faith actors (corrupt agents at COBAC, tax authority, judiciary, competitors). Posture 1 was sound for good-faith regulators but doesn't structurally prevent bad-faith weaponization. The pivot makes the platform structurally incapable of being framed as a financial intermediary.

### Files touched in this commit

**Memory (`C:\Users\jtuku\.claude\projects\D--laragon-www-drim-home\memory\`):**
- `MEMORY.md` — index refreshed, obsolete entries replaced
- `project_regulatory_posture.md` — replaced (Posture 1 → Pure SaaS)
- `project_implementation_progress.md` — phase queue rewritten, D3 cancelled
- `project_next_implementation_sequence.md` — new order: 14 → 11 → 9 → 10 → 12
- `project_pending_discussions.md` — D3 marked CANCELLED
- `project_phase6_plan.md` — marked HISTORICAL (escrow being dismantled)
- `project_trial_grant_system.md` — NEW (Phase 11 design contract)
- `project_agent_protection_mitigations.md` — NEW (KYC + trust + throttle replacement for escrow safety net)

**Plan docs:**
- `plan/context.md` — Strategic pivot session appended at the tail
- `plan/changelog/devLog.md` — this entry
- `plan/changelog/prodLog.md` — preface entry for Phase 14 deployment guidance

### What's next

Task #2 of Phase 14: dismantle wallet HTTP + service code (delete `app/Services/Wallet/`, wallet routes, `Wallet`/`WalletTransaction` models, `WalletTransactionType` enum, related tests). Code-only — table drops happen in a later task once nothing references them.

---

## [2026-05-14] Phase 5.6 — Booking via gateway

**Scope:** Lets renters fund a visit booking directly through the country-resolved payment gateway in a single user-perceived action, instead of having to top up the wallet first and then book. Maintains the closed-loop wallet posture (Pattern A: gateway → wallet credit → atomic escrow debit). Adds a payment state machine on the Visit (`awaiting_payment` → `pending`/`paid`), abandoned-payment cleanup, and a uniform booking response envelope.

### Decisions made this session

1. **Payment-method enum is `wallet` / `gateway`** (abstract), not `wallet` / `cinetpay`. Lets PaymentGatewayResolver pick the actual gateway per country without changing the API contract when a second gateway is added.
2. **Default `payment_method = wallet`** when omitted — clients not yet updated for Phase 5.6 keep working unchanged.
3. **30-minute payment timeout** via `VISIT_PAYMENT_TIMEOUT_MINUTES`. Tracks typical CinetPay session lifetime.
4. **Booking response is always `{data: {visit, payment?}}`**. Same shape for both paths; `payment` is null on wallet, populated `{url, transaction_uuid, expires_at}` on gateway.

### Schema changes (1 migration)

`2026_05_14_155520_add_purpose_and_visit_id_to_payment_transactions`:
- `payment_transactions.purpose` — string(32) NOT NULL default `'topup'` — distinguishes plain wallet top-ups from booking-funding payments
- `payment_transactions.visit_id` — nullable FK to `visits.id` (restrictOnDelete) — set on `purpose=visit_booking` rows so the webhook can find the awaiting Visit

Reversible. No data backfill needed (default 'topup' covers existing rows).

### Domain layer

- **`VisitStatus::AWAITING_PAYMENT`** — new case for visits whose payment is still in flight at the gateway. Slots before `PENDING` in the lifecycle.
- **`BookingPaymentMethod`** — new enum (`wallet`/`gateway`) with `label()` for UI surfacing.
- **`PaymentTransaction::PURPOSE_TOPUP` / `PURPOSE_VISIT_BOOKING`** class constants. `visit()` BelongsTo added.

### Service layer

- **New `App\Services\Visit\BookingPaymentService`** — public entry point for booking. Methods:
  - `book(User, array): {visit, payment?}` — runs preconditions (active listing, not own, no duplicate, same country), branches by `payment_method`
  - `settle(PaymentTransaction)` — called from inside `PaymentService::handleWebhook`'s DB transaction, debits the freshly-credited amount into escrow and flips the Visit to `PENDING/PAID`. Idempotent: re-checks the visit status under `lockForUpdate` and no-ops if already settled or cancelled.
  - `cancelAbandoned(Visit)` — flips an `AWAITING_PAYMENT` visit to `CANCELLED` and marks the linked PaymentTransaction `CANCELLED`. Used by both the cleanup command and `VisitService::cancel`.
- **`VisitService::book` removed** — replaced by `BookingPaymentService::book`. `VisitService` is now lifecycle-only (cancel/confirm/dispute/list). `cancel` gained an early branch for `AWAITING_PAYMENT` that delegates to `cancelAbandoned`.
- **`PaymentService`**:
  - New `initializeVisitBookingPayment(User, Visit, ?returnUrl): {payment_url, payment_transaction_id}` — creates a PaymentTransaction with `purpose=visit_booking` and `visit_id` set, dispatches the CinetPay /payment call.
  - Extracted private `dispatchCinetPayPayment(...)` helper shared between the top-up and booking flows (the CinetPay HTTP call lived inline in `initializeCinetPayTopUp` before).
  - `handleWebhook` now routes to `BookingPaymentService::settle` after the wallet credit when `purpose=visit_booking`. Constructor injects `Container` to lazy-resolve BookingPaymentService and break the dependency cycle.

### HTTP layer

- **`BookVisitRequest`** — adds optional `payment_method` (enum) and `return_url` (URL, ≤2048 chars). Default null → wallet at the service layer.
- **`VisitController::store`** — calls `BookingPaymentService::book` and returns the new `{data: {visit, payment}}` envelope.

### Console / scheduler

- **New `visits:cancel-abandoned-payments`** artisan command — finds visits in `AWAITING_PAYMENT` older than `config('visits.payment_timeout_minutes')`, calls `cancelAbandoned` on each. Reports count.
- Scheduled in `routes/console.php` to run every 5 minutes with `withoutOverlapping`.

### Config

- `config/visits.php` adds `payment_timeout_minutes` (env `VISIT_PAYMENT_TIMEOUT_MINUTES`, default 30).

### Tests (+7)

In `tests/Feature/Visit/VisitTest.php`:
- existing wallet-booking test updated for the new `data.visit.*` envelope path
- `books via gateway returns awaiting_payment visit and a payment block` — `Http::fake` stubs CinetPay /payment, asserts response envelope, payment block shape, processing-status PaymentTransaction
- `settle flips awaiting_payment to pending/paid` — direct service test with pre-credited wallet (mimics handleWebhook's order)
- `settle is idempotent on a second invocation` — re-fired webhook scenario
- `settle no-ops when the visit was already cancelled` — late webhook arrives after cleanup; wallet credit stands, visit stays cancelled
- `cancels an awaiting_payment visit without touching escrow` — renter-initiated cancel of an AWAITING_PAYMENT visit; PaymentTransaction marked CANCELLED
- `cleanup command cancels visits past the payment timeout` — covers stale + fresh + non-AWAITING_PAYMENT triage
- `rejects an invalid payment_method value` — 422 on enum miss

**Suite status: 378 tests / 956 assertions, all green** (up from 371/926).

### Edge cases handled

- **Late webhook after cleanup** — `settle` finds the Visit no longer in `AWAITING_PAYMENT` and silently returns. The wallet credit from `handleWebhook` stands; the renter ends up with the topped-up amount on their wallet, refundable via Posture-1 closed-loop refund (Phase D3).
- **Re-fired webhook** — covered by both PaymentService's existing `lockForUpdate` + status idempotency AND `BookingPaymentService::settle`'s status re-check inside the visit lock.
- **Concurrent cleanup vs. webhook** — both take `lockForUpdate` on the Visit. Whichever wins flips the status; the loser sees the new status and no-ops.
- **Booking attempt while AWAITING_PAYMENT exists** — `assertBookable` rejects (AWAITING_PAYMENT is not in the "considered finished" status list, so it counts as an active visit).
- **CircularDI** — `BookingPaymentService` injects `PaymentService` (for the gateway path), and `PaymentService::handleWebhook` calls `BookingPaymentService::settle`. Resolved by injecting `Container` into PaymentService and lazy-resolving BookingPaymentService inside `handleWebhook`.

### Files created/updated this session

**New:**
- `app/Services/Visit/BookingPaymentService.php`
- `app/Enums/BookingPaymentMethod.php`
- `app/Console/Commands/CancelAbandonedBookingPayments.php`
- `database/migrations/2026_05_14_155520_add_purpose_and_visit_id_to_payment_transactions.php`

**Modified:**
- `app/Enums/VisitStatus.php` (+AWAITING_PAYMENT)
- `app/Models/PaymentTransaction.php` (+visit relation, purpose constants)
- `app/Services/Wallet/PaymentService.php` (split CinetPay HTTP into dispatch helper, add booking-purpose method, route webhook to settle)
- `app/Services/Visit/VisitService.php` (remove book, lifecycle-only, awaiting-payment cancel branch)
- `app/Http/Controllers/Api/V1/Visit/VisitController.php` (use BookingPaymentService, new envelope)
- `app/Http/Requests/Visit/BookVisitRequest.php` (+payment_method, +return_url)
- `config/visits.php` (+payment_timeout_minutes)
- `routes/console.php` (schedule cleanup every 5 min)
- `tests/Feature/Visit/VisitTest.php` (regression + 7 new cases)

### Next session entry point

Phase 5.6 closed. Next is **D3 — Agent earnings payout + renter refund** (rescoped per Posture 1): drop generic withdrawal, build `agent_earnings` ledger, `AgentPayoutService` (CinetPay disbursement, status polling, refund-on-failure), `RefundService` (renter unused-balance refund-to-original-method).

---

## [2026-05-14] Phase 5.5 Commit C — Country inference + listing geo-fence + register flow

**Scope:** Third and final commit of Phase 5.5. Adds phone + IP based country inference at registration, geo-fences public listing discovery (search + map) to the viewer's country, and rejects cross-country bookings at the service layer. Closes the country-context story: every signed-up user lands in a country, every listing surface respects it.

### Decisions made this session

1. **Geo-fence applies to `index` + `map` only**, not `show` — direct-UUID share links must keep working across countries. UUIDs are unguessable so there's no info-leak risk in returning a single listing across borders; the actual booking is what gets blocked downstream.
2. **Cross-country booking reject lives in `VisitService::book`** as a `RuntimeException`, matching the existing rejection patterns (own-listing, inactive, duplicate). Keeps domain rules in the service rather than splitting them between the FormRequest and the service.
3. **`requires_country_confirmation` fires only when the IP path resolved the country** — phone-derived answers are high confidence (libphonenumber is authoritative on prefix → region), and the silent `default → CM` fallback shouldn't surprise the user with a confirmation prompt.

### Packages installed

- `giggsey/libphonenumber-for-php:^9.0` — phone number parsing for country inference. Already pulled `geoip2/geoip2:^3.3` in Commit A.

### Domain / service layer

- **New** `App\Services\Country\CountryInferenceService` — orchestrates four signals in priority order: explicit `country_iso_code` → phone (libphonenumber → region code → `Country::firstWhere('iso_code', ...)`) → IP (MaxMind `Reader::country()` → ISO code → Country) → CM default. Each level returns null on miss and falls through to the next.
- **New** `App\Services\Country\CountryInferenceResult` — readonly DTO carrying `{Country country, string source}` plus a `requiresConfirmation()` predicate that's true only when `source === 'ip'`.
- **`AppServiceProvider::register`** now binds `GeoIp2\Database\Reader` as a singleton via a factory that throws `RuntimeException` if `config('geoip.database_path')` is missing or doesn't exist. The inference service catches that and falls back, so a fresh deploy without `php artisan geoip:update` still allows registration via phone or default.
- **`AuthService`**: dropped `private resolveCountry()`. Constructor now injects `CountryInferenceService`. `register()` accepts a new `?string $ip` arg and returns a third array key `requires_country_confirmation: bool`.
- **`VisitService::book`**: after the duplicate-visit check it now loads `$renter->profile` and rejects when `profile->country_id !== $listing->country_id`. The check is skipped if the renter has no profile (defensive — shouldn't happen post-Commit-B) or the listing has no country_id (also shouldn't happen post-Commit-B).
- **`ListingService::search` + `mapPins`** both gained an `?int $countryId = null` second parameter that adds a `where('country_id', $countryId)` filter when non-null. Null means "no geo-fence" — only the controller, never a caller from the API, decides to pass null.

### HTTP layer

- **`AuthController::register`** passes `$request->ip()` into the service and includes `requires_country_confirmation` in the 201 JSON response next to `token` and `token_type`.
- **`ListingController`** gained a `CountryInferenceService` constructor dep and a private `resolveGeoFenceCountryId(Request): ?int` helper. The helper resolves the sanctum guard explicitly (`Auth::guard('sanctum')->user()`) since the public listing routes don't run auth middleware, so `$request->user()` returns null even when a valid bearer token is present.
- **`RegisterRequest`**: comment on `country_iso_code` rewritten to describe the new inference contract; rule itself unchanged (still optional, still must match an `is_active = true` country).

### Tests (+17 new)

- `tests/Feature/Country/CountryInferenceServiceTest.php` — 11 cases: explicit / phone (national + international format) / IP fallback / IP throws / default / explicit wins over phone+IP / phone wins over IP / unparseable phone / inactive-country phone / inactive-country explicit override
- `tests/Feature/Auth/AuthTest.php` — 4 new cases: default registration sets `requires_country_confirmation=false`, phone-inferred sets false, IP-inferred sets true, explicit override always sets false
- `tests/Feature/Listing/ListingTest.php` — 5 new cases: auth non-admin geo-fenced to profile country, admin sees all, guest geo-fenced via IP, guest unfenced when IP can't resolve, `show` unaffected
- `tests/Feature/Visit/VisitTest.php` — 1 new case: cross-country booking rejected, renter wallet untouched
- All tests use a tiny anonymous-class double for the GeoIP `Reader` bound via `app()->instance()` so the suite never needs a real `.mmdb` on disk.

**Suite status: 371 tests / 926 assertions, all green** (up from 350/878).

### Edge cases handled

- libphonenumber's lenient parser would happily accept `"+237not-a-phone"` as a bare country code with empty NSN. `CountryInferenceService::normalizePhone` now rejects any phone that contains no digit characters before handing off to libphonenumber.
- A valid phone number (e.g. US `+14155552671`) for a country we don't operate in yet (no `is_active=true` row) returns null from the phone path and falls through to IP/default — we don't silently land a user in an unsupported country.

### Pre-Phase-5.6 follow-ups (frontend coordination)

- Register response now carries a top-level `requires_country_confirmation` boolean. When true, the post-signup flow should show a country selector with the inferred country pre-selected.
- Phone fields at signup (`phone`, `phone_code`) — already present in the schema — should be moved earlier in the form if they aren't already, since they shift inference from low-confidence IP to high-confidence phone.

### Files created/updated this session

**New:**
- `app/Services/Country/CountryInferenceService.php`
- `app/Services/Country/CountryInferenceResult.php`
- `tests/Feature/Country/CountryInferenceServiceTest.php`

**Modified:**
- `app/Providers/AppServiceProvider.php` (Reader singleton binding)
- `app/Services/Auth/AuthService.php` (inject inference, drop resolveCountry, return confirmation flag)
- `app/Http/Controllers/Api/V1/Auth/AuthController.php` (pass IP, surface flag)
- `app/Http/Requests/Auth/RegisterRequest.php` (comment refresh)
- `app/Services/Listing/ListingService.php` (countryId filter on search + mapPins)
- `app/Http/Controllers/Api/V1/Listing/ListingController.php` (resolve geo-fence country)
- `app/Services/Visit/VisitService.php` (cross-country reject)
- `tests/Feature/Auth/AuthTest.php`
- `tests/Feature/Listing/ListingTest.php`
- `tests/Feature/Visit/VisitTest.php`
- `composer.json` / `composer.lock` (libphonenumber)

### Next session entry point

Phase 5.5 is now complete. Next is **Phase 5.6 — Booking via gateway** (`awaiting_payment` Visit state, top-up-then-debit atomic via webhook, abandoned-payment cleanup). Design notes already captured in `project_next_implementation_sequence.md`.

---

## [2026-04-27] Phase 5.5 Commit B — Wallet refactor + market_activities currency/country/visit_fee + profiles country_id

**Scope:** Second of three commits for Phase 5.5. Threads currency + country context through the existing wallet, payment, visit, and listing domains. After this commit every fee and balance carries explicit currency context — no more hardcoded `'XAF'` literals or global `config('visits.fee')` reads. D2 (agent-set per-listing visit fee with platform-enforced bounds) is now live.

### Decisions made this session

1. **Wallet auto-creation at signup is dropped** — `WalletService::getOrCreateWallet(User, Currency)` is the single entry point, called lazily by `PaymentService` on first top-up and by `VisitService` on first booking. Auth no longer knows about currency. Why: cleanest decoupling and matches the post-Commit-C flow where countries are inferred lazily anyway.
2. **Visit fee is server-only at booking** — renter does NOT submit `visit_fee` in the booking request. Server reads `market_activity.visit_fee`, copies onto the new Visit, holds escrow. Why: matches existing API patterns (renter never sends prices), smaller diff, mid-edit race is rare and recoverable via dispute flow (Phase 9).
3. **Dual payment path (book via CinetPay) deferred to a new Phase 5.6 mini-phase** between Commit C and D3. Today renters with empty wallets can already top up via CinetPay then book — the unified UX needs careful design (`awaiting_payment` Visit state, atomic webhook-driven escrow hold) and is its own focused commit.

### Schema changes (6 migrations, all idempotent + reversible)

- `2026_04_27_100000_add_currency_id_to_wallets` — nullable FK + defensive XAF backfill
- `2026_04_27_100001_migrate_wallets_to_per_currency_unique` — drop unique on `user_id`, add unique `[user_id, currency_id]`, set `currency_id` NOT NULL, drop string `currency`
- `2026_04_27_100002_add_country_currency_visit_fee_to_market_activities` — three new columns NOT NULL with backfill, drop string `currency`
- `2026_04_27_100003_add_country_id_to_profiles` — `country_id` FK NOT NULL with backfill to CM
- `2026_04_27_100004_add_currency_id_to_payment_transactions` — same pattern (consistency: every monetary row carries `currency_id`)
- `2026_04_27_100005_add_currency_id_to_visits` — same pattern

NOT NULL flips use raw `ALTER TABLE ... SET NOT NULL` so no `doctrine/dbal` dependency. Each migration has a clean `down()` that reverses both the column drops and the constraint changes.

### Domain layer

- `User::wallet(): HasOne` → `User::wallets(): HasMany` (one wallet per currency); `User::defaultWallet(): ?Wallet` resolves through `profile.country.default_currency_id`
- `Wallet`: `currency` string → `currency_id` FK; new `currency()` BelongsTo
- `MarketActivity`: new `currency_id`, `country_id`, `visit_fee` columns; new `currency()`, `country()` relationships; `visit_fee` cast to `decimal:2`
- `Profile`: new `country_id` FK + `country()` relationship
- `Visit`: `currency` string → `currency_id` FK + `currency()` BelongsTo
- `PaymentTransaction`: `currency` string → `currency_id` FK + `currency()` BelongsTo

### Service layer

- **New** `App\Services\Payment\PaymentGatewayResolver::resolve(Country, Currency): PaymentGateway` — single source of truth for "which gateway processes this tuple"; queries `country_currency_gateway` pivot, prefers `is_default = true`, throws `NoGatewayConfiguredException` on miss
- **New** `App\Exceptions\Payment\NoGatewayConfiguredException` (renders 422 `NO_GATEWAY_CONFIGURED { country, currency }`, mirroring the `EmailAlreadyExistsException` pattern)
- `WalletService::getOrCreateWallet(User, Currency)` — currency now mandatory; idempotent on `[user_id, currency_id]`. Same for `getBalance`.
- `PaymentService::initializeTopUp(User, Currency, array)` — currency now explicit; resolves gateway via `PaymentGatewayResolver::resolve($user->profile->country, $currency)`; dispatches on resolved gateway code (`match` on `$gateway->code` with CinetPay implementation extracted to `initializeCinetPayTopUp`); customer_country derived from `$user->profile->country->iso_code`
- `VisitService::book` — drops `config('visits.fee')` and `config('visits.currency')`; reads `visit_fee` and `currency_id` directly from `$marketActivity` and copies onto the Visit
- `EscrowService::release/refund` — pass the visit's currency to `getOrCreateWallet` so agent and renter wallets are auto-provisioned in the visit currency on the first cross-party operation
- `AuthService::register` — accepts `country_iso_code`, threads through to profile creation; **no longer creates a wallet** at signup; new private `resolveCountry($isoCode)` helper defaults to CM until Commit C wires inference
- `SocialAuthService::createUserFromSocial` — same: drops wallet pre-creation; defaults profile country to CM via new `defaultCountry()` helper

### Request/resource layer

- `RegisterRequest` — adds optional `country_iso_code` (size:2, must be active in `countries` table)
- `StoreMarketActivityRequest` — adds **required** `currency_iso_code`, `country_iso_code`, `visit_fee`; auto-fills missing iso codes from the agent's profile country in `prepareForValidation`; new `resolved()` method returns the `validated()` payload with iso codes swapped for FK ids
- `UpdateMarketActivityRequest` — `sometimes` variants of the same fields with the same `resolved()` indirection
- **New** `App\Rules\WithinVisitFeeBounds` — custom validation rule that checks the fee is between `currency_visit_fee_bounds.min_fee` and `max_fee` for the resolved currency; fails with the literal string `VISIT_FEE_OUT_OF_BOUNDS` so the frontend can branch on a code rather than parse a message
- **New** `App\Http\Resources\V1\CurrencyResource` — small reusable resource: `{ iso_code, symbol, decimal_places }`
- `WalletResource`, `MarketActivityResource`, `VisitResource`, `PaymentTransactionResource` — all expose `currency` as a `CurrencyResource` object (was a string); `MarketActivityResource` adds `country: { iso_code, name }` and `visit_fee`
- `UserResource` — drops the `wallet` block (no longer auto-loaded; clients fetch via `/wallet/balance`); `profile` block now exposes `country: { iso_code, name }` when loaded
- `WalletController` — new private `resolveCurrency(User)` helper reads through `profile.country.defaultCurrency`; all 4 endpoints (`balance`, `transactions`, `topUp`, `withdraw`) operate on the user's default-currency wallet
- `ListingService::mapPins` — joins `currencies` to expose `iso_code as currency` (the column it was selecting was dropped)

### Config + factory + test infra

- `config/visits.php` — removed `fee` and `currency` keys (DB-driven now); `max_schedule_days` and `escrow_deadline_hours` retained
- `WalletFactory` / `MarketActivityFactory` / `ProfileFactory` / `VisitFactory` / `PaymentTransactionFactory` — all updated to resolve `currency_id` / `country_id` from seeded reference data; new `forCurrency(Currency)` / `inCountry(Country)` / `withVisitFee(float)` states
- `UserFactory::configure()` — auto-creates a `Profile` (with default CM country) after every user creation, so existing tests that don't explicitly create a profile keep working; new `inCountry(Country)` state for cross-country test scenarios
- `tests/Pest.php` — global `pest()->beforeEach(...)` seeds reference tables (currencies, countries, gateways, pivots, fee bounds) for every Feature test that opts into `RefreshDatabase`. All seeders are idempotent (`updateOrCreate`) so this is safe to run on every test.

### Tests

**New (17 tests across 4 files)**
- `tests/Feature/Wallet/PerCurrencyWalletTest.php` (5) — lazy creation, multi-currency holdings, unique constraint, defaultWallet resolution
- `tests/Feature/Payment/PaymentGatewayResolverTest.php` (4) — happy path for all 6 CEMAC, miss path, inactive-gateway-rejection
- `tests/Feature/Visit/VisitFeeBoundsTest.php` (4) — below-min, above-max, default-pass, missing-required
- `tests/Feature/MarketActivity/CurrencyContextTest.php` (4) — persistence, resource shape, profile-country fallback, inactive-currency rejection

**Existing tests updated**
- `tests/Feature/Wallet/WalletTest.php` — currency assertions become `data.currency.iso_code`
- `tests/Feature/Models/WalletTest.php` — `currency` is now an object, not a string; fillable list updated
- `tests/Feature/Models/UserTest.php` — `wallet()` HasOne → `wallets()` HasMany
- `tests/Feature/Visit/VisitTest.php` — `$user->wallet->fresh()` → `$user->wallets()->first()`
- `tests/Feature/Factories/UserFactoryTest.php` — same
- `tests/Feature/Listing/ListingTest.php` — listing creation requests include `visit_fee`; assertions check the new currency/country object shape

### Test suite

333 → 350 tests, 821 → 878 assertions, all green. Pint clean.

### Files created

- 6 migrations under `database/migrations/2026_04_27_100000-100005`
- `app/Services/Payment/PaymentGatewayResolver.php`
- `app/Exceptions/Payment/NoGatewayConfiguredException.php`
- `app/Rules/WithinVisitFeeBounds.php`
- `app/Http/Resources/V1/CurrencyResource.php`
- 4 test files under `tests/Feature/{Wallet,Payment,Visit,MarketActivity}/`

### Files modified

- Models: `User`, `Wallet`, `Profile`, `MarketActivity`, `Visit`, `PaymentTransaction`
- Services: `Wallet/WalletService`, `Wallet/PaymentService`, `Visit/VisitService`, `Visit/EscrowService`, `Auth/AuthService`, `Auth/SocialAuthService`, `Listing/ListingService`
- Requests: `Auth/RegisterRequest`, `Listing/StoreMarketActivityRequest`, `Listing/UpdateMarketActivityRequest`
- Resources: `WalletResource`, `MarketActivityResource`, `VisitResource`, `PaymentTransactionResource`, `UserResource`
- Controllers: `Wallet/WalletController`, `Auth/AuthController`, `Listing/ListingController`
- Factories: `WalletFactory`, `MarketActivityFactory`, `ProfileFactory`, `VisitFactory`, `PaymentTransactionFactory`, `UserFactory`
- Config: `config/visits.php`
- Test infra: `tests/Pest.php`, 6 existing test files

### Implementation notes worth keeping

- **Postgres NOT NULL flips need raw SQL**, not Laravel's `change()`, to avoid pulling in `doctrine/dbal`. Pattern: add column nullable → backfill via `DB::statement('UPDATE ...')` → `DB::statement('ALTER TABLE ... ALTER COLUMN ... SET NOT NULL')`. Same in `down()` to reverse cleanly.
- **`firstOrCreate` is the correct primitive for lazy wallet creation** — race-safe under Postgres' default isolation; the unique constraint on `[user_id, currency_id]` does the heavy lifting.
- **`prepareForValidation` is the cleanest place to thread profile defaults** into FormRequest validation. Keeps the controller free of conditional logic and makes the API ergonomic in the single-currency launch.
- **iso_code in requests, FK ids internally**. Clients never see internal ids; the request `resolved()` helper does the lookup once after validation passes. Mirrors the project's UUID-vs-id pattern.

---

## [2026-04-26] Phase 5.5 Commit A — Reference data + MaxMind plumbing

**Scope:** First of three commits for Phase 5.5 (multi-currency foundations + D2). This commit establishes the reference data tables (currencies, countries, payment gateways, fee bounds) and the MaxMind GeoLite2 download/refresh pipeline. No domain-model wiring yet — that lands in Commit B.

### New tables + models

- `currencies` (XAF active; XOF, NGN, USD, EUR seeded inactive)
- `countries` (6 CEMAC active: CM, CF, TD, CG, GQ, GA — all on XAF)
- `country_currency` pivot (multi-currency-per-country support)
- `payment_gateways` (CinetPay active; Flutterwave, Paystack inactive placeholders)
- `country_currency_gateway` triple-pivot (which gateway processes which currency in which country — 6 CEMAC rows pointing to CinetPay)
- `currency_visit_fee_bounds` (XAF: min 1000, max 10000, default 3000 — admin-tunable, replaces `config('visits.fee')` in Commit B)
- Models: `Country`, `Currency`, `PaymentGateway`, `CurrencyVisitFeeBound` (all with `HasUuid` + `SoftDeletes`)
- Seeders: `CurrencySeeder`, `CountrySeeder`, `PaymentGatewaySeeder`, `CountryCurrencyGatewaySeeder`, `CurrencyVisitFeeBoundSeeder` — all idempotent via `updateOrCreate`, registered in `DatabaseSeeder`

### MaxMind GeoLite2 plumbing

- `composer require geoip2/geoip2:^3.3`
- `config/geoip.php` — exposes account_id, license_key, edition_id, database_path, download_url
- `app/Console/Commands/UpdateGeoIpDatabase.php` (`php artisan geoip:update`):
  - License-key-as-query-param auth (NOT Basic Auth — MaxMind's permalink endpoint does not honour Basic Auth; misreading docs cost an hour during implementation)
  - Streams tarball to a tmp dir via Guzzle `sink`, extracts via `PharData`, walks the dated subdir to find the `.mmdb`, atomically renames to the final path
  - Cleanup uses recursive `scandir` (not `RecursiveDirectoryIterator`) — the iterator can hold file handles on Windows that block `rmdir`
  - Returns `SUCCESS` / `FAILURE` exit codes for cron monitoring; logs build epoch + size to the app log
- `routes/console.php` — `Schedule::command('geoip:update')->tuesdays()->at('03:00')->withoutOverlapping()` (MaxMind ships Tue/Fri; satisfies the 30-day update requirement in the GeoLite2 EULA)
- `AppServiceProvider::assertGeoIpConfigured()` — boot guard mirroring the pepper guard from D4. Fails fast outside local/testing if `MAXMIND_LICENSE_KEY` is empty
- `.gitignore` — `/storage/app/private/geoip/` (DB is downloaded post-deploy, never committed)

### Latent bugs surfaced + fixed

- **`DatabaseSeeder` had `WithoutModelEvents`** — disables Eloquent's `creating` event, which is what `HasUuid::bootHasUuid()` hooks into. Any `Model::updateOrCreate(...)` seeder call would have failed with a NOT NULL violation on `uuid`. Hidden because the dev DB had been seeded once before the UUID migration landed and never refreshed. Removed the trait.
- **`PropertyTypeSeeder` and `AmenityCategorySeeder`** used raw `DB::table()->insert()` which never triggers model events — same UUID-not-populated failure path. Refactored both to `Model::updateOrCreate(...)`. They're now idempotent too.

### Tests

- `tests/Feature/Seeders/CurrencySeederTest.php` (4)
- `tests/Feature/Seeders/CountrySeederTest.php` (5)
- `tests/Feature/Seeders/PaymentGatewaySeederTest.php` (3)
- `tests/Feature/Seeders/CountryCurrencyGatewaySeederTest.php` (2)
- `tests/Feature/Seeders/CurrencyVisitFeeBoundSeederTest.php` (2)
- `tests/Feature/Console/UpdateGeoIpDatabaseTest.php` (3) — builds an in-memory `.tar.gz` fixture via `PharData`, fakes the HTTP response, asserts atomic install + missing-creds + 401-failure paths

### Test suite

- 315 → 333 tests, 770 → 821 assertions, all green.

### Files created

- `app/Models/{Country,Currency,PaymentGateway,CurrencyVisitFeeBound}.php`
- `app/Console/Commands/UpdateGeoIpDatabase.php`
- `config/geoip.php`
- 6 migrations under `database/migrations/2026_04_26_120000-120005`
- 5 seeders under `database/seeders/`
- 6 test files under `tests/Feature/{Seeders,Console}/`

### Files modified

- `app/Providers/AppServiceProvider.php` — `assertGeoIpConfigured()` boot guard
- `database/seeders/{DatabaseSeeder,AmenityCategorySeeder,PropertyTypeSeeder}.php`
- `routes/console.php` — weekly geoip:update schedule
- `.env`, `.env.example`, `.gitignore`, `composer.json`, `composer.lock`

### Notes

- The MaxMind dev license key is held by the developer and lives only in local `.env` — not committed. Test/prod keys will be generated at deploy time per the prodLog.
- Real `php artisan geoip:update` against MaxMind succeeded during implementation — installed `GeoLite2-Country.mmdb` (~9.4 MB), verified `8.8.8.8 → US` and `41.205.0.1 → CM`.

---

## [2026-04-26] Auth Hardening (D4 + D1 + D5)

**Scope:** Mini-phase 1 of the post-Phase 8 sequence — closes the remaining D-items from the pre-Phase 9 security audit. One commit, three concerns.

### D4 — HMAC-SHA256 with env pepper for document number hashing

- `VerificationService::hashDocumentNumber()` now uses `hash_hmac('sha256', $documentNumber, config('verification.hash_pepper'))`.
- `config/verification.php` exposes `hash_pepper` from `VERIFICATION_HASH_PEPPER`. Required outside local/testing.
- `AppServiceProvider::assertVerificationPepperConfigured()` fails fast at boot in non-dev environments when the pepper is empty.
- Tests: `stores HMAC-SHA256 of document number, not plain SHA-256`, `throws when VERIFICATION_HASH_PEPPER is empty at submission`. Updated the legacy duplicate-detection test to seed with HMAC.

### D1 — Multi-session auth with guardrails

- Dropped `tokens()->delete()` from `AuthService::login`. Tokens now coexist per device.
- `AuthService` accepts `device_name` (optional) and falls back to `User-Agent` then a placeholder. Re-login from the same `device_name` revokes only that device's prior token.
- `config/sanctum.php` `expiration` is now env-driven (`SANCTUM_TOKEN_TTL_MINUTES`, default 30 days).
- New `Api/V1/Auth/SessionController` + `V1/SessionResource`:
  - `GET    /api/v1/auth/sessions` — list active sessions with `is_current` flag
  - `DELETE /api/v1/auth/sessions/{id}` — revoke a specific device
  - `POST   /api/v1/auth/logout-everywhere` — revoke all tokens for the user
- `LoginRequest` and `RegisterRequest` accept `device_name` (nullable, max 255).
- `User` model now uses `Laravel\Sanctum\HasApiTokens` (latent gap — `createToken` was being called without the trait).
- Tests: 7 new in `tests/Feature/Auth/AuthTest.php` (register/login/multi-session/dedup/logout) and 6 new in `tests/Feature/Auth/SessionTest.php` (list/revoke/cross-user 404/logout-everywhere/auth required/expiry config).

### D5 — Social auth: signed state + PKCE + Policy B

- New `Services/Auth/OAuthStateService` issues self-contained, HMAC-signed state tokens with embedded PKCE `code_verifier`. No server-side session storage; replay protection via cache-marked nonces.
- `SocialAuthService::generateRedirectUrl` returns `{url, state}`; injects `state`, `code_challenge`, `code_challenge_method=S256` into Socialite via `with(...)`.
- `SocialAuthService::handleProviderCallback` validates state, extracts the verifier, completes the PKCE token exchange, then resolves the user.
- **Policy B** — email collisions throw `EmailAlreadyExistsException` → `422 EMAIL_EXISTS_REQUIRES_LINK { email, provider }`. Social linking must be initiated by an authenticated user (post-MVP); auto-link is forbidden.
- `SocialAuthController::callback` is now `POST` and accepts `{code, state, device_name?}` from the Nuxt callback page (the provider redirects the browser to Nuxt, Nuxt POSTs to Laravel).
- `routes/api.php` flips the social callback from `GET` → `POST`.
- `.env` / `.env.example` — `GOOGLE_REDIRECT_URI`, `FACEBOOK_REDIRECT_URI`, `APPLE_REDIRECT_URI` repointed to `${FRONTEND_URL}/auth/{provider}/callback`. Added `OAUTH_STATE_TTL_SECONDS`, `OAUTH_ALLOWED_REDIRECT_URIS`.
- `config/auth.php` adds `oauth_state_ttl`.
- Tests: 7 in `tests/Feature/Auth/OAuthStateServiceTest.php` (issue/round-trip/tamper body/tamper sig/malformed/expired/replay), 8 in `tests/Feature/Auth/SocialAuthTest.php` (redirect URL, unknown provider, new user create, existing linked user, Policy B collision, invalid state, replayed state, request validation).

### Test suite

- 286 → 315 tests, 680 → 770 assertions, all green.

### Notes

- `Sanctum::expiration()` enforces TTL via the `created_at` field, not by setting `expires_at` on the token row.
- Session revocation tests need `Auth::forgetGuards()` between requests because the AuthManager caches resolved guards in the shared test container — not a production concern.

---

## [2026-04-20] Pre-Phase 9 Security Audit

**Scope:** Cross-phase security + optimization audit covering Phases 1–8 + 13. Fixes applied before starting Phase 9.

### Security fixes

- **IDOR on `Visit::show`** (`VisitController`) — added renter/agent party check; third parties now receive 403.
- **IDOR on `Review::show`** (`ReviewController`) — restricted to: visible reviews, or reviewer/agent/admin viewing their own/hidden. Third parties receive 403 for hidden reviews.
- **Race condition on payment webhook credit** (`PaymentService::handleWebhook`) — wrapped status transition + wallet credit in a DB transaction with `lockForUpdate` on `PaymentTransaction`. Re-checks completed status inside the lock to prevent double-credit from concurrent webhook hits.
- **Wallet creation race** (`WalletService::getOrCreateWallet`) — replaced `$user->wallet ?? create(...)` with `Wallet::firstOrCreate()` to eliminate the race where two concurrent requests could both attempt to create a wallet.
- **Stale `is_frozen` check** (`WalletService::credit` + `debit`) — moved the frozen-wallet guard inside the locked transaction so the check runs on the freshly locked row, not the caller's stale reference.
- **Chat file upload type enforcement** (`SendMessageRequest`) — added `mimetypes` rule that varies by message type: IMAGE → image/*, VOICE_NOTE → audio/*, FILE → pdf/docx/txt/image allowlist. Previously accepted any MIME.
- **User-controlled `visit_fee` removed** (`BookVisitRequest`, `VisitService::book`) — visit fee now sourced from `config('visits.fee')` rather than request input. Prevents renters from underpaying what the platform expects.
- **Unbounded `scheduled_at`** (`BookVisitRequest`) — added `before:+{max_days} days` using `config('visits.max_schedule_days')` (default 90). Prevents indefinite escrow locks.
- **Social login account linking by email** (`SocialAuthService::handleProviderCallback`) — existing accounts are now only linked via OAuth-email when the local account's `email_verified_at` is set. Unverified local accounts require password login first before linking social. Email gets marked verified after successful link.

### Optimizations

- **`ProcessEscrowDeadlines` memory** — switched from `->get()` to `->chunkById(100, ...)`. Avoids loading all expired visits into memory under high volume.
- **`VerificationService::getStatus`** — dropped unused `->with('auditLogs')` eager load. Resource doesn't expose audit logs; was wasted DB work.
- **`AuthService::register` closure return type** — corrected from `: User` to `: array` (matches actual return + PHPDoc).

### New config

- `config/visits.php` — `fee` (3000), `currency` (XAF), `max_schedule_days` (90), `escrow_deadline_hours` (48). All env-overridable.

### Tests added

- `it('forbids a third party from viewing a visit')` — 403 for non-party on visit show.
- `it('rejects scheduled_at beyond the max booking window')` — 422 validation error for too-far-out bookings.
- `it('forbids a third party from viewing a hidden review')` — 403 for non-participant on hidden review.
- `it('allows the reviewer to view their own hidden review')` — reviewer still sees their own hidden review.
- `it('allows the agent to view their own hidden review')` — reviewed agent still sees hidden reviews against them.

### Result
- 286 tests, 680 assertions — all passing (was 281/671).
- Pint clean.

### Open discussion items (deferred)
- D1: Login revoking all other sessions — intentional single-session policy or accidental?
- D3: Withdrawal endpoint debits wallet but does not call a CinetPay payout API — deferred integration or off-platform flow?
- D4: Document number hash is unsalted SHA-256 — acceptable or upgrade to HMAC-with-pepper?
- D5: Social login uses `->stateless()` — confirm Nuxt side is handling OAuth state nonce.

---

## [2026-04-06] Phase 8: Reviews + Trust Scores

**Commit:** `03f8e66`
**Scope:** Post-visit agent reviews, trust score computation, admin moderation

### Added
- Config: `config/trust.php` — formula weights (base 50, rating ±10, disputes ±2/5, reports -3), gate thresholds (escrow_revoked <20, rank_penalty <40, trusted_badge >=70)
- Migrations: `create_reviews_table` (uuid, visit_id unique FK, reviewer_id, agent_id, 3 rating columns, overall_rating decimal, comment, is_visible, SoftDeletes, composite index), `create_trust_scores_table` (uuid, user_id unique FK, score decimal default 50, counter fields, avg_rating, last_computed_at, SoftDeletes, score index)
- Models: `Review` (HasUuid, SoftDeletes, scopeVisible, relations: visit/reviewer/agent), `TrustScore` (HasUuid, SoftDeletes, helpers: isTrusted/isEscrowRevoked/hasRankPenalty reading from config gates, relation: user)
- Factories: `ReviewFactory` (states: fiveStars, oneStar, hidden, withComment), `TrustScoreFactory` (states: trusted, lowScore, withReviews)
- Services: `ReviewService` (submit with guards: completed visit/renter-only/ID-verified/no-duplicate, auto-compute overall_rating, trigger trust recompute; getAgentReviews visible-only; adminIndex with filters; toggleVisibility with trust recompute), `TrustScoreService` (recompute: aggregate visible reviews + apply config formula + clamp; getScore: firstOrCreate with defaults)
- Form Requests: `StoreReviewRequest` (visit_id uuid, 3 ratings 1-5, comment max:2000), `ListAgentReviewsRequest` (per_page max:100), `AdminListReviewsRequest` (agent_id uuid, is_visible, per_page)
- Resources: `ReviewResource` (uuid as id, ratings, comment, is_visible conditional for admin, whenLoaded relations), `TrustScoreResource` (score, total_reviews, avg_rating, is_trusted helper)
- Controllers: `ReviewController` (store/show/agentReviews/adminIndex/toggleVisibility), `TrustScoreController` (show)
- Routes: 6 new endpoints — `GET /agents/{user}/reviews` + `GET /trust-scores/{user}` (public), `POST /reviews` (auth + verified.id), `GET /reviews/{review}` (auth), `GET /admin/reviews` + `PATCH /admin/reviews/{review}/visibility` (admin)
- Tests: 33 new (281 total, 671 assertions) covering submission, computed rating, trust recompute, validation, guards (unauth/unverified/non-renter/non-completed/duplicate), public agent reviews, admin list/filter/toggle, trust score formula/gates/clamping

### Changed
- `User` model — added reviewsGiven(), reviewsReceived(), trustScore() relationships
- `Visit` model — added review() HasOne relationship
- `routes/api.php` — added review + trust score + admin review route groups

### Technical notes
- Trust formula weights are config-driven (`config/trust.php`), not hardcoded — easy to migrate to platform_settings table when built
- disputes_won/disputes_lost fields exist but stay 0 until Phase 9 implements dispute resolution — recompute() already reads them
- overall_rating computed at service layer as avg of 3 ratings, stored as decimal(3,2)
- Trust score recomputed synchronously after review submission and admin visibility toggle
- Public endpoints (agent reviews, trust scores) require no auth — accessible to all

---

## [2026-04-06] Phase 13: Identity Verification

**Commit:** `9ce3910`
**Scope:** Document upload, admin review workflow, audit trail, cooldown/attempt limits

### Added
- Enums: `DocumentType` (CNI, Passport), `VerificationStatus` (pending, approved, rejected), `VerificationAction` (submitted, approved, rejected, resubmitted)
- Config: `config/verification.php` — max_attempts (3), cooldown_hours (24), disk (local), path_prefix
- Migrations: `create_identity_verifications_table` (uuid, user_id, document_type, document_number_hash, document/selfie paths, status, rejection_reason, reviewed_by, attempt_number, cooldown_until, SoftDeletes), `create_verification_audit_logs_table` (append-only, no updated_at, no SoftDeletes)
- Models: `IdentityVerification` (HasUuid, HasFactory, SoftDeletes, casts for DocumentType/VerificationStatus), `VerificationAuditLog` (HasUuid, append-only, UPDATED_AT=null, cast for VerificationAction)
- Factory: `IdentityVerificationFactory` with 5 states (pending, approved, rejected, cooldown, maxAttempts)
- `VerificationService` — submit (attempt/cooldown/duplicate document checks, file storage, audit log), approve (admin, audit), reject (admin, cooldown set, audit), getStatus, listPending (paginated, per_page capped at 100)
- Form Requests: `SubmitVerificationRequest` (document_type, document_number, document_file 5MB, selfie_file 5MB), `ReviewVerificationRequest` (decision approve/reject, rejection_reason)
- Resource: `IdentityVerificationResource` — exposes uuid as id, document_type/status with value+label, never exposes document_number_hash/document_path/selfie_path
- Controller: `VerificationController` — submit, status (user), pending, review, downloadDocument, downloadSelfie (admin)
- Middleware: `EnsureIdVerified` — returns 403 "Identity verification required." if user has no approved verification
- Routes: 6 new endpoints — `POST /verification`, `GET /verification/status` (authenticated), `GET /admin/verifications`, `POST /admin/verifications/{verification}/review`, `GET /admin/verifications/{verification}/document`, `GET /admin/verifications/{verification}/selfie` (admin)
- Tests: 25 new (248 total, 588 assertions) covering submission, validation, blocking rules (pending/approved/cooldown/max attempts/duplicate doc), status, admin approve/reject, admin file download, EnsureIdVerified middleware

### Changed
- `User` model — added `identityVerifications()` HasMany, `latestVerification()` HasOne (latestOfMany), `isIdentityVerified()` helper
- `bootstrap/app.php` — registered `verified.id` middleware alias
- `routes/api.php` — added verification + admin verification route groups

### Technical notes
- `document_number_hash` uses regular index (not unique) — uniqueness enforced at service layer against APPROVED records of other users only, allowing same-user resubmissions
- `verified.id` middleware registered but NOT applied to existing routes — available for future use without breaking changes
- Verification audit logs are append-only (no updated_at, no SoftDeletes) for compliance/dispute evidence
- Config-driven limits instead of platform_settings table (not built yet) — easy to migrate later

---

## [2026-04-05] Phase 7: Chat (Reverb)

**Commit:** `0a78c54`
**Scope:** Real-time messaging via Laravel Reverb — conversations, messages, file sharing, broadcast events

### Added
- Installed `laravel/reverb` v1.10.0, published `config/broadcasting.php` and `routes/channels.php`
- Enums: `MessageType` (TEXT, IMAGE, FILE, VOICE_NOTE, SYSTEM) with `label()` and `isMedia()` helpers
- Migrations: `create_conversations_table` (uuid, visit/listing FK nullable nullOnDelete, SoftDeletes), `create_conversation_participants_table` (unique [conversation_id, user_id], last_read_at, SoftDeletes), `create_messages_table` (uuid, file columns, edited_at, deleted_by FK, index [conversation_id, created_at])
- Models: `Conversation` (HasUuid, SoftDeletes, relationships: visit, marketActivity, participants HasMany, messages, latestMessage), `ConversationParticipant` (full Model not Pivot — has id, SoftDeletes, last_read_at), `Message` (HasUuid, SoftDeletes, relationships: conversation, sender nullable, deletedByUser)
- Factories: ConversationFactory (states: withVisit, withListing, withParticipants), ConversationParticipantFactory (state: read), MessageFactory (states: image, file, voiceNote, system, edited, deleted)
- `ChatService` — core business logic: createConversation (duplicate prevention for visit/listing+user combos), listConversations (with latest message + participants), showConversation, markAsRead, listMessages (cursor pagination desc), sendMessage (file uploads to `chat/{uuid}/`), editMessage (sender only, text only, sets edited_at), deleteMessage (sets deleted_by, soft-deletes), sendSystemMessage (null sender), ensureParticipant (private auth helper)
- Form Requests: CreateConversationRequest (visit_id or market_activity_id), SendMessageRequest (type enum excluding SYSTEM, body/file conditional), EditMessageRequest, ListMessagesRequest (cursor + per_page), ListConversationsRequest
- Resources: ConversationResource (uuid as id, whenLoaded participants/latestMessage/visit/marketActivity), ConversationParticipantResource (nested UserResource, last_read_at), MessageResource (uuid as id, type value+label, file_url via named route, whenLoaded sender)
- Controllers: ConversationController (index, store, show, markRead, typing), MessageController (index, store, update, destroy, download — streams file after participant check)
- Events: MessageSent, MessageEdited, MessageDeleted (ShouldBroadcast on `private-conversation.{uuid}`), TypingStarted, TypingStopped (ShouldBroadcastNow — ephemeral)
- Channel authorization: `conversation.{uuid}` verifies user is active participant (not soft-deleted)
- Routes: 10 new chat endpoints under `auth:sanctum` (conversations CRUD + read/typing, messages CRUD + download)
- Tests: 28 new (223 total, 523 assertions) across 3 files: ConversationTest (10), MessageTest (14), ChatBroadcastTest (4)

### Changed
- `User` model — added `conversationParticipants()` HasMany and `messages()` HasMany relationships
- `Visit` model — added `conversation()` HasOne relationship
- `MarketActivity` model — added `conversations()` HasMany relationship
- `bootstrap/app.php` — added `channels` to `withRouting`
- `.env.example` — added Reverb env vars (REVERB_APP_ID, KEY, SECRET, HOST, PORT, SCHEME)

### Technical notes
- Reverb needs `ext-pcntl` (Linux only) — Windows local dev uses `BROADCAST_CONNECTION=log`, tests use `Event::fake()`
- Files stored on `local` disk at `chat/{conversation_uuid}/{uuid}.{ext}` — downloaded via dedicated endpoint (local driver has no `temporaryUrl()`)
- ConversationParticipant is a full Model (not Pivot) because it has its own id, SoftDeletes, and independently-updated `last_read_at`
- Soft-deleted messages retained in DB for dispute investigation
- Conversation deduplication: same visit_id, or same user+listing combination

---

## [2026-04-05] Scramble API Docs Setup

**Scope:** API documentation generation with 4-layer security for dev/test/production environments

### Added
- Published and configured `config/scramble.php` — api_path scoped to `api/v1`, Sanctum bearer auth scheme, project info/title
- `AppServiceProvider::configureApiDocs()` — 4-layer security: require-dev only, route suppression in production, `viewApiDocs` gate (local/testing = open, test VPS = admin only), `RestrictedDocsAccess` middleware with conditional `auth` for non-local environments
- `VerifyProductionSafety` command (`app:verify-production-safety`) — deployment guard that asserts Scramble is absent, APP_DEBUG is false, and APP_ENV is production. Returns exit code 1 on failure to block deploys.
- `.env.example` updated with CinetPay, FRONTEND_URL, and API documentation vars
- 5 new tests: docs UI access, JSON spec content, security scheme presence, production safety command checks
- **195 tests, 471 assertions — all passing**

### Security layers
1. `require-dev` only → `composer install --no-dev` removes Scramble from production
2. `Scramble::ignoreDefaultRoutes()` in production → no routes even if package leaks
3. `viewApiDocs` gate → local/testing open, test VPS requires admin role
4. Config middleware → `auth` added on non-local/non-testing environments before `RestrictedDocsAccess`
5. `app:verify-production-safety` → deploy pipeline guard, fails if Scramble detected or debug on

---

## [2026-04-05] Phase 6: Visits + Escrow

**Commit:** `e700cd7`
**Scope:** Visit booking, dual-party confirmation, escrow hold/release/refund, silence-is-consent deadline processing, dispute flow

### Added
- Enums: `VisitStatus` (pending, scheduled, completed, cancelled, disputed, expired), `EscrowStatus` (pending_payment, paid, confirmed, completed, disputed, expired, cancelled, resolved)
- Migration: `create_visits_table` — composite indexes on (status, escrow_deadline_at), (renter_id, status), (agent_id, status), (scheduled_at). GPS coordinate columns for both parties.
- Model: `Visit` with HasUuid, SoftDeletes, factory with 9 states (pending, scheduled, agentConfirmed, renterConfirmed, bothConfirmed, cancelled, disputed, pastDeadline, pastDeadlineAgentConfirmed)
- Services:
  - `EscrowService` — hold (debit renter), release (credit agent), refund (credit renter). Wraps WalletService with Visit as morph reference.
  - `VisitService` — book (validates listing active, not own, no duplicate, holds escrow), cancel (refund), confirm (dual-party with GPS, agent confirms → SCHEDULED, both confirm → immediate release), dispute (renter-only, freezes escrow), listForUser (role/status filters)
- Command: `escrow:process-deadlines` — scheduled every 15 min, queries visits past deadline with PAID/CONFIRMED escrow, applies silence rules (agent confirmed + renter silent → release; otherwise → refund)
- Form Requests: `BookVisitRequest`, `ConfirmVisitRequest`, `ListVisitRequest`
- Resource: `VisitResource`
- Controller: `VisitController` with 6 endpoints (index, store, show, confirm, cancel, dispute)
- Routes: `api/v1/visits/*` (authenticated)
- Tests: 27 new (190 total, 462 assertions)

### Changed
- `WalletService` — `$reference` parameter broadened from `?PaymentTransaction` to `?Model` for morph polymorphism (Visit as escrow reference)
- `User` model — Added `visitsAsRenter()` and `visitsAsAgent()` relationships
- `routes/console.php` — Registered `escrow:process-deadlines` schedule (every 15 min)

---

## [2026-04-05] Security Hardening + Code Quality Fixes

**Commit:** `aa6957b`
**Scope:** Cross-check audit — 25 security findings + 35 code quality findings resolved

### Security Fixes

#### CRITICAL
- **Webhook HMAC authentication** — `PaymentWebhookController` now verifies `X-CinetPay-Signature` header using HMAC-SHA256 with `services.cinetpay.secret_key`. Requests without a valid signature get 403.
- **Hardcoded `notify_url`** — `PaymentService::initializeTopUp()` no longer accepts user-supplied `notify_url`. Always uses `route('api.v1.payments.webhook')`. `return_url` validated against `app.frontend_url` host via new `resolveReturnUrl()` method.
- **Draft listings blocked publicly** — `ListingController::show()` now returns 404 for any listing where `status !== ACTIVE`.

#### HIGH
- **Rate limiting** — Auth routes: `throttle:10,1` (10 req/min). Wallet top-up/withdraw: `throttle:5,1`. Webhook: `throttle:30,1`.
- **IDOR fix on listing creation** — `StoreMarketActivityRequest` now validates that the `property_id` belongs to the authenticated user (`owner_id` check).
- **$fillable hardening** — Removed dangerous fields from mass-assignment:
  - `Wallet`: removed `is_frozen`
  - `MarketActivity`: removed `user_id`
  - `RenterSituation`: removed `user_id`
  - `SearchPreference`: removed `user_id`
  - `SavedListing`: removed `user_id`
  - `Property`: removed `owner_id`
  - `Profile`: removed `user_id`
- **Relationship-based creation** — `ListingService::store()` now uses `$user->marketActivities()->create()` instead of setting `user_id` in data array.
- **Withdrawal cooldown** — 5-minute minimum interval between withdrawal requests per wallet.

#### MEDIUM
- **LocationController input validation** — `index()` now validates `type` against `LocationType` enum and `parent_id` as UUID with existence check. Resolves UUID to internal ID.
- **per_page cap** — All paginated endpoints capped at `min($perPage, 100)`: `ListingController::myListings()`, `PropertyController::index()`, `SavedListingController::index()`, `ListingService::search()`, `WalletService::getTransactions()`.
- **CORS max_age** — Changed from `0` to `86400` (24h) in `config/cors.php`.
- **Payment idempotency** — `TopUpRequest` accepts optional `idempotency_key` (max 64 chars). `PaymentService` checks for existing payment with same user+key before creating new one.
- **Webhook amount verification** — `handleWebhook()` compares gateway-confirmed amount against stored amount. Logs critical + marks payment failed on mismatch.
- **Sort whitelist** — `ListingService::search()` only allows `created_at`, `price`, `available_from` as `sort_by`. Direction forced to `asc` or `desc`.

#### LOW
- **Social auth lookup order** — `SocialAuthService` now looks up by `(provider, provider_id)` first, then falls back to email match.
- **Token expiration** — Sanctum tokens now expire after 30 days (`config/sanctum.php` `expiration` = 43200 minutes).
- **Token cleanup on login** — `AuthService::login()` revokes all existing tokens before creating a new one.
- **UUID file paths** — `MediaService::uploadForProperty()` stores files under `properties/{uuid}` instead of `properties/{id}`.
- **`/api/user` route** — Returns `UserResource` with eager-loaded relations instead of raw model.
- **EnsureRole message** — No longer leaks required role name in 403 response. Just returns "Forbidden."
- **MIME validation** — `StoreMediaRequest` adds `mimetypes` rule alongside `mimes` for defense-in-depth.

### Code Quality Fixes

- **N+1 on role checks** — `User::hasRole()` checks `relationLoaded('roles')` before querying DB. `EnsureRole` middleware calls `$user->loadMissing('roles')`.
- **MediaService::setPrimary()** — No longer lazy-loads polymorphic `mediable` relation. Uses direct query with `mediable_type` and `mediable_id`.
- **MediaController morph safety** — New `resolveOwnerProperty()` handles both `Property` and `MarketActivity` morph types when checking ownership.
- **strict_types on 6 enums** — Added `declare(strict_types=1)` to: `LocationType`, `MarketActivityStatus`, `MarketActivityType`, `MediaType`, `ProfileActiveName`, `ProfileStatus`.
- **Consistent token creation** — `AuthService::register()` now returns `array{user, token}` matching `login()` signature. Controller updated accordingly.
- **LocationController::tree()** — Uses `Location::query()` (relies on SoftDeletes scope) instead of manual `whereNull('deleted_at')`.
- **Money precision** — `WalletService::credit()` and `debit()` accept `string|float` instead of just `float`.
- **Profile model** — Added `HasFactory` trait and created `ProfileFactory` with sensible defaults.

### Migrations

1. `2026_04_05_115221_add_idempotency_key_and_status_index_to_payment_transactions`
   - Adds `idempotency_key` (varchar 64, nullable) column
   - Adds unique index on `(user_id, idempotency_key)`
   - Adds index on `status`

2. `2026_04_05_115705_add_unique_user_id_to_profiles`
   - Adds unique constraint on `user_id`

### Test Changes

- `ReferenceDataTest` — Updated to use UUID (`$city->uuid`) instead of internal ID for `parent_id` query param.
- `WalletTest` (models) — Updated fillable assertion to exclude `is_frozen`.
- `WalletTest` (wallet) — Added `postWebhook()` helper that sets `services.cinetpay.secret_key` config and signs requests with HMAC-SHA256. All 4 webhook tests updated.

### Files Changed: 42 | Tests: 163 passing (402 assertions)

---

## [2026-04-05] Phase 5: Wallet + CinetPay

**Commit:** `07d214c`
**Scope:** Wallet balance, top-up via CinetPay, withdrawal, webhook processing

### Added
- Enums: `WalletTransactionType`, `PaymentMethod`, `PaymentStatus`
- Migrations: `wallet_transactions`, `payment_transactions` (both append-only)
- Models: `WalletTransaction`, `PaymentTransaction`
- Services: `WalletService` (credit/debit with `lockForUpdate` + `DB::transaction`), `PaymentService` (CinetPay HTTP client)
- Form Requests: `TopUpRequest`, `WithdrawalRequest`, `TransactionHistoryRequest`
- Resources: `WalletResource`, `WalletTransactionResource`, `PaymentTransactionResource`
- Controllers: `WalletController`, `PaymentWebhookController`
- Routes: `/wallet/balance`, `/wallet/transactions`, `/wallet/top-up`, `/wallet/withdraw`, `/payments/webhook`
- Config: `services.cinetpay` (api_key, site_id, secret_key, base_url)
- Tests: 26 new (163 total, 402 assertions)

---

## [2026-04-04] Pre-Phase 5 Cleanup: UUID + Social Auth Enum + API Resources

**Commit:** `4419245`
**Scope:** External-facing UUIDs on all models, SocialProvider enum, nested API resources

### Added
- `HasUuid` trait (`app/Models/Concerns/HasUuid.php`) — auto-generates UUID, overrides route key
- `SocialProvider` enum (Google, Facebook, Apple)
- Migration: `add_uuid_to_all_tables` — uuid column on all 15 model tables

### Changed
- All 15 models updated with `HasUuid` trait
- All 12 API resources return `uuid` as `id`, nested resource objects replace raw `_id` fields
- All form requests validate with `exists:table,uuid`, services resolve UUIDs to internal IDs
- All tests updated to use UUID in URLs and request data

---

## [2026-04-04] Phase 4 Backend: Map Integration

**Commit:** `5b2e2af`
**Scope:** Map pins endpoint, location tree, CORS config

### Added
- `GET /listings/map` — lightweight pin data with bounding box filter, 500-pin cap
- `GET /locations/tree` — recursive location hierarchy with active listing counts
- `MapListingRequest` with bounds regex validation
- CORS config published, scoped to Nuxt dev origins
- Frontend brief at `plan/client/phase-4-map.md`
- Tests: 15 new (137 total, 325 assertions)

---

## [2026-04-03] Phase 3: Listings, Search, Media

**Commit:** `c83c895`
**Scope:** Property CRUD, listing browse/filter/search, media upload

### Added
- Models: `SavedListing`, `SavedSearchAlert` + factories for all listing-related models
- Services: `PropertyService`, `ListingService`, `MediaService`
- Controllers: `PropertyController`, `ListingController`, `MediaController`, `SavedListingController`, `LocationController`, `PropertyTypeController`, `AmenityController`
- Full search/filter: type, price range, location, property type, bedrooms, furnished, amenities, sort, pagination
- Seeders: `LocationSeeder` (Cameroon > Douala > 13 neighborhoods), `PropertyTypeSeeder` updated
- Tests: 54 new (122 total, 273 assertions)

### Changed
- FK strategy: `cascadeOnDelete` -> `restrictOnDelete` on properties, market_activities, locations
- Added SoftDeletes to locations table

---

## [2026-04-03] Phase 2: Onboarding

**Commit:** `f37c35e`
**Scope:** Renter situations and search preferences

### Added
- Models: `RenterSituation`, `SearchPreference`
- Service: `OnboardingService`
- Enums: `RenterSituation`, `SearchUrgency`
- Routes: `/onboarding/situation`, `/onboarding/search-preferences`
- Tests: 20 new (68 total)

---

## [2026-04-02] Phase 1: Auth + Roles + Social Login

**Commit:** `e41487d`
**Scope:** User registration, login, logout, social OAuth, role-based access

### Added
- Models: `User`, `Role`, `Wallet`, `Profile`
- Services: `AuthService`, `SocialAuthService`
- Middleware: `EnsureRole`
- Enums: `UserRole`, `ProfileActiveName`, `ProfileStatus`
- Routes: `/auth/register`, `/auth/login`, `/auth/logout`, `/auth/me`, `/auth/social/{provider}/*`
- Seeders: `RoleSeeder` (renter, agent, admin)
- Tests: 48 passing
