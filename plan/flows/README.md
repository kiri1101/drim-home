# User flows — DrymHome

Process and lifecycle diagrams for the client app (`drim-home-fo`) and, where a flow crosses into it, the admin app (`drim-home-fo-admin`).

## Why these exist, and what they are not

These are **extracted from shipped backend code**, not designed from scratch. Every gateway, guard and error code below traces to a file in this repository. That inversion is the point: the backend is feature-complete and encodes rules the UI must respect rather than invent, and the only reliable way to find them is to read them out.

The immediate evidence that this was needed: email verification, staged email change and password reset all ship and all redirect to SPA pages **that do not exist**. That gap was found by reading the backend, not by designing screens. These diagrams are how the rest of that class gets found before it becomes wireframe rework.

They are **not** a specification of desired behaviour. Where a flow is incomplete, it is drawn incomplete and the gap is labelled — see the dangling end of [04 — report → moderation](04-report-moderation.md).

## Conventions

- **Lanes** are `subgraph` blocks: one per participant. `SYSTEM` covers synchronous backend work; `SCHEDULED` is separated out wherever a nightly job (not a request) drives the transition, because that distinction changes what the UI can promise a user.
- **Diamonds** are decision points. Each is listed in that flow's table with its backing file and the HTTP response a client receives.
- **Error codes** are the real `BusinessRuleException` codes. A client renders copy from these, so they are contract.
- Terminal failure nodes are drawn even when they are "nothing visible happens" — silence is a UI state too.

## Index

| # | Flow | Participants |
|---|---|---|
| 01 | [Agent onboarding → publishing](01-agent-onboarding.md) | agent · admin · system |
| 02 | [Visit booking → completion](02-visit-booking.md) | renter · agent · system · scheduled · admin |
| 03 | [Subscription lifecycle → paywall](03-subscription-paywall.md) | user · system · scheduled · CinetPay |
| 04 | [Report → moderation → enforcement](04-report-moderation.md) | reporter · admin · system |
| 05 | [Account security](05-account-security.md) | user · system |
| — | [Entity lifecycles](lifecycles.md) | state machines for `MarketActivity`, `Visit`, effective plan, `IdentityVerification` |

## Status

Awaiting validation. Wireframing does not resume until these are approved — the client app sits at 6/25 screens and the backend has moved a long way past them.
