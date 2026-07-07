# drim-home Backend Audit — 2026-07-07

Full audit / code review of the **Laravel backend** (`app/`, `routes/`, `database/`, `config/`, dependencies). Frontends were out of scope (bare wireframe skeletons). Read-only: **no code was changed**. Findings are GitHub-issue-ready and feed the tracker — nothing here has been fixed.

- **Model:** Opus 4.8, four parallel domain agents (security, performance, gap, quality/dead-code).
- **Baseline (verified):** Laravel Pint clean; **577 tests / 1577 assertions green**; `composer audit` = 24 advisories / 12 packages.
- **Every High finding was re-verified against source by the orchestrator** (spot-check pass, see "Verification verdicts").
- Per-domain detail lives in `plan/audit/{security,performance,gap,quality}-findings.md`.

**Calibration:** the platform is **Pure SaaS** (2026-05-15 pivot) — it never touches transactional money. No wallet/escrow/withdrawal/payout; payment = CinetPay subscription only; visits are pure scheduling. "Missing wallet/escrow" is **not** a finding; lingering **dead** escrow artifacts **are**.

---

## Headline

The application-layer security model is **fundamentally sound** — UUID route keys, owner/party-scoped policies on every mutating resource, server-set ownership fields (no mass-assignment of `role`/`renter_id`/etc.), parameter-bound queries (no SQLi), a correctly-ordered CinetPay webhook (HMAC-before-parse + server-to-server re-verify + amount cross-check), and signed one-shot PKCE OAuth state. There is **no exploitable Critical in application code**.

The real risk is concentrated in two places:
1. **An out-of-date dependency tree** (24 advisories, incl. a Critical-rated RCE and a pre-auth-reachable framework CVE) — highest severity, lowest effort to fix.
2. **A recurring check-then-act concurrency pattern** across trust/economic flows (grants, KYC, booking, dispute, last-admin) that lacks DB-level constraints or locks.

Plus one genuine app-layer authorization bug (IDOR in `createConversation`) and two scale bombs (N+1 on every listing list; missing geo-fence index).

---

## Severity × domain matrix

| Severity | Security | Quality/Dead-code | Performance | Gap | **Total** |
|---|---|---|---|---|---|
| **Critical** | 0 | 0 | 0 | 0 | **0** |
| **High** | 5 | 6 | 2 | 0 | **13** |
| **Medium** | 3 | 8 | 5 | 2 | **18** |
| **Low** | 5 | 6 | 4 | 4 | **19** |
| **Info** | 3 | 3 | 1 | 2 | **9** |
| **Total** | **16** | **23** | **12** | **8** | **59** |

> ~4 of these are the same issue seen from different angles (dedup notes below), so effective unique count ≈ 55.
> `SEC-1` carries an advisory severity of **Critical** but is rated **High** here for reachability (require-dev, suppressed in production).

**Cross-domain duplicates (same root issue, multiple agents):**
- Escrow remnant `visits.auto_released_at` → **F2** (gap) = **QUAL-12** (dead column) = **LOW-3** (dead index).
- Grant idempotency race → **QUAL-2** (campaign + referral) ⊇ **MED-2** (referral pair).
- Typing indicator missing participant check → **SEC-10** = **QUAL-15**.

---

## Top 3 risks

### 1. Outdated dependency tree — 24 advisories / 12 packages
A single Critical-rated RCE (`dedoc/scramble` `CVE-2026-44262`, installed 0.13.17 ∈ affected ≤0.13.21) and a **pre-auth-reachable** Laravel CRLF injection in the default `email` validation rule (`CVE-2026-48019`, installed 13.3.0 ∈ affected ≤13.9.0, exercised by `RegisterRequest`/`LoginRequest`), plus outdated Symfony (`http-kernel`/`mime`/`mailer`/`routing`), `guzzle`/`psr7`, and `phpseclib`. **Mostly fixed by one batched `composer update` + two constraint pins.** Highest severity, lowest effort — do this first.

### 2. Check-then-act concurrency across trust & economic flows
The same `SELECT … first(); if null → create/update` pattern — no lock, no transaction, no backing unique index — recurs in five security-relevant places:
- **QUAL-2** duplicate promotional/referral **grants** → free paid-tier time (economic).
- **QUAL-4** two accounts **KYC-verify on one identity** (no re-check at `approve()`; no race even required).
- **QUAL-5** **DISPUTED → COMPLETED** TOCTOU in `confirm()` (silently defeats an in-flight dispute).
- **QUAL-6** **last-admin** removal race → zero administrators (catastrophic, rare).
- **QUAL-3** booking double-submit (integrity; renter races self).
Uniform fix: partial unique indexes + transactional `firstOrCreate`/`lockForUpdate` + post-lock status re-validation.

### 3. IDOR in `ChatService::createConversation` (QUAL-1)
The duplicate-conversation short-circuit (`ChatService.php:44–47`) returns the conversation — with `participants.user` + `latestMessage` eager-loaded — **before** the "are you a party to this visit?" check (`:49–51`). A non-party who holds a valid visit UUID receives the conversation envelope (participant identities + latest message). Trivial fix (reorder the guard above the short-circuit). *Practical exploitability is gated by knowing a non-enumerable visit UUID, but the ordering is an unambiguous authz defect — the sibling `market_activity_id` branch is correctly scoped.*

---

## Verification verdicts (High findings, re-checked against source)

| Finding | Verdict | Note |
|---|---|---|
| SEC-1 scramble RCE | ✅ Confirmed | `composer audit`: installed 0.13.17 ∈ affected. Effective High (require-dev, prod-suppressed). |
| SEC-2 Laravel CRLF email rule | ✅ Confirmed | `composer audit`: 13.3.0 ∈ ≤13.9.0; reachable pre-auth via register/login validators. |
| SEC-3/4/5 Symfony / phpseclib | ✅ Confirmed | Present in tree; **low current reachability** (no Symfony authz attributes, no user-controlled mail path today). |
| QUAL-1 IDOR createConversation | ✅ Confirmed | Read `ChatService.php:40–54`; ordering bug real; exploit needs a leaked visit UUID. |
| QUAL-2 grant race | ✅ Confirmed | `GrantService.php:99–141,172–195` are SELECT-then-create, no unique index. Economic value; needs concurrent delivery. |
| QUAL-3 booking race | ✅ Confirmed — **suggest Medium** | `assertBookable` at `:35` is outside the txn at `:37`. Real, but blast radius = renter racing themselves (integrity, not security). |
| QUAL-4 duplicate KYC identity | ✅ Confirmed | `approve():86–103` never re-checks the document hash; two pre-approval submits → two verified accounts. **No race required.** |
| QUAL-5 DISPUTED→COMPLETED TOCTOU | ✅ Confirmed | `confirm():96` re-locks but never re-reads `status`; reachable via confirm→dispute→confirm interleave. |
| QUAL-6 last-admin race | ✅ Confirmed | `stripRole():80–93` count-then-detach, no lock. Catastrophic impact, low probability. |
| PERF HIGH-1 N+1 currency/country | ✅ Confirmed | `MarketActivityResource.php:21` unconditional `loadMissing`; 5 list queries don't eager-load. |
| PERF HIGH-2 missing geo-fence index | ✅ Confirmed | PG `foreignId()->constrained()` does not index; no `(country_id,status,created_at)` composite. |

---

## Recommended fix order

### Wave 0 — Dependency refresh (do now; low-effort, highest severity)
- **SEC-2…SEC-7:** one batched `composer update` on framework + Symfony 8.0.x line + guzzle/psr7 + phpseclib; re-run `composer audit` + `php artisan test`.
- **SEC-1 + SEC-8:** upgrade `dedoc/scramble` to ≥0.13.22 and replace the `*` constraints (`dedoc/scramble`, `laravel/reverb`) with bounded caret constraints. Confirm production deploys use `--no-dev`.
- Exit criteria: `composer audit` returns zero advisories (or documented exceptions); tests green.

### Wave 1 — Data-integrity / concurrency (correctness)
Add DB constraints + wrap issuance/transitions in transactions with locks:
- **QUAL-2 / MED-2:** partial unique indexes on `user_grants` (`(user_id,campaign_id)`; referral tuples) + transactional `firstOrCreate`.
- **QUAL-4:** re-assert document-hash uniqueness inside `approve()` + partial unique `document_number_hash WHERE status='approved'`.
- **QUAL-5:** re-check `status` after the `lockForUpdate` re-fetch in `confirm()`.
- **QUAL-6:** wrap last-admin count+detach in a transaction/lock (or DB-level minimum-admin guard).
- **QUAL-3:** move booking guards inside the txn + partial unique `(renter_id, market_activity_id)` for non-terminal statuses.
- **QUAL-8:** `ReportService::submit` → `firstOrCreate` (unique already exists; currently throws 500 on race).
- **QUAL-7:** single-primary invariant on `media` (partial unique index) + transactional `setPrimary`.
- **QUAL-16:** unique index on `conversations.visit_id` (+ composite for the listing case).

### Wave 2 — Authorization & hardening
- **QUAL-1:** reorder the party check above the duplicate short-circuit; scope the visit lookup to the caller's conversations.
- **SEC-10 / QUAL-15:** add `ensureParticipant` to `typing()`.
- **SEC-11:** remove `status` from `Profile` `$fillable`; mutate only via service methods.
- **SEC-9:** constant-time dummy-hash on the login not-found path.
- **SEC-12:** per-(email+IP) login limiter + lockout.
- **SEC-13:** product decision — should self-service agents publish listings without `verified.id`?

### Wave 3 — Performance / scale
- **HIGH-1:** gate `currency`/`country` behind `whenLoaded()` in `MarketActivityResource` + add to `with([...])` on the 5 list queries.
- **HIGH-2:** `index(['country_id','status','created_at'])` on `market_activities`.
- **MED-1:** `index(['user_id','conversation_id'])` on `conversation_participants`.
- **MED-3:** `chunkById` + `ShouldQueue` notifications in `processOverdue`/`CheckExpiringSubscriptions`; move `VisitNoShow` dispatch out of the lock.
- **MED-4:** short-TTL cache on admin overview + `created_at`/`(status,ends_at)` indexes.
- **MED-5:** `pg_trgm` GIN index for admin user search.
- **LOW-1/2/4:** cache reference-data + location tree; single-execution `mapPins`.

### Wave 4 — Dead code & doc hygiene
- **F2 / QUAL-12 / LOW-3:** drop `visits.auto_released_at` (column + model `@property`/`#[Fillable]`/cast) and the dead `(status, escrow_deadline_at)` index; add `(status, scheduled_at)`.
- **F1:** fix `config/scramble.php:32` "Escrow-protected visits" API-docs string.
- **F4/F5/F6/F8:** superseded banners on `regulatory_decisions.md` + `strategy.md`; cross-link the descoped dispute design.
- **QUAL-9/10/11/14:** subscription "active" metric should filter `ends_at`; sweep overdue PENDING visits; implement or drop the dead subscription/listing states.
- **QUAL-13/18/20/21/22/23:** delete dead `UtcDateFormatter` trait; drop unreachable enum cases; extract the copy-pasted TrustScore seed; add `strict_types` to base `Controller`.

---

## Full findings index

Detail (evidence, impact, recommendation, acceptance criteria) is in the per-domain files. Summary below.

### Security — `plan/audit/security-findings.md`
| ID | Sev | Summary |
|---|---|---|
| SEC-1 | High* | `dedoc/scramble` RCE `CVE-2026-44262` (installed 0.13.17); advisory Critical, effective High (require-dev + prod-suppressed) |
| SEC-2 | High | `laravel/framework` 13.3.0 — CRLF injection in default email rule (pre-auth) + signed-URL path confusion |
| SEC-3 | High | `symfony/http-kernel` 8.0.8 — HEAD method-filter bypass (low reachability: no Symfony authz attributes) |
| SEC-4 | High | `symfony/mime`/`mailer` — CRLF/SMTP/header injection (no user-controlled mail path today) |
| SEC-5 | High | `phpseclib` — OID-decode DoS + AIA SSRF (reachability via Apple OAuth/cert paths) |
| SEC-6 | Medium | `guzzle` 7.10 + `psr7` 2.9 — CRLF / host confusion / proxy downgrade |
| SEC-7 | Medium | Symfony routing/http-foundation/yaml/polyfill-intl-idn assorted CVEs |
| SEC-8 | Medium | Wildcard `*` version constraints (`laravel/reverb`, `dedoc/scramble`) — supply-chain hazard |
| SEC-9 | Low | Login user-enumeration via response timing (hash skipped on missing user) |
| SEC-10 | Low | Typing indicator broadcast without participation check *(= QUAL-15)* |
| SEC-11 | Low | `Profile.$fillable` includes `status` (latent mass-assignment / moderation bypass) |
| SEC-12 | Low | Login/register brute-force protection is per-IP only, no account lockout |
| SEC-13 | Low | Self-service agent role at registration, no identity gate on publish (needs product decision) |
| SEC-14 | Info | Sanctum tokens minted with wildcard abilities |
| SEC-15 | Info | CORS wildcard headers/methods with credentials (origins are bounded — low risk) |
| SEC-16 | Info | `APP_DEBUG=true` in committed `.env.example` (real `.env` not tracked) |

### Quality / dead code — `plan/audit/quality-findings.md`
| ID | Sev | Summary |
|---|---|---|
| QUAL-1 | High | IDOR: `createConversation` returns existing visit-conversation before the party check |
| QUAL-2 | High | Grant idempotency is check-then-act, no DB constraint → duplicate free paid-tier time |
| QUAL-3 | High (→Med) | Booking preconditions run outside the txn/lock → double-submit bypass |
| QUAL-4 | High | Duplicate-document check at submit not approval → two accounts verify on one identity |
| QUAL-5 | High | `confirm()` doesn't re-check `status` after lock → illegal DISPUTED→COMPLETED |
| QUAL-6 | High | `stripRole` last-admin guard is a race → all admins removable |
| QUAL-7 | Medium | MediaService primary-flag toggling unserialized, no single-primary invariant |
| QUAL-8 | Medium | `ReportService::submit` race surfaces as uncaught 500 (unique exists; not caught) |
| QUAL-9 | Medium | Admin "active subscriptions" counts by `status` only, ignores `ends_at` → inflated |
| QUAL-10 | Medium | Overdue PENDING visits never swept — unresponsive agent holds a slot, no penalty |
| QUAL-11 | Medium | Subscription lifecycle never leaves `ACTIVE`; 3 states + `cancelled_at` dead |
| QUAL-12 | Medium | Orphaned escrow column `visits.auto_released_at` *(= F2 / LOW-3)* |
| QUAL-13 | Medium | `UtcDateFormatter` trait is dead **and** would crash if wired up |
| QUAL-14 | Medium | `publish`/`archive` unguarded transitions; `SOLD`/`RENTED` enum cases dead |
| QUAL-15 | Low | `typing` broadcast has no participant check *(= SEC-10)* |
| QUAL-16 | Low | Duplicate-conversation prevention has no DB backstop |
| QUAL-17 | Low | TrustScore seed block copy-pasted across 5 call sites |
| QUAL-18 | Low | Unreachable enum cases (`ReportStatus::WITHDRAWN`, `PaymentStatus::REFUNDED`, `ProfileStatus::INACTIVE`) |
| QUAL-19 | Low | `resolveTargetUserId` `firstOrFail` on a reported listing → review breaks if listing gone |
| QUAL-20 | Low | Unreachable `REFERRAL`/`MANUAL` arms in `resolveSource`/`resolveExpiry` |
| QUAL-21 | Info | `sendSystemMessage()` + `MessageType::SYSTEM` unused scaffolding |
| QUAL-22 | Info | Two `app/` files omit `declare(strict_types=1)` |
| QUAL-23 | Info | Referral-code generation check-then-insert (negligible collision risk) |

### Performance — `plan/audit/performance-findings.md`
| ID | Sev | Summary |
|---|---|---|
| HIGH-1 | High | N+1 on `currency`+`country` in every listing list (5 endpoints; `MarketActivityResource:21`) |
| HIGH-2 | High | Missing `(country_id,status,created_at)` index for geo-fenced search (PG doesn't auto-index FKs) |
| MED-1 | Medium | `conversation_participants.user_id` unindexed — drives conversation-list lookup |
| MED-2 | Medium | Referral-pair idempotency no unique constraint *(⊂ QUAL-2)* |
| MED-3 | Medium | Scheduled scans load whole tables, sync notifications, one inside a `lockForUpdate` txn |
| MED-4 | Medium | Admin overview ~12 uncached aggregates; some hit unindexed scans |
| MED-5 | Medium | Admin user search leading-wildcard ILIKE on 4 columns → seq scan of `users` |
| LOW-1 | Low | Reference-data endpoints re-query tiny static tables every request |
| LOW-2 | Low | Location tree recomputes per-node listing counts every request |
| LOW-3 | Low | Dead escrow index/columns on `visits` *(= QUAL-12/F2)* + better scheduler scan index |
| LOW-4 | Low | Map endpoint executes its full multi-join query twice per request |
| INFO-1 | Info | `FeatureGateService` per-request-only cache (intentional; documented) |

### Plan-vs-implementation gap — `plan/audit/gap-findings.md`
Verdict: **backend strong** — all 13 contracts implemented, Pure-SaaS pivot applied cleanly. All 8 findings are doc-staleness or dead artifacts, no functional gaps.
| ID | Sev | Summary |
|---|---|---|
| F3 | Medium | `profile_completed` + `reviews_count_5` grant triggers fire but no campaign seeded → silent no-grant (`reviews_count_5` undocumented) |
| F4 | Medium | `regulatory_decisions.md` still presents deleted wallet/escrow/D3 as go-forward (no superseded banner) |
| F1 | Low | `config/scramble.php:32` API-docs string still advertises "Escrow-protected visits" |
| F2 | Low | Dead escrow column `auto_released_at` on `visits` *(= QUAL-12/LOW-3)* |
| F5 | Low | `strategy.md` schema sections present superseded wallet/escrow design as current |
| F6 | Low | `strategy.md` names unbuilt middleware (`EnsurePhoneVerified`, `EnsureAgentVerified`); omits shipped `EnsureActiveAccount` |
| F7 | Info | Stale "controller-mapped 500" comment (now 422) in `VisitService` |
| F8 | Info | Early context.md dispute design (AI triage + appeal) superseded, no cross-link |

---

## Verified healthy (checked, found sound)

- **AuthZ/IDOR core:** UUID route keys; owner/party policies on every mutating resource; nested resources scoped in services; no cross-user token deletion.
- **Mass assignment:** ownership/status fields set server-side; registration `role` locked to Renter/Agent; no `update($request->all())` on sensitive models (except latent SEC-11).
- **Injection:** all raw SQL is constant/parameter-bound; search sort whitelisted; no `eval`/`exec`/`unserialize`.
- **File uploads:** mime + mimetype double-check, size caps, no SVG, hashed filenames, private disks, gated downloads.
- **Webhook:** HMAC over raw body before processing; idempotent; server-to-server re-verify + amount cross-check inside `lockForUpdate`.
- **OAuth/SSRF:** signed, TTL-bound, one-shot PKCE state; return-URL host validated; all outbound targets config-derived.
- **PII discipline:** email/phone kept out of cross-user resources; verification doc numbers HMAC-peppered.
- **Post-lock status re-checks present** in dispute/penalize/report paths (the pattern QUAL-5 is missing).
- **Events/listeners fully wired** (no orphans); **no debug leftovers**; **no silent-failure catches** (the few catches are documented graceful-degradation).
- **Media authz correct** (the QUAL-7 issue is the race, not authorization); **report target resolution correct**.
