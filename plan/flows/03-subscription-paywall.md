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
    S1["GrantService issues<br/>2 signup-trial grants<br/>one per audience"]
    S2["FeatureGateService.resolve<br/>active → grace → null"]
    S3{"Effective plan?"}
    S4["Free-tier floor<br/>ListingQuotaService.limitFor"]
    S5["Redirect URL + payment UUID"]
    S6["SubscriptionService.activateFromPayment<br/>idempotent on cinetpay_ref"]
  end

  subgraph SCHEDULED["Nightly jobs"]
    J1["subscriptions:check-expiring 09:00<br/>fires 3 days ahead"]
    J2["listings:enforce-quota<br/>#101 slice 2"]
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

## What this changes for the UI

**The reminder is the last kind moment.** `subscriptions:check-expiring` fires 3 days ahead. After that, grace passes silently and the quota sweep lands. Slice 2 adds a warning to that reminder for agents who would actually lose listings — which makes the reminder the single highest-value notification in the product.

**The sweep unpublishes everything, not the excess.** An agent with 3 live listings and an allowance of 2 loses all 3. Deliberate: the platform refuses to make an editorial choice about which of an agent's listings deserves to survive. The consequence for the UI is a **republish-selection screen** — the agent signs in, sees what came down, and picks what goes back up. That screen does not exist and is not optional.

**Payment leaves the app.** CinetPay is a hosted redirect, so the SPA needs a return-handling route and must tolerate the user closing the tab — activation happens on the *webhook*, not on the return. The return page should read state from `GET /subscriptions/current`, never assume success from the redirect.

## Known gap

Audit **#51**: `user_subscriptions.status` never leaves `ACTIVE` — a plan does not expire actively, it merely stops being current. Nothing fires at expiry or at grace-close, which is exactly why the quota enforcement had to be a scheduled sweep rather than an event listener. The UI must therefore treat `SubscriptionStatus` as unreliable and read entitlement from `GET /subscriptions/current` instead.
