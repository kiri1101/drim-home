# 02 — Visit booking → completion

The richest flow in the system: two humans who must both show up, a nightly job that adjudicates when they don't, and an admin who resolves it when they disagree. Under Pure SaaS the visit fee is **cash, agent to renter, off-platform** — there is no escrow to reverse, which is why so much of this flow is reputation machinery.

```mermaid
flowchart TB
  subgraph RENTER["Renter"]
    R1["Browse listing"]
    R2["POST /visits"]
    R3["POST /visits/{id}/confirm<br/>(attendance, after scheduled_at)"]
    R4["POST /visits/{id}/dispute"]
  end

  subgraph SYSTEM["System (request-time)"]
    G1{"verified.id<br/>KYC gate"}
    G2{"Listing ACTIVE?"}
    G3{"Own listing?"}
    G4{"Same country?"}
    G5{"Duplicate active<br/>visit?"}
    G6{"Pending visits<br/>under cap?"}
    V1["Visit PENDING"]
    V2["Visit SCHEDULED"]
    V3["Visit COMPLETED"]
    V4["Visit DISPUTED"]
  end

  subgraph AGENT["Agent"]
    A1["POST /visits/{id}/accept<br/>(before scheduled_at)"]
    A2["POST /visits/{id}/confirm<br/>(attendance, after scheduled_at)"]
  end

  subgraph SCHEDULED["Nightly — visits:process-confirmations 02:00"]
    N1{"Past scheduled_at<br/>+ grace hours?"}
    N2{"Who confirmed?"}
    N3["Renter no_show_count++"]
    N4["Agent no_show_count++"]
    N5["Visit EXPIRED"]
    P1{"PENDING past<br/>scheduled_at?"}
    P2["Visit EXPIRED<br/>(no penalty)"]
  end

  subgraph ADMIN["Admin"]
    D1["POST /admin/visits/{id}/resolve-dispute"]
    D2{"Upheld or dismissed?"}
  end

  R1 --> R2 --> G1
  G1 -->|not verified| E1["403 IDENTITY_VERIFICATION_REQUIRED"]
  G1 -->|verified| G2
  G2 -->|no| E2["422 LISTING_NOT_ACTIVE"]
  G2 -->|yes| G3
  G3 -->|yes| E3["422 CANNOT_BOOK_OWN_LISTING"]
  G3 -->|no| G4
  G4 -->|no| E4["422 CROSS_COUNTRY_BOOKING"]
  G4 -->|yes| G5
  G5 -->|yes| E5["422 DUPLICATE_ACTIVE_VISIT"]
  G5 -->|no| G6
  G6 -->|at cap| E6["429 TOO_MANY_PENDING_VISITS"]
  G6 -->|under cap| V1
  V1 --> A1 --> V2
  V1 --> P1
  P1 -->|yes| P2
  V2 --> R3
  V2 --> A2
  V2 --> N1
  R3 -->|both confirmed| V3
  A2 -->|both confirmed| V3
  N1 -->|yes| N2
  N2 -->|only renter| N4
  N2 -->|only agent| N3
  N2 -->|neither| N3
  N3 --> N5
  N4 --> N5
  R4 --> V4 --> D1 --> D2
  D2 -->|upheld| U1["Agent disputes_lost++<br/>Visit CANCELLED"]
  D2 -->|dismissed| U2["Renter reports_against++<br/>Visit COMPLETED"]
```

## Decision points

| Gate | Backing code | Client sees |
|---|---|---|
| Identity verified | `verified.id` middleware | `403 IDENTITY_VERIFICATION_REQUIRED` |
| Listing active | `VisitService:288` | `422 LISTING_NOT_ACTIVE` |
| Not own listing | `VisitService:292` | `422 CANNOT_BOOK_OWN_LISTING` |
| Same country | `VisitService:312` | `422 CROSS_COUNTRY_BOOKING` |
| No duplicate | `VisitService:305` | `422 DUPLICATE_ACTIVE_VISIT` |
| Concurrent cap | `VisitService:330`, `visits.max_concurrent_pending` | `429 TOO_MANY_PENDING_VISITS` |
| Acceptable (agent only, `PENDING`, time ahead) | `VisitPolicy::accept`, `VisitService:107`, `:111` | `403` / `422 VISIT_NOT_ACCEPTABLE` / `VISIT_TIME_PASSED` |
| Confirmable (`SCHEDULED`, time arrived) | `VisitService:152`, `:156` | `422 VISIT_NOT_CONFIRMABLE` / `VISIT_NOT_STARTED` / `VISIT_ALREADY_CONFIRMED` |
| Disputable state | `VisitService:212` | `422 VISIT_NOT_DISPUTABLE` |

## ✅ Fixed in #129: accepting is not attending (decision D2)

Until #129 the agent had one call, `POST /visits/{id}/confirm`, and on a `PENDING` visit it both moved the visit to `SCHEDULED` **and** stamped `agent_confirmed_at`. Every scheduled visit therefore already carried the agent's confirmation, so `N2 → "only renter" → N4` (agent no-show) could never happen and the sweep only ever penalised renters. A renter could also confirm a pending request, and the agent's acceptance then completed a visit that never took place.

As built now:

- **`accept`** (agent only) moves `PENDING → SCHEDULED` and records nothing else. It is refused once `scheduled_at` has passed.
- **`confirm`** records attendance only: `SCHEDULED` visits, once `scheduled_at` has arrived.
- **`scheduled_at` is required** at booking, so every visit can expire.
- **Unanswered requests expire** (`P1 → P2`, #50) in the same nightly run, with no trust penalty: nobody agreed to be anywhere. It frees the renter's pending slot.

`NoShowMechanicTest` proves the agent branch through the API (book → accept → renter confirms → sweep), and `VisitFactory` now only builds states the API can produce.

## What this changes for the UI

**Six distinct refusals on one button.** Booking can fail six ways with six codes, and they need six different messages — "verify your identity" and "you already have too many pending visits" are unrelated problems with unrelated remedies. A generic error toast wastes all of this.

**Confirmation is mutual and order-independent.** `PENDING → SCHEDULED` happens when the agent accepts; `→ COMPLETED` when both have confirmed attendance, which neither can do before the visit time. Either party can be the one waiting, so the visit card needs a state that reads correctly from both sides — "waiting for them" vs "waiting for you" is the single most important thing on that screen.

**The nightly job is invisible and consequential.** Nobody triggers `EXPIRED`; it happens at 02:00 UTC to visits nobody confirmed, and it moves a permanent counter on someone's trust score. The UI has an obligation to warn *before* that, because the penalty is applied silently and cannot be appealed except through dispute.

**The no-show default lands on the renter.** When neither party confirms, the renter takes the penalty — they booked the slot. That is a defensible rule and an unpleasant surprise, so the renter-side visit card is where the pre-deadline warning matters most.

**Dispute outcomes are symmetric.** Upheld penalises the agent; dismissed penalises the *reporter*. A UI that presents disputing as consequence-free would be misleading.

## Not yet covered by wireframes

~~None of it.~~ Covered as of the round-2 wireframes (2026-09-16): booking sheet with all six refusals, the role-aware visit list, and visit detail in every state. They're drawn with D2's accept/confirm split, not with today's single action.
