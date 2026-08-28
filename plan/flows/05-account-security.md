# 05 — Account security

The flow that owns the **three missing SPA pages**. Every branch below that leaves the backend ends in a redirect to `FRONTEND_URL`, and `FRONTEND_URL` currently points at the API domain.

```mermaid
flowchart TB
  subgraph USER["User"]
    U1["POST /auth/register<br/>or /auth/register/agent"]
    U2["Open mail → verify link"]
    U3["POST /auth/login"]
    U4["POST /auth/email/change<br/>requires current password"]
    U5["Confirm from NEW mailbox"]
    U6["Cancel from OLD mailbox"]
    U7["POST /auth/password/forgot"]
    U8["POST /auth/password/reset"]
  end

  subgraph SYSTEM["System"]
    S1["Account created, unverified"]
    S2["VerifyEmailNotification"]
    S3{"Signature valid?"}
    S4["email_verified_at set"]
    S5{"New device?"}
    S6["pending_email staged<br/>users.email UNTOUCHED"]
    S7["Confirmation → new address"]
    S8["Warning + cancel link → old address"]
    S9{"sha1 hash still matches<br/>pending_email?"}
    S10["email swapped<br/>audit account.email_changed"]
    S11["pending_email cleared<br/>all links dead"]
    S12["ResetPasswordNotification"]
  end

  subgraph SPA["SPA pages — REQUIRED, DO NOT EXIST"]
    P1["/auth/email-verified<br/>?status=success|already-verified|invalid"]
    P2["/auth/email-changed<br/>?status=success|cancelled|invalid|unavailable"]
    P3["/auth/reset-password<br/>?token=&email= — a real form"]
  end

  U1 --> S1 --> S2 --> U2 --> S3
  S3 -->|no| P1
  S3 -->|yes| S4 --> P1
  U3 --> S5
  S5 -->|yes| L1["LoginFromNewDevice<br/>notification"]
  U4 --> S6 --> S7 --> U5 --> S9
  S6 --> S8 --> U6 --> S11
  S9 -->|match| S10 --> P2
  S9 -->|stale| P2
  S11 --> P2
  U7 --> S12 --> P3 --> U8

  style P1 fill:#f8d7da,stroke:#721c24,color:#721c24
  style P2 fill:#f8d7da,stroke:#721c24,color:#721c24
  style P3 fill:#f8d7da,stroke:#721c24,color:#721c24
```

## The three pages

| Route | Reads | Nature |
|---|---|---|
| `/auth/email-verified` | `?status=success\|already-verified\|invalid` | outcome page, no input |
| `/auth/email-changed` | `?status=success\|cancelled\|invalid\|unavailable` | outcome page, no input |
| `/auth/reset-password` | `?token=` + `?email=` | **a real form** — collects and submits a new password |

**✅ `FRONTEND_URL` is fixed.** It now points at the client app (`drim-home-fo`), and `app:verify-production-safety` rejects a value that is empty, comma-separated, path-carrying or scheme-less — six call sites read it and only the CORS config splits it on commas, so a multi-URL value used to pass the one check a human would run in a browser while silently breaking the other five.

**What is still blocking:** the three pages themselves do not exist. The redirects now land exactly where they should, on three routes with nothing behind them.

## Why the email-change flow has this shape

The obvious implementation — write the new address, mark it unverified — **hands the account to whoever performed the change**. Anyone with a live session sets the address to their own, and even unverified, the login identity has moved: the real owner can no longer sign in as themselves and every subsequent notice goes to the attacker.

So identity never moves on request. `users.email` is untouched until the new mailbox proves itself, and the **current** address is warned immediately with a cancel link. The window in which an attacker holds the account is the window in which the owner is being actively warned.

Both links carry `sha1(pending_email)`, re-derived and compared on use — so **any link in flight dies the moment the change is cancelled or replaced.** No token table, no revocation list, no expiry sweep.

## What this changes for the UI

**Unverified is a first-class app state, not an error.** A user with an unconfirmed address can reach exactly five things: `/auth/me`, logout, resend verification, change email, set password. Everything else 403s. That is a holding screen with real actions on it — including "I mistyped my address", which is why email-change is reachable while unverified.

**Social accounts have no password.** `POST /auth/password/set` exists specifically so an OAuth user can obtain one — because changing an email requires re-authentication with a password they never had. The account-settings screen must branch on whether a password exists.

**Sessions are user-visible.** `GET /auth/sessions`, `DELETE /auth/sessions/{id}`, `POST /auth/logout-everywhere` all ship. Combined with the new-device notification, there is a complete "account security" screen already supported by the backend and entirely absent from the design.

**Distinct rate limiters.** `throttle:register`, `throttle:login`, `throttle:password-reset`, `throttle:sensitive` are separate budgets — password reset is per-email because the threat is mail-bombing an address someone else owns. The UI should not assume one generic 429 message.
