# Entity lifecycles

State machines transcribed from the enums and the guards that enforce them. These are the reference layer the process flows point at — where a flow says "listing goes back to draft", this is what that means.

## MarketActivity (listing)

```mermaid
stateDiagram-v2
  [*] --> DRAFT: POST /listings
  DRAFT --> ACTIVE: POST /listings/{id}/publish
  ACTIVE --> ARCHIVED: POST /listings/{id}/archive
  DRAFT --> ARCHIVED: POST /listings/{id}/archive
  ACTIVE --> DRAFT: admin revokes publishing
  ACTIVE --> DRAFT: quota sweep (#101 slice 2)
  ACTIVE --> SOLD: sale concluded
  ACTIVE --> RENTED: let concluded
  ARCHIVED --> [*]
  note right of DRAFT
    Not visible. Still owned. Publishable again.
    The reversible parking state.
  end note
  note right of ARCHIVED
    Terminal. Used by the ban path,
    not by revocation.
  end note
```

**Publishing is guarded twice**: `agent.approved` middleware on the route *and* `MarketActivityPolicy::publish`. The duplication is deliberate — audit #25 happened because a route group looked sufficient and was not.

`DRAFT` vs `ARCHIVED` is the distinction that matters for the UI. Revocation and the quota sweep both use `DRAFT` because it already means "not visible, still owned, publishable again" — the reversal needs no new mechanism. `ARCHIVED` is reserved for the terminal ban path.

## Visit

```mermaid
stateDiagram-v2
  [*] --> PENDING: POST /visits
  PENDING --> SCHEDULED: agent confirms
  PENDING --> CANCELLED: either party cancels
  PENDING --> DISPUTED: either party disputes
  SCHEDULED --> COMPLETED: both parties confirmed
  SCHEDULED --> CANCELLED: either party cancels
  SCHEDULED --> DISPUTED: either party disputes
  SCHEDULED --> EXPIRED: nightly sweep, unconfirmed past grace
  DISPUTED --> CANCELLED: admin upholds
  DISPUTED --> COMPLETED: admin dismisses
  COMPLETED --> [*]
  CANCELLED --> [*]
  EXPIRED --> [*]
```

**Only `EXPIRED` has no human actor.** It is applied by `visits:process-confirmations` at 02:00 UTC and carries a trust-score penalty. Everything else is somebody pressing a button.

Non-terminal states are `PENDING` and `SCHEDULED` — those are what the concurrent-booking cap counts, and what the duplicate-visit check looks for.

## Effective plan (the real subscription state)

```mermaid
stateDiagram-v2
  [*] --> NO_PLAN: register
  NO_PLAN --> ACTIVE: signup-trial grant issued (agents, Pro)
  ACTIVE --> IN_GRACE: grant or subscription expires
  IN_GRACE --> ACTIVE: payment activates a plan
  IN_GRACE --> LAPSED: grace_days elapse
  LAPSED --> ACTIVE: payment activates a plan
  note right of IN_GRACE
    Full paid entitlements still apply.
    isInGracePeriod() flips so the UI
    can surface an upgrade banner.
  end note
  note right of LAPSED
    Falls to the free tier floor,
    not to zero. Agents keep an
    allowance of 2.
  end note
```

⚠️ **This is not `SubscriptionStatus`.** Since #51 the nightly `subscriptions:expire-lapsed` job does move lapsed rows to `EXPIRED`, but that is bookkeeping: the column is only accurate once a day, and it has no way to express grace. This machine is resolved on read by `FeatureGateService`. **The UI must read `GET /subscriptions/current`, never the status column.**

Inside the grace window the *most recently expired* record wins, not the highest tier. An active plan beats a grace-window plan even at a lower tier.

## IdentityVerification

```mermaid
stateDiagram-v2
  [*] --> PENDING: POST /verification
  PENDING --> APPROVED: admin reviews
  PENDING --> REJECTED: admin reviews
  APPROVED --> [*]
  REJECTED --> PENDING: resubmit
  note right of APPROVED
    Fires IdentityVerified →
    grants agent publishing,
    unlocks renter booking,
    may issue a bonus grant.
  end note
```

A second submission is refused while one is `PENDING`, and refused outright once `APPROVED`. Only `REJECTED` can be resubmitted.

**Approval has three separate downstream effects** — publishing rights for agents, booking eligibility for renters, and a possible identity-bonus grant. The UI should not present it as a single-purpose agent step; a renter needs it too, to book anything at all.
