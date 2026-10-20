# Race-Condition Inventory

<!-- AUDIT-STATUS: COMPLETE -->

Audit date: 2026-10-20 · Epic **#239** · Scope: every state-changing path in the Laravel 13 backend. That is 71 write routes (`php artisan route:list --except-vendor`, non-GET), 5 scheduled commands, `ProcessMediaUpload`, and the queued notifications.

Builds on the 2026-07 audit's wave 1 (#10–#18, migration `2026_07_07_120000_add_wave1_concurrency_constraints`): its post-lock re-checks and partial unique indexes were re-verified, not re-audited.

Severity legend: Medium / Low / Info. Nothing reached High. Money and identity are the two places a race would have been High, and payments are correctly locked.

---

## How each path was judged

A path is **protected** only when one of these holds, checked in the code:

1. **A row lock, with the check made on the locked row.** `lockForUpdate()` inside `DB::transaction`, and the guard reads the locked copy, never the passed-in model. A lock with the check on the stale model protects nothing; that is the most common gap found.
2. **A unique index that is the invariant**, with the violation handled. A unique index alone stops the duplicate, but the request that loses gets a 500.
3. **An atomic operation:** a SQL `increment` (one `UPDATE … SET x = x + 1`), Redis `INCR`, or `Cache::add`.
4. **Idempotence**, where running twice gives the same state.

`firstOrCreate` / `updateOrCreate` count as (2) when a unique index covers exactly their lookup attributes. In Laravel 13, `firstOrCreate` falls back to `createOrFirst`, which inserts, catches the violation inside a savepoint, and returns the existing row (`Eloquent\Builder::firstOrCreate`). All eight call sites qualify.

## Testing a race deterministically

One PHP process can't run two requests at once, so the competing write is made at the moment it would land:

- **A stale model.** Load the model, change its row behind it, then call the service with the stale copy (`Wave1ConstraintsTest`, `RaceInventoryTest`).
- **A request started from inside another.** A hook in the first request's slow step starts the second: the hasher in the login test, a `creating` listener in `SignUpRaceTest`.
- **Lock order**, where safety is a lock that one connection can't contend with itself. The test pins that the `for update` comes before the guarded read, and a mutation that removes the lock turns it red.

---

## Gaps

| # | Path | Race | Severity | Issue |
|---|---|---|---|---|
| G1 | `AuthService::login` | The lockout counter is checked, then bcrypt runs (about 100 ms), then the failure is counted. A parallel burst outruns the 10-attempt lockout, which is the only guard against guesses spread across many IPs. | Medium | #233 |
| G2 | `VisitService::cancel`, `::dispute` | Status is checked on the stale model, then locked and written without a re-check. DISPUTED, COMPLETED and EXPIRED (after a no-show penalty) can be overwritten. | Medium | #234 |
| G3 | `VerificationService::approve`, `::reject` | No lock, no re-check. Two admins approving and rejecting at once both take effect: `IdentityVerified` fires, then the row says REJECTED. | Medium | #235 |
| G4 | `ListingService::publish` | The quota is checked, then the update runs, with no lock. Two publishes at once exceed the allowance, and `listings:enforce-quota` then takes **every** listing down. | Medium | #236 |
| G5 | `VerificationService::submit` | Concurrent submissions create several PENDING rows and can exceed `max_attempts`. | Low | #237 |
| G6 | `ReviewService::submit` | Exists, then create; `reviews_visit_id_unique` stops the duplicate, but the loser gets a 500. | Low | #237 |
| G7 | `MediaService::uploadForProperty` | Concurrent first uploads both mark their first file primary. `media_one_primary_per_parent_unique` gives the loser a 500, and its file is left on the disk. Likely if the client uploads in parallel. | Low | #237 |
| G8 | `SocialAuthService::resolveUser` | Two callbacks for one new provider account both create the user; the loser gets a 500. | Low | #237 |
| G9 | `OAuthStateService::consume` | The replay guard is `Cache::has` then `put`. The provider's single-use authorization code backs it up. | Low | #237 |
| G10 | `withoutOverlapping()` (5 schedules) | The mutex is on the cache's Redis instance, which evicts (`allkeys-lru`). Low with daily cadence on one server. | Low | #231 |
| G11 | Five minor items: role double-click, the trust score lagging one event, double subscribe, avatar orphan, edits during publish | See the issue. | Info | #238 |

## Protected, verified

| Path | Mechanism |
|---|---|
| Sign-up and agent sign-up (`AuthService::register`) | `users_email_unique` + the violation mapped to "already used" (#228) |
| Email change confirm | Unique violation handled (`EmailChangeService`) |
| Password reset | The broker deletes the token after use; two concurrent resets are both the token holder, last write wins |
| Visit booking | Renter row locked before `assertBookable` (duplicate visit and pending cap) + `visits_renter_listing_active_unique` (QUAL-3) |
| Visit accept, confirm | Lock + re-check on the locked row (QUAL-5) |
| Dispute resolution | Lock + re-check + `visit_dispute_resolutions.visit_id` unique |
| No-show penalty (nightly) | Lock + re-check; the counter is `increment()`; the event is dispatched after the lock |
| Report submit | Unique (reporter, target) + violation handled (QUAL-8) |
| Report review | Lock + re-check |
| Grants, referrals | Wave-1 partial unique indexes + violation handled (QUAL-2, MED-2) |
| Identity: one document, one verified account | `identity_verifications_approved_document_unique` + violation handled (QUAL-4) |
| Media primary flag (`setPrimary`) | `UPDATE … SET is_primary = false` row-locks the siblings; a second `setPrimary` waits and re-evaluates + single-primary index (QUAL-7) |
| Conversations | Unique participants + violation handled (QUAL-16) |
| Payments (webhook and verify) | Every path goes through `PaymentService::apply`: payment row locked, COMPLETED re-checked; activation creates a new row, unique `cinetpay_ref` |
| `subscriptions:expire-lapsed` vs a renewal | A renewal creates a new subscription row, so the sweep and the activation never touch the same row |
| Saved listings, renter situation, notification preferences, push subscriptions, trust-score seed rows | `firstOrCreate` / `updateOrCreate` over a matching unique index (see above) |
| Trust counters (`no_show_count`, `disputes_lost`, `reports_against`) | SQL `increment()`; `recompute()` never writes them back |
| Catalogue cache version (`CatalogueCache`) | Redis `INCR` |
| Role strip, last-admin guard | Lock over the admin set (QUAL-6) |
| Suspend / reactivate, publishing revoke / restore, admin config PATCHes | Last-write-wins state flips, each audited: two admins disagreeing is a people problem, not corruption |
| `ProcessMediaUpload` retries | Idempotent: the archived original marks that EXIF was read; the raw upload is removed only after the save |
| Notifications read / read-all, logout, session revoke, saved-listing delete | Idempotent |
| Profile completion (`ProfileCompleted` twice) | The grant's unique (user, campaign) absorbs a second event |

## Invariants this inventory depends on

- **Check on the locked row.** Every guard in a locked transaction reads the locked copy (G2 and G3 were exactly this).
- **The worker's `--timeout` stays below `retry_after`.** 60 s against 90 s today. A job that outlives `retry_after` is handed to a second worker while the first is still running, and `ProcessMediaUpload`'s idempotence assumes they never overlap. A slower image driver must raise both.
- **The database queue dispatches after commit** (`after_commit: true`). A job never sees a row its transaction later rolled back.
- **The rate limiter's store increments atomically.** Redis in production (#201); G1's fix relies on `RateLimiter::increment` being atomic, as the docs state for Redis, Memcached and database.
- **Not fixable here, recorded:** the framework's `ThrottleRequests` is check-then-hit. Its window is the gap between two adjacent cache calls, so the overshoot is a request or two at most.
