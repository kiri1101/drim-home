# Code Quality & Dead-Code Audit — drim-home backend

<!-- AUDIT-STATUS: IN_PROGRESS -->

Scope & method: read-only pass over `app/` (Controllers → Services → Models → Enums → Requests → Resources → Policies → Events/Listeners/Notifications), cross-checked against `database/migrations`, the live PostgreSQL schema (via Boost `database-schema`), and `routes/`. Every finding cites verified file:line evidence — code was read, not inferred. Focus: dead/unreachable code (esp. escrow/wallet remnants from the 2026-05-15 Pure-SaaS pivot), race conditions / TOCTOU, silent failures, coding-standard violations, and the MediaService primary-flag race + ReportController target resolution the prior run stopped on. Performance (N+1, indexing) is deferred to the performance agent and not duplicated here.

Severity per task calibration: **High** = real bug / race / silent-failure with meaningful impact. **Medium** = dead code, half-built state machine, or maintainability/correctness risk. **Low** = style / consistency / low-impact. **Info** = noted for the record, no action needed.

---

## Findings

### [QUAL-1] IDOR: `createConversation` returns an existing visit-conversation before the party check
**Severity:** High
**Location:** `app/Services/Chat/ChatService.php:40-54` (short-circuit at `:44-47`, party check at `:49-51`); route `routes/api.php:148` (`POST /conversations`, no policy).
**Description:** In the `visit_id` branch the duplicate-conversation short-circuit runs **before** the "are you a party to this visit?" guard. When a conversation already exists for a visit, any authenticated user who supplies that `visit_id` receives the conversation with `participants.user` and `latestMessage` eager-loaded (`:46`) — i.e. the renter's + agent's user data and the latest message body — without being a party. `ConversationController::store` (`ConversationController.php:38-40`) adds no policy, so the service is the only gate. The `market_activity_id` branch is not affected: its existence check is scoped with `whereHas('participants', user_id = $user->id)` (`:63-65`).
**Impact:** Cross-tenant disclosure of the conversation object (participant identities + newest message). Follow-on message reads are still blocked by `ensureParticipant`, so the leak is bounded to the conversation envelope — but it is a real IDOR.
**Recommendation:** Move the party check above the duplicate short-circuit, and scope the visit existence check to conversations the requesting user participates in (mirror the `market_activity_id` branch).

### [QUAL-2] Grant issuance idempotency is app-level check-then-act with no DB constraint → duplicate free paid-tier time
**Severity:** High
**Location:** `app/Services/Subscription/GrantService.php:172-195` (`issueForCampaign`), `:99-117` (`issueReferralPair` guards); `database/migrations/2026_05_16_165614_create_user_grants_table.php` (only `uuid` unique — no unique on `(user_id, campaign_id)` nor the referral tuple).
**Description:** Every idempotency guard is `SELECT … first(); if null → create` with no transaction and no lock, and `user_grants` has no backing unique index. Triggers arrive from event listeners (`IssueGrantOnIdentityVerified/ProfileCompleted/ReviewSubmitted` → `issueForAction`) and registration (`applySignupGrants`, `issueReferralPair`). Two concurrent deliveries of the same trigger (queued-listener retry, double request) both pass the null-check and both `UserGrant::create`, stacking duplicate grants. Contrast the subscription path, which is protected by a real `cinetpay_ref` unique index (`SubscriptionService.php:56-62`).
**Impact:** Direct economic value — duplicate promotional/referral grants extend paid entitlement for free. `AdminMetricsService` grant counts also inflate.
**Recommendation:** Add a unique constraint on `(user_id, campaign_id)` plus a partial/columned uniqueness for the referral roles, and wrap issuance in `firstOrCreate` inside a transaction (catch the unique violation and return the existing row).

### [QUAL-3] Booking preconditions (duplicate-visit + pending-cap throttle) run outside the transaction/lock → double-submit bypass
**Severity:** High
**Location:** `app/Services/Visit/VisitService.php:31-53` (`book`), `:226-257` (`assertBookable`), `:236-247` (duplicate guard), `:271-290` (`assertPendingThreshold`); live `visits` schema has no unique index on `(renter_id, market_activity_id)` (only `renter_id,status` / `agent_id,status` btree, verified via Boost).
**Description:** `assertBookable()` is called at `:35`, **before** the `DB::transaction` at `:37`, and none of its checks take a row lock. The duplicate-active-visit check (`:236`) and the `visits.max_concurrent_pending` throttle (`:275`) are pure check-then-act with no DB constraint backing them. Two concurrent `POST /visits` from the same renter both pass and both `Visit::create`. The `attempts: 3` retry on the inner transaction does nothing here because the checks sit outside it.
**Impact:** Duplicate active visits for one listing and breach of the concurrent-pending cap via double-click or scripted parallel requests.
**Recommendation:** Move the guards inside the transaction with `lockForUpdate` (or a `SELECT … FOR UPDATE` on the renter's active visits), and add a partial unique index on `(renter_id, market_activity_id)` for non-terminal statuses.

### [QUAL-4] Duplicate-document identity check is enforced at submit, not at approval → two accounts can verify on one identity
**Severity:** High
**Location:** `app/Services/Verification/VerificationService.php:49-56` (`submit`) vs `:86-103` (`approve`); no unique index on `document_number_hash`.
**Description:** `submit()` blocks a document number only if it is already tied to an **APPROVED** verification on another account (`:49-52`). Nothing re-checks at `approve()`. If accounts A and B both submit the same document number before either is approved, both pass the submit-time check (neither is APPROVED yet); an admin approving both leaves two verified accounts on one identity — no race required, just submission ordering. The submit-time check is itself check-then-act with no unique constraint.
**Impact:** Defeats the "one identity, one verified account" invariant that underpins KYC/trust — enables duplicate/sybil verified accounts.
**Recommendation:** Re-assert uniqueness inside `approve()` (reject if another APPROVED verification shares the hash), and add a partial unique index on `document_number_hash WHERE status = 'approved'`.

### [QUAL-5] `VisitService::confirm` does not re-validate `status` after acquiring the lock (TOCTOU → illegal DISPUTED→COMPLETED)
**Severity:** High
**Location:** `app/Services/Visit/VisitService.php:85-145` (guard at `:87` uses the stale model; lock at `:96` re-reads the row but never re-checks `status`).
**Description:** The state guard reads `$visit->status` from the stale passed-in model. Inside the transaction the row is re-fetched with `lockForUpdate()` but only `renter_confirmed_at` / `agent_confirmed_at` are re-read — `status` is not. If a visit transitions to `DISPUTED` (via `dispute()`, which sets only `status`, not the confirmed_at timestamps) concurrently with a `confirm()`, the confirm proceeds on the locked-but-unvalidated row and can flip `DISPUTED → COMPLETED` at `:133-135`. Contrast `VisitDisputeService::resolve` (`VisitDisputeService.php:43`), `VisitConfirmationService::penalize` (`VisitConfirmationService.php:77`) and `ReportService::review` (`ReportService.php:84`), which all re-check status after the lock.
**Impact:** Illegal state transition that silently defeats an in-flight dispute and completes a contested visit.
**Recommendation:** After the `lockForUpdate` re-fetch (`:96`), re-assert `in_array($visit->status, [SCHEDULED, PENDING])` and throw otherwise.

### [QUAL-6] `stripRole` last-admin guard is a check-then-act race → every admin can be removed
**Severity:** High
**Location:** `app/Services/Admin/UserModerationService.php:74-98` (count at `:80-82`, detach at `:93`, no transaction/lock).
**Description:** The guard counts admins and, if `> 1`, detaches the role. With no lock or transaction, two admins concurrently stripping the two remaining admins each observe `adminCount = 2` and both proceed, leaving zero administrators.
**Impact:** Low probability, catastrophic blast radius — irrecoverable lockout from every `role:admin` route (no admin can be reinstated through the API).
**Recommendation:** Wrap the count + detach in a transaction with a `lockForUpdate` on the admin-role user set, or enforce a DB-level minimum-admin guard.

### [QUAL-7] `MediaService` primary-flag toggling is unserialized and has no single-primary invariant → multiple or zero primaries
**Severity:** Medium
**Location:** `app/Services/Listing/MediaService.php:56-63` (`setPrimary` — two separate un-transactioned writes), `:22-42` (`uploadForProperty` — `$existingCount` read at `:24` is check-then-act, sets `is_primary` at `:36`); `media` table has no partial-unique index on `(mediable_type, mediable_id) WHERE is_primary = true` (migrations `2026_04_01_192326` + `2026_04_04_015847`).
**Description:** `setPrimary` clears all `is_primary` for the parent then sets one — two writes with no wrapping transaction. Two concurrent `setPrimary` calls (or a `setPrimary` interleaved with an `uploadForProperty`) can leave two rows `is_primary = true` or none. `uploadForProperty` computes `is_primary = ($existingCount === 0 && $index === 0)` from a value read before the loop, so two concurrent first-uploads to an empty property both flag their first file primary (and both compute the same `order` values, `:37`). Nothing at the DB level enforces one-primary-per-parent. The `mapPins` query (`ListingService.php:168-171`) left-joins on `is_primary = true`, so two primaries duplicate a listing's pin rows.
**Impact:** Broken "one primary image" invariant — cards/map pins render the wrong or duplicated image; some listings show none.
**Recommendation:** Wrap `setPrimary` in a transaction; in `uploadForProperty` recompute primacy under a lock or via a DB-enforced partial unique index; add that partial unique index as the backstop.

### [QUAL-8] `ReportService::submit` idempotency is check-then-act; concurrent double-submit surfaces as an uncaught 500
**Severity:** Medium
**Location:** `app/Services/Report/ReportService.php:41-63` (no transaction/lock); unique constraint `reports_reporter_target_unique` exists at `database/migrations/2026_05_17_003742_create_reports_table.php:37`.
**Description:** `submit()` does `SELECT existing … if null → create`. The DB unique on `(reporter_id, reportable_type, reportable_id)` preserves integrity, but the second concurrent insert throws an uncaught `QueryException` — so instead of the documented idempotent "return the existing row" (`ReportController.php:24-27`), the client gets a 500.
**Impact:** Documented safe-retry contract is violated under concurrency; noisy 500s and a broken frontend retry path.
**Recommendation:** Use `firstOrCreate`, or catch the unique-violation `QueryException` and return the existing row.

### [QUAL-9] Admin "active subscriptions" metric counts by `status` only, ignoring `ends_at` → inflated dashboard
**Severity:** Medium
**Location:** `app/Services/Admin/AdminMetricsService.php:82-97` (`active` and `by_audience` filter only `status = ACTIVE`).
**Description:** Because nothing ever moves a subscription off `ACTIVE` (see QUAL-11), filtering on status alone counts every subscription ever paid for — including long-expired ones — as active. The entitlement layer (`FeatureGateService::resolveActive`, `paidPlan`) correctly adds `ends_at > now`; the metric does not. Note `expiring_within_7_days` in the same method already filters on `ends_at` (`:93-95`), so the omission is inconsistent within one method.
**Impact:** Dashboard over-reports active subscriptions; revenue-adjacent decisions read wrong numbers.
**Recommendation:** Add `->where('ends_at', '>', $now)` to the `$active` base query.

### [QUAL-10] Overdue PENDING visits are never swept — an unresponsive agent leaves a permanent pending slot, no penalty
**Severity:** Medium
**Location:** `app/Services/Visit/VisitConfirmationService.php:50-54` (`processOverdue` scans only `status = SCHEDULED`); a visit stays PENDING until the agent confirms (`VisitService.php:125-127`); scheduled at `routes/console.php:19`.
**Description:** `processOverdue` only scans SCHEDULED visits. A visit stays PENDING until the **agent** confirms; if the agent never acts, the visit never becomes SCHEDULED, is never swept, never EXPIRED, and no one is penalized. Meanwhile it counts against the renter's `visits.max_concurrent_pending` cap indefinitely (`assertPendingThreshold` counts PENDING+SCHEDULED, `VisitService.php:275-280`).
**Impact:** An unresponsive agent silently consumes a renter's booking slots with no automatic resolution and no no-show accountability. Renter can self-cancel, but nothing forces closure.
**Recommendation:** Also sweep overdue PENDING visits (by `created_at`/`scheduled_at` age) — expire them and/or penalize the non-responding agent.

### [QUAL-11] Subscription lifecycle never leaves `ACTIVE`; `EXPIRED`/`CANCELLED`/`PENDING` and `cancelled_at` are dead
**Severity:** Medium
**Location:** `app/Enums/SubscriptionStatus.php` (4 cases); only `ACTIVE` is ever written (`SubscriptionService.php:70`); `CheckExpiringSubscriptions` only dispatches reminder events (`routes/console.php:15`, `SubscriptionExpiring::dispatch`); `user_subscriptions.cancelled_at` written nowhere (grep: only declared on the model).
**Description:** The only status application code writes is `ACTIVE`. `PENDING` appears nowhere outside the enum; `EXPIRED`/`CANCELLED` appear only in factory states. No production path expires or cancels a subscription, and `cancelled_at` is never set. Entitlement is saved by the time-based `ends_at > now` guard in `FeatureGateService`, so this is **not** an access-after-expiry hole — but the status column is effectively write-once and three of four states + `cancelled_at` are dead. This is what makes QUAL-9's metric wrong.
**Impact:** Half-built state machine; dead states widen the state space dishonestly and mislead readers/metrics.
**Recommendation:** Either implement the expiry/cancellation transitions (a scheduled sweep flipping `ends_at`-past rows to EXPIRED) or drop the unused states + `cancelled_at`.

### [QUAL-12] Orphaned escrow column `visits.auto_released_at` survives the Pure-SaaS pivot (dead column + dead model attributes)
**Severity:** Medium
**Location:** `app/Models/Visit.php:28` (`@property`), `:46` (`#[Fillable]`), `:67` (cast); created at `database/migrations/2026_04_05_161240_create_visits_table.php:28`; confirmed present in the live schema via Boost but never read/written in `app/` (grep: only the model + the create migration).
**Description:** `auto_released_at` was the escrow auto-release timestamp. The Phase-14 drop migration `2026_05_15_120547_drop_escrow_columns_and_currency_from_visits.php` removed `escrow_status` / `escrow_deadline_at` / `currency_id` but **missed** `auto_released_at`, which remains a live-but-dead column still fillable/cast/docblocked on the model.
**Impact:** Dead schema + dead model surface; readers may assume an escrow release mechanism still exists.
**Recommendation:** Drop the `auto_released_at` column in a migration and remove its `@property` / `#[Fillable]` / cast entries from `Visit.php`.
**Note / correction to prior draft:** The earlier draft also flagged `visits.currency` as a dead column — that is **incorrect**. The string `currency` column was dropped by `2026_04_27_100005_add_currency_id_to_visits.php:33`, and its replacement `currency_id` was dropped by the escrow-drop migration. Neither exists in the live schema (verified via Boost). `auto_released_at` is the only remaining escrow remnant on `visits`.

### [QUAL-13] `UtcDateFormatter` trait is dead code and would crash if wired up
**Severity:** Medium
**Location:** `app/Http/Traits/UtcDateFormatter.php` (whole file). No class `use`s it and neither method is called (grep).
**Description:** Beyond being unused it is broken: (a) `$user->profile->get('timezone')` — `Profile` (Eloquent model) has no key-based `get()` accessor and the column is `tz`, not `timezone` (`Profile.php:37,58`); a call would forward to the query builder and return a Collection, not a timezone string; (b) both methods declare `: string` but return `Carbon` (works only via `__toString` coercion); (c) the file omits `declare(strict_types=1)` — one of only two files in `app/` that do (see QUAL-22). Timezone conversion is done client-side per the project's timezone strategy, so this is vestigial.
**Impact:** Dead, and a latent runtime error if anyone adopts it.
**Recommendation:** Delete the trait; or if kept for future use, fix the column name (`tz`), correct the return types, and add strict_types + tests before wiring.

### [QUAL-14] Listing state machine: `publish`/`archive` are unguarded and `MarketActivityStatus::SOLD`/`RENTED` are dead
**Severity:** Medium
**Location:** `app/Services/Listing/ListingService.php:52-57` (`publish`), `:62-67` (`archive`); `app/Enums/MarketActivityStatus.php:11-12` (`SOLD`, `RENTED` — never set in `app/`, grep-verified).
**Description:** `publish` and `archive` write the target status with no source-state guard, so `publish` will flip an `ARCHIVED` listing back to `ACTIVE` (and `archive` an already-archived one). Reachable only by the owning agent on their own listings (policy-gated + `role:agent`), so not an authz hole, but the transitions are unenforced. Separately, nothing ever sets `SOLD` or `RENTED` — the lifecycle only uses `DRAFT` → `ACTIVE` → `ARCHIVED`; both cases are dead.
**Impact:** Unenforced listing lifecycle; two dead enum cases widen the state space.
**Recommendation:** Add source-state guards to `publish`/`archive` (e.g. only `DRAFT`/`ARCHIVED` → `ACTIVE`), and either wire SOLD/RENTED into a real flow or drop them.

### [QUAL-15] `typing` broadcast has no participant check
**Severity:** Low
**Location:** `app/Http/Controllers/Api/V1/Chat/ConversationController.php:75-87`; route `routes/api.php:151`.
**Description:** Unlike every other conversation action, `typing` never calls `ensureParticipant`, so any authenticated user can `POST /conversations/{conversation}/typing` and emit `TypingStarted`/`TypingStopped` onto a channel they are not part of.
**Impact:** No data disclosure (broadcast is outbound), but a non-participant can inject presence noise into others' channels.
**Recommendation:** Call `ChatService::ensureParticipant` (or a policy) before dispatching the typing events.

### [QUAL-16] Duplicate-conversation prevention has no DB backstop
**Severity:** Low
**Location:** `app/Services/Chat/ChatService.php:44,63`; `database/migrations/2026_04_05_222414_create_conversations_table.php` (no unique index on `visit_id`).
**Description:** The "one conversation per visit / per (listing,user)" rule is app-level check-then-act inside a transaction but without a row lock or unique constraint, so two concurrent creates can produce duplicate conversations.
**Impact:** Low — duplicate conversation rows; UX confusion, not a security issue.
**Recommendation:** Add a unique index on `conversations.visit_id` (and a suitable composite for the listing case).

### [QUAL-17] `TrustScore` seed block copy-pasted across five call sites
**Severity:** Low
**Location:** `app/Services/Visit/VisitConfirmationService.php:85-95`, `app/Services/Visit/VisitDisputeService.php:91-101`, `app/Services/Report/ReportService.php:139-149`, plus `TrustScoreService::recompute`/`getScore`.
**Description:** The identical `firstOrCreate(['user_id'=>…], ['score'=>config('trust.base_score'), 'total_reviews'=>0, 'disputes_won'=>0, 'disputes_lost'=>0, 'reports_against'=>0, 'no_show_count'=>0])` seed appears in five places.
**Impact:** Any change to the trust-score defaults must be made in five places — drift risk.
**Recommendation:** Extract to a single `TrustScoreService::ensureRow(int $userId)` and call it everywhere.

### [QUAL-18] Unreachable enum cases across report / payment / profile
**Severity:** Low
**Location:** Verified never written or read in `app/` (grep):
- `ReportStatus::WITHDRAWN` (`app/Enums/ReportStatus.php:12`) — `submit()` sets PENDING; `review()` only accepts UPHELD/DISMISSED (`ReportService.php:72`). `ListReportsRequest` lets an admin filter `status=withdrawn`, which always returns empty.
- `PaymentStatus::REFUNDED` (`app/Enums/PaymentStatus.php:14`) — no refund flow exists.
- `ProfileStatus::INACTIVE` (`app/Enums/ProfileStatus.php:10`) — only ACTIVE/SUSPENDED are ever set (`UserModerationService`, auth services).
(SubscriptionStatus and MarketActivityStatus dead cases are covered in QUAL-11 / QUAL-14.)
**Impact:** Dead states; a couple are filterable but never populated.
**Recommendation:** Drop the cases (and narrow the report status filter) unless a near-term feature will set them.

### [QUAL-19] `ReportService::resolveTargetUserId` uses `firstOrFail` on a reported listing → review breaks if the listing is gone
**Severity:** Low
**Location:** `app/Services/Report/ReportService.php:122-135` (`MarketActivity::query()->whereKey(...)->firstOrFail()` at `:129`), inside the `review()` transaction (`:88-92`).
**Description:** Reports store the polymorphic target by internal id. If a reported `MarketActivity` is deleted (or soft-deleted — the model uses SoftDeletes) between submission and admin review, upholding the report throws `ModelNotFoundException` (a 404) mid-transaction, blocking resolution of a legitimately pending report.
**Impact:** An admin can be unable to resolve a report whose target listing no longer exists; the report is stuck PENDING.
**Recommendation:** Handle the missing-target case explicitly (e.g. `withTrashed()` to reach the owner, or resolve to a no-penalty dismissal with an audit note) rather than letting `firstOrFail` bubble a 404.

### [QUAL-20] Unreachable `REFERRAL`/`MANUAL` arms in `resolveSource`/`resolveExpiry`
**Severity:** Low
**Location:** `app/Services/Subscription/GrantService.php:203` (`resolveExpiry`), `:224-225` (`resolveSource`).
**Description:** Both methods are only called from `issueForCampaign`, which only ever runs for LAUNCH_PROMO / SIGNUP_TRIAL / ACTION_EARNED campaigns. Referral and manual grants are built directly in `issueReferralPair` / `issueManual` and never reach these methods, so the `CampaignType::REFERRAL, CampaignType::MANUAL` match arms are dead (harmless defensive default, but they cannot be exercised).
**Impact:** Dead branches; minor.
**Recommendation:** Leave as a defensive default, or drop the arms and let a non-exhaustive `match` signal a genuinely unexpected type. No urgency.

### [QUAL-21] `sendSystemMessage()` + `MessageType::SYSTEM` are unused scaffolding
**Severity:** Info
**Location:** `app/Services/Chat/ChatService.php:216-229`, `app/Enums/MessageType.php`; `SendMessageRequest.php:40` explicitly excludes SYSTEM from client input.
**Description:** `sendSystemMessage` is never called from production code (only a test/factory reference it) and clients cannot send SYSTEM messages. Intentionally-kept scaffolding for a future system-message feature.
**Impact:** None today.
**Recommendation:** Keep if the system-message feature is imminent; otherwise trim. Noted for the record.

### [QUAL-22] Two `app/` files omit `declare(strict_types=1)` (project standard requires it)
**Severity:** Info
**Location:** `app/Http/Traits/UtcDateFormatter.php:1-3` (also dead — QUAL-13) and `app/Http/Controllers/Controller.php:1-3` (framework base stub). 263 of 265 `app/` files declare strict types.
**Description:** The project standard (CLAUDE.md) mandates `declare(strict_types=1)`. The base `Controller` is an empty abstract using `AuthorizesRequests` — harmless, but inconsistent with every sibling.
**Impact:** Consistency only.
**Recommendation:** Add `declare(strict_types=1)` to `Controller.php`; delete or fix `UtcDateFormatter.php` per QUAL-13.

### [QUAL-23] Referral-code generation is check-then-insert (negligible collision risk)
**Severity:** Info
**Location:** `app/Models/Profile.php:66-87` (`generateReferralCode` do/while existence check, then insert in `creating`).
**Description:** The generator loops until the code is unused, then the row is inserted. Two concurrent registrations could in principle generate the same 8-char code between check and insert; the DB `referral_code` unique index would reject the second insert, and — unlike the docblock's "turns any clash into a retry" — the failure is on insert, not re-generation, so it would surface as an exception rather than a retry. Keyspace is 36^8 (~2.8 trillion), so probability is effectively nil.
**Impact:** Negligible; noted for accuracy because the code comment overstates the safety.
**Recommendation:** No action needed; optionally wrap registration in a retry-on-unique-violation if referral volume ever grows enormously.

---

## Verified healthy

- **No debug leftovers:** grep for `dd(`/`dump(`/`ray(`/`var_dump`/`print_r` across `app/` returns nothing.
- **No silent-failure catch blocks:** the only `catch`/`@`-suppression sites are `CountryInferenceService.php:84,115,121` and `UpdateGeoIpDatabase.php:89,122,134,138` — all documented, intentional graceful-degradation (country inference falls through to the next signal; GeoIP cleanup swallows filesystem races). Not silent failures.
- **Events/listeners are fully wired (no orphans):** every event (`IdentityVerified`, `ProfileCompleted`, `ReviewSubmitted`, `SubscriptionExpiring`, `DisputeResolved`, `ReportResolved`, `VisitNoShow`, `LoginFromNewDevice`, chat/typing broadcasts) is dispatched from real code paths (grep-verified), and each non-broadcast event has a matching auto-discovered listener.
- **Media authorization is correct (no cross-property IDOR):** `MediaController::setPrimary`/`destroy` are behind `role:agent` + `MediaPolicy`, which resolves the owning property (direct or via `MarketActivity`) and checks `owner_id === user->id` (`MediaPolicy.php:29-50`). `setPrimary`'s clear is scoped to the same `(mediable_type, mediable_id)` parent — no cross-parent write. (The race, not the authz, is the issue — QUAL-7.)
- **Report target resolution is correct + authz-appropriate:** `SubmitReportRequest::resolveTarget` maps `user`/`listing` by UUID and returns null → controller 404 (`ReportController.php:33-38`); self-reports and own-listing reports are blocked at the service (`ReportService.php:107-116`). Reporting being open to any authenticated user is by design (throttled via `throttle:sensitive`).
- **Post-lock status re-checks are present** in `VisitDisputeService::resolve`, `VisitConfirmationService::penalize`, and `ReportService::review` (the pattern QUAL-5 is missing from `VisitService::confirm`).
- **Controllers are thin** — they delegate to services and use policies/form requests consistently; no fat-controller business logic found.
- **Rate limiting** is configured and applied (`AppServiceProvider::configureRateLimiting`, `throttle:sensitive` on verification + report submission).

<!-- AUDIT-STATUS: COMPLETE -->
