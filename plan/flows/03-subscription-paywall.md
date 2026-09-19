# 03 — Subscription lifecycle → paywall

A **soft** paywall. Nothing is ever seized: access degrades through a grace window and then falls back to the free tier's allowance rather than to zero. The one hard consequence — listings coming down — is the quota sweep in #101 slice 2.

```mermaid
flowchart TB
  subgraph USER["User"]
    U1["Sign up"]
    U2["Use platform"]
    U3["POST /subscriptions/{plan}/subscribe"]
    U4["Pay on CinetPay"]
    U5["Choose what to republish"]
  end

  subgraph SYSTEM["System (request-time)"]
    S1["GrantService issues<br/>a signup-trial grant per live campaign<br/>(an Agent Pro trial; renter campaigns off)"]
    S2["FeatureGateService.resolve<br/>active → grace → null"]
    S3{"Effective plan?"}
    S4["Free-tier floor<br/>ListingQuotaService.limitFor"]
    S5["Redirect URL + payment UUID"]
    S6["SubscriptionService.activateFromPayment<br/>idempotent on cinetpay_ref"]
  end

  subgraph SCHEDULED["Nightly jobs"]
    J0["subscriptions:expire-lapsed 03:00<br/>status → EXPIRED, bookkeeping only"]
    J1["subscriptions:check-expiring 09:00<br/>fires 3 days ahead + listings_at_risk"]
    J2["listings:enforce-quota 04:00"]
    J3{"active listings ><br/>current limit?"}
    J4["ALL active listings → DRAFT<br/>+ mail with new allowance"]
  end

  subgraph CINETPAY["CinetPay"]
    C1["Hosted payment page"]
    C2["POST /payments/webhook<br/>HMAC-SHA256 signed"]
  end

  U1 --> S1 --> U2 --> S2 --> S3
  S3 -->|active grant or subscription| P1["Paid entitlements"]
  S3 -->|expired, within grace| P2["Paid entitlements<br/>+ upgrade banner"]
  S3 -->|grace closed| S4
  S3 -.->|row past ends_at| J0
  J1 -->|SubscriptionExpiring| N1["Reminder notification"]
  N1 --> U3
  U3 --> S5 --> C1 --> U4 --> C2
  C2 -->|signature ok, amount matches| S6 --> P1
  C2 -->|amount mismatch| F1["Payment FAILED<br/>fraud signal"]
  S4 --> J2 --> J3
  J3 -->|no| Z1["Nothing happens"]
  J3 -->|yes| J4 --> U5
  J3 -->|limit is -1 unlimited| Z1
```

## The three states the UI must distinguish

`FeatureGateService` resolves to one of three, and they look different to a user:

| State | Entitlements | What the UI shows |
|---|---|---|
| **Active** | full paid | normal |
| **In grace** | still full paid | upgrade banner — `isInGracePeriod()` is exposed on `SubscriptionResource` precisely so the UI can surface this |
| **Lapsed** | free-tier floor | reduced allowance, publishing may now be blocked |

Grace is `platform_setting('subscription.grace_days')`, default 7, admin-editable. **Active beats grace even at a lower tier**, and inside the grace window the *most recently expired* record wins — not the highest tier. Both rules are already shipped and neither is guessable from the UI.

## What is on sale (#130, decision D4)

**Only plans with an enforced entitlement are sold.** Of the seeded features, only `max_active_listings` is read anywhere in the code. So Agent Premium buys nothing Pro doesn't, and Renter Explorer and Renter Premium buy nothing at all. Those three are `is_active = false`: still seeded, still resolving any grant or subscription already issued against them, but refused at subscribe (`422 PLAN_NOT_AVAILABLE`).

| Audience | On sale | Trial granted by campaigns |
|---|---|---|
| Agent | Free, Pro | **Pro**: signup trial, identity bonus, referral (launch promo ships off) |
| Renter | Free | **none**: all four renter campaigns ship off |

A plan goes back on sale when it gets its first real feature. That is a deliberate act (a migration or an operator), never a seeder side effect: `PlanSeeder` writes `is_active` on create only.

**For the UI:** pricing and trial copy must come from the API, not the seed data. The pricing page lists Agent Free and Pro, and renters see no paid tier and no "trial" wording.

**`GET /plans` (#132)** is that API: public, optional `?audience=agent|renter`, active plans only, grouped by audience in tier order. Each plan carries its `id` (the UUID `POST /subscriptions/{plan}/subscribe` takes), price, currency, billing period and `entitlements`: **enforced features only**, always a JSON object (`{}` when empty). There's no description, because the client renders its own translated copy from the entitlements. "Enforced" is declared in code by `App\Enums\EnforcedFeature`: implementing a feature means adding its case there, and that is what puts it on the pricing page.

✅ **`GET /subscriptions/current` matches (#141).** `effective_plan` and `paid_plan` use the same `PublicPlanResource`, so My plan and the pricing page describe a plan identically: enforced `entitlements` only, and no seeded description. The admin-shaped `PlanResource`, with every seeded feature, stays on `GET /admin/plans`, which is where features are configured.

## What this changes for the UI

**The reminder is the last kind moment.** `subscriptions:check-expiring` fires 3 days ahead. After that, grace passes silently and the quota sweep lands. Slice 2 adds a warning to that reminder for agents who would actually lose listings — which makes the reminder the single highest-value notification in the product.

**The sweep unpublishes everything, not the excess.** An agent with 3 live listings and an allowance of 2 loses all 3. Deliberate: the platform refuses to make an editorial choice about which of an agent's listings deserves to survive. The consequence for the UI is a **republish-selection screen** — the agent signs in, sees what came down, and picks what goes back up. That screen does not exist and is not optional.

**Payment leaves the app.** CinetPay is a hosted redirect, so the SPA needs a return-handling route and must tolerate the user closing the tab — activation happens on the *webhook*, not on the return. The return page should read state from `GET /subscriptions/current`, never assume success from the redirect.

## ✅ The status column now tells the truth (audit #51 — PR #112)

`user_subscriptions.status` used to never leave `ACTIVE`: a subscription that ended last month still described itself as active. Entitlement was never affected — every resolver requires `ends_at > now` — but the column lied to anything reading it directly, including the admin metrics.

`subscriptions:expire-lapsed` (daily **03:00 UTC**) now flips lapsed rows to `EXPIRED`. `CANCELLED` rows are left alone: cancellation is a deliberate act with its own timestamp, and rewriting it as the blander "expired" would erase the difference between *someone left* and *time ran out*.

**What this does not change:** there is still no event at expiry or at grace-close. The sweep is bookkeeping, not a lifecycle hook — which is why quota enforcement remains a scheduled sweep of its own rather than an event listener.

### It stays a read-model rule for the UI

**Read entitlement from `GET /subscriptions/current`, never from `status`.** Two reasons survive the fix:

1. **Status is daily-accurate; entitlement is instant.** A subscription lapsing at noon reads `ACTIVE` until 03:00 the next morning. `GET /subscriptions/current` is computed at request time and is never stale.
2. **Status cannot express grace at all.** The three states a user experiences are active / in-grace / lapsed, and grace is resolved from `ends_at` plus a platform setting — it has no column. **A row marked `EXPIRED` may still be granting full paid entitlements.**

The admin metric was corrected at the same time: it filters on `ends_at` as well as status, so the "active subscriptions" figure is right between sweeps rather than only after one has run.
