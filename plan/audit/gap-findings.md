# Plan-vs-Implementation Gap Findings

<!-- AUDIT-STATUS: IN_PROGRESS -->

Audit date: 2026-07-07
Scope: Laravel 13 backend at `D:\laragon\www\drim-home`. Read-only audit comparing planning docs (`plan/`) against implemented code (`app/`, `routes/`, `database/migrations/`, `tests/`).

Calibration note: Pure-SaaS pivot (2026-05-15, Phase 14) DELETED wallet/escrow/withdrawal/agent-earnings. Payment = CinetPay subscription only. "Missing wallet/escrow" is NOT a gap; lingering DEAD references to removed money features ARE findings.

Severity legend: Critical / High / Medium / Low / Info.

---

## Findings

### F1 — Stale "Escrow-protected visits" in shipped API doc config — Low
Contract (calibration): no lingering dead escrow references in current-claiming docs/config after Phase 14 pivot.
Status: **Violated (stale)**.
Evidence: `config/scramble.php:32` — the OpenAPI `info.description` still reads: "Drim Home — ... Escrow-protected visits, verified agents, and real-time chat." Escrow was deleted in the 2026-05-15 pivot; visits are pure scheduling now. This is a live, user-facing API-docs string (published at `/docs/api`), not a historical comment. Should read "scheduled visits" or similar.

### F2 — Dead escrow column `auto_released_at` survives on `visits` — Low
Contract: Phase 14 pivot removed escrow; residual escrow artifacts are findings. Convention: no dead columns.
Status: **Violated (dead artifact)**.
Evidence: The escrow-drop migration `2026_05_15_120547_drop_escrow_columns_and_currency_from_visits.php` dropped `escrow_status`, `escrow_deadline_at`, `currency_id` — but NOT `auto_released_at` (an escrow-era "funds auto-released to agent" timestamp, `create_visits` migration line 28). It remains in `app/Models/Visit.php` as a documented `@property` (line 28), in `#[Fillable]` (line 46), and cast to datetime (line 67). Grep across the codebase shows it is never written or read by any service/controller/resource — pure dead surface. Being fillable, it is also needlessly mass-assignable. Low risk, but contradicts the "money features fully removed" claim.

### F3 — Two of three `action_earned` grant triggers are wired but inert (no seeded campaign) — Medium
Contract 12 / trial-grant growth mechanisms: action-earned grants should reward users for key actions; grant paths should be live or explicitly deferred.
Status: **Partial**.
Evidence: The launch-growth "4 grant mechanisms" include `action_earned`. Three grant listeners fire `issueForAction`:
- `IssueGrantOnIdentityVerified` → `issueForAction($user, 'identity_verified')` — **works**; `PromotionalCampaignSeeder.php:69-71` seeds an `ACTION_EARNED` campaign with `config.trigger = 'identity_verified'`.
- `IssueGrantOnProfileCompleted.php:16` → `issueForAction($user, 'profile_completed')` — **inert**: no campaign with `trigger = 'profile_completed'` is seeded, so `GrantService::issueForAction` filters to an empty set and issues nothing.
- `IssueGrantOnReviewSubmitted.php:20` → `issueForAction($reviewer, 'reviews_count_5')` — **inert**: no campaign with `trigger = 'reviews_count_5'` is seeded either.
`PromotionalCampaignSeeder.php` only defines one `ACTION_EARNED` campaign (identity_verified). So 2 of 3 action-reward paths silently grant nothing. The `profile_completed` no-op is documented in `plan/changelog/devLog.md` (Post-audit #1: "graceful no-op ... a campaign can be added later with zero code change"); the `reviews_count_5` no-op does NOT appear to be documented anywhere. Net effect: the "reward users for completing their profile / hitting 5 reviews" growth levers described in planning are dead until campaigns are seeded. Zero-code-change to fix (insert campaign rows), but as shipped they are non-functional and the review one is an undocumented silent drop.

### F4 — `plan/regulatory_decisions.md` never updated for the 2026-05-15 pure-SaaS pivot — Medium (doc integrity)
Contract (calibration): current-claiming docs that still present removed money features as the go-forward plan are a stale/contradictory-state finding.
Status: **Violated (stale)**.
Evidence: `plan/regulatory_decisions.md` (header "Last updated 2026-04-25", "Status: Analysis complete") still presents the closed-loop wallet, `WalletController::withdraw`, agent-earnings ledger, and the D3 rescope (agent payout + renter refund) as **DECIDED / ratified go-forward architecture** (see its sections 4, 6, 7 — "DECIDED (2026-04-25) — Adopt Posture 1", "Rescope D3", "Phase 11 EXPANDED — both payment flows supported (direct + wallet)"). All of this was deleted by the Phase 14 pivot (wallet/escrow/withdrawal/D3 gone; payment is CinetPay subscription-only). The doc carries no superseded/pivot banner, so a reader (or lawyer, which this doc is explicitly written for) would take the wallet posture as current. This is the single most consulted regulatory doc and it contradicts the shipped state. The pivot IS captured elsewhere (`plan/context.md` later entries, e.g. lines 2252-2268 "No money anywhere", and MEMORY "Regulatory posture (Pure SaaS)") — it was simply never propagated here.

### F5 — `plan/strategy.md` schema sections present superseded (pre-pivot) design as current — Low (doc staleness)
Status: **Violated (stale)**.
Evidence: `plan/strategy.md` "Database Schema (by domain)" still documents, as the design: `wallets` + `wallet_transactions` + pre-pivot `payment_transactions` (`wallet_id`), the full escrow state machine on `visits` (`escrow_status`, `escrow_deadline_at`, silence=consent 48h), a `disputes` table with an appeal flow (`appeal_by`/`appeal_resolved_by`, "losing party can appeal once"), and `subscription_plans`/`subscription_features` (the shipped code uses `plans`/`features`/`plan_feature`/`user_grants`, `visit_dispute_resolutions` with no appeal, and no escrow/wallet). Note the inconsistency: the "Notifications (DB-driven)" subsection WAS given a "Superseded for Phase 10 launch" banner, but the Wallet/Payments, Visits/Escrow, Disputes, and Subscriptions subsections were not — so those read as current design while being fully superseded by shipped code. The SoftDeletes / FK-strategy / index tables in the same file also still list dropped tables (`wallets`, `wallet_transactions`, `disputes`). Historical planning value is fine, but nothing marks these as superseded.

### F6 — `plan/strategy.md` Module Boundaries lists middleware that was never built — Low
Status: **Violated (stale)**.
Evidence: `plan/strategy.md` "Module Boundaries" lists middleware `EnsureRole, EnsurePhoneVerified, EnsureIdVerified, EnsureAgentVerified`. Only three middleware exist (`app/Http/Middleware/`): `EnsureRole`, `EnsureIdVerified` (alias `verified.id`), `EnsureActiveAccount` (alias `active`, added Phase 12.1 and NOT in the doc list). `EnsurePhoneVerified` (phone-OTP gate — OTP deferred per `point_of_attention.md`) and `EnsureAgentVerified` (unverified-agent gating — the associated "no escrow visits" restriction is moot post-pivot) were never built. These are consistent with documented deferrals (phone OTP, agent limits), but the doc still names them as part of the architecture and omits the one that actually shipped.

### F7 — Stale inline comment: "controller-mapped 500" after 422 standardization — Info
Status: **Violated (stale comment)**.
Evidence: `app/Services/Visit/VisitService.php:264-270` docblock on `assertPendingThreshold` states it uses `HttpResponseException` "so this surfaces as a proper 429 instead of the controller-mapped 500 used by the other domain-rule violations above." Since Post-audit #2 (`BusinessRuleException`), those "other domain-rule violations" render as **422**, not 500. The comment predates the standardization and now misdescribes sibling behavior. Cosmetic; no runtime effect.

### F8 — Early `plan/context.md` dispute design (AI triage + appeal) superseded by shipped Phase 9.2, cross-reference absent — Info
Status: **Superseded (documented in same log, no cross-link)**.
Evidence: `plan/context.md` (2026-04-03, lines ~473-483) specifies "Dispute Resolution — AI TRIAGE + ADMIN ESCALATION" with AI auto-resolve and an appeal process ("losing party can appeal once, re-reviewed by a different admin"). The shipped Phase 9.2 (`VisitDisputeService`, `visit_dispute_resolutions`) is admin-only, has **no** AI triage and **no** appeal — a resolution is final (documented later in the same running log at line ~1994: "A single decision is final ... Phase 12 will add a support-driven reversal UI if launch data shows we need it"). No AI/appeal code exists (`grep appeal` over `app/` = 0 hits). This is a legitimate descope captured by a later log entry, not a silent drop — but the two context.md sections coexist without a cross-reference, so a reader hitting the earlier section first would believe AI-triage/appeals are in scope.

---

## Contract Verification Table

| # | Contract | Status | Evidence |
|---|----------|--------|----------|
| 1 | UUIDs external / int IDs internal (`HasUuid`, route key `uuid`, resources return `uuid` as `id`, requests `exists:table,uuid`) | **Implemented** | `HasUuid.php` (auto-gen + `getRouteKeyName='uuid'`); resources emit `'id'=>$this->uuid` (`PublicUserResource.php:30`, `VisitResource.php:27`); all FK form-request rules use `exists:…,uuid` (`StorePropertyRequest.php:23-24`, `IssueGrantRequest.php:23-24`, etc.); `subscribe` uses `{plan:uuid}` (`routes/api.php:165`) |
| 2 | No contact PII cross-user/public; `PublicUserResource` slim; `UserResource` self+admin only | **Implemented** | `PublicUserResource.php` omits email/phone/verification/social; `UserResource.php:30-36` = slim spread + 6 PII fields; used only on self endpoints; `tests/Feature/Security/PiiExposureTest.php` |
| 3 | Errors: authz→403 (policies+`AuthorizesRequests`); domain→422 via `BusinessRuleException` (machine code); invalid OAuth state→403; server faults→500 | **Implemented** | `BusinessRuleException` (422+code) thrown across services; `OAuthStateService::consume` throws `InvalidOAuthStateException` (403) for all 5 untrusted-input cases (`OAuthStateService.php:56-93`); genuine 500s retained (pepper-empty etc.) per devLog Post-audit #2 |
| 4 | Rate limiting: `api` 60/min, `sensitive` 5/min on verification+report, `webhook` 60/min/IP, auth `throttle:10,1` | **Implemented** | `AppServiceProvider.php:62-69`; `routes/api.php` — auth group `throttle:10,1` (52), group `throttle:api` (82), `sensitive` on POST /reports (129) + POST /verification (183), `throttle:webhook` on webhook (61) |
| 5 | KYC gate (`verified.id`) on POST `/visits` + POST `/reviews` | **Implemented** | `routes/api.php:132,138`; `EnsureIdVerified.php` → 403 `IDENTITY_VERIFICATION_REQUIRED` |
| 6 | Suspension (`active`)→403 ACCOUNT_SUSPENDED + tokens revoked; role gating | **Implemented** | `EnsureActiveAccount.php`; `UserModerationService::suspend` sets SUSPENDED + `tokens()->delete()` (`:33-34`); `active` on whole auth group (`routes/api.php:82`); `EnsureRole` for `role:agent`/`role:admin` |
| 7 | Trust scores: `firstOrCreate` before increment; no-show+dispute+report feed `recompute` | **Implemented** | `TrustScoreService::recompute` (`firstOrCreate` :18); `VisitConfirmationService::penalize` firstOrCreate+increment+recompute (:85-103); `VisitDisputeService::applyReputationPenalty` (:91-108); `ReportService` (devLog 9.3) |
| 8 | Concurrent-booking throttle `VISIT_MAX_CONCURRENT_PENDING` (3)→429 | **Implemented** | `VisitService::assertPendingThreshold` → 429 `TOO_MANY_PENDING_VISITS` (:271-289); `config/visits.php:24` default 3, overridable via `platform_setting` |
| 9 | Feature gating: `tier_rank` ordering; `plan_feature.value` JSONB; grace (7d); active beats grace | **Implemented** | `FeatureGateService` `orderByDesc('plans.tier_rank')` + usort; `plan_feature.value` jsonb (`create_plan_feature_table.php:17`), `json_decode`d (:207); grace `platform_setting('subscription.grace_days',7)` (:233); `resolveActive` before grace (:222-235) |
| 10 | CinetPay webhook: HMAC before parse; empty secret fails closed; amount-mismatch=FAILED; idempotent; open-redirect defense | **Implemented** | `PaymentWebhookController::verifySignature` HMAC on raw `getContent()` before `handleWebhook`, empty secret→false (`:43-45`); `PaymentService::handleWebhook` idempotent on `gateway_transaction_id` + `lockForUpdate` (:131-153); amount mismatch→FAILED (:158-171); `resolveReturnUrl` host==frontend check (:269-285). (Low-confidence note: HMAC computed over raw body + `X-CinetPay-Signature` header; CinetPay's real callback uses an `x-token` over concatenated POST fields — verify against gateway docs, but not a plan-vs-impl gap) |
| 11 | SoftDeletes broad EXCEPT append-only (admin audit, visit_dispute_resolutions, report-status transitions, verification audit) | **Implemented** | `visit_dispute_resolutions` no softDeletes + unique(visit_id) (migration); `admin_audit_logs`/`verification_audit_logs` append-only (devLog 12.1 / strategy); reports keep softDeletes but status transitions are append-only (context.md:1994) |
| 12 | Deferred/cancelled genuinely absent + documented: D3, translations, phone OTP, landlord Phase 2 | **Implemented (mostly)** | D3: no `EarningsService`/`RefundService`/withdraw endpoint (grep 0); landlord: `UserRole` = renter/agent/admin only; phone OTP: no OTP flow/middleware. See F3 for the one growth path that is neither live nor cleanly deferred |
| 13 | Promised tests for critical paths | **Implemented** | authz negatives (Visit/Chat/Review tests), webhook idempotency (`SubscriptionWebhookTest`), suspension (`EnsureActiveAccountTest`), grant/grace (`GrantServiceTest`,`GracePeriodTest`,`EndToEndLifecycleTest`), no-show (`NoShowMechanicTest`), dispute (`ResolveDisputeTest`), report (`SubmitReportTest`,`AdminReviewReportTest`), PII (`PiiExposureTest`), rate limit (`RateLimitTest`) |
| — | Money features fully removed (Phase 14) | **Implemented (2 residuals)** | Enums clean (no Escrow/Wallet enums; `PaymentPurpose` = subscription_charge only; `VisitStatus` has no escrow states); `payment_transactions` rebuilt without `wallet_id`/`visit_id`; no `Wallet` model/controller. Residuals: F1 (scramble desc), F2 (`auto_released_at` column) |
| — | Events dispatched ↔ listeners (esp. `ProfileCompleted`) | **Implemented** | All 8 domain events have both a dispatch site and ≥1 listener (`ProfileCompleted`→`ProfileService.php:37`; full map verified via grep). Chat events broadcast to Reverb (no listener needed). No orphan events/listeners |
| — | Conventions: strict types, enum casts, `restrictOnDelete`, UUID on exposed tables | **Implemented** | `declare(strict_types=1)` throughout; models cast columns to string-backed enums; FKs use `restrictOnDelete`/`nullOnDelete`/`cascadeOnDelete` per strategy §3; `uuid` unique on exposed tables |

<!-- AUDIT-STATUS: COMPLETE -->


