# 01 — Agent onboarding → publishing

The flow epic #83 was built around. Its governing rule: **`role:agent` does not mean vetted.** The role is a UX label granted at signup; *publishing* is the gated capability, and it is revocable independently of everything else.

```mermaid
flowchart TB
  subgraph AGENT["Agent"]
    A1["POST /auth/register/agent<br/>agency_name + zone_coverage"]
    A2["Confirm email address"]
    A3["Build inventory:<br/>properties, draft listings, media"]
    A4["POST /verification<br/>ID document + selfie"]
    A5["POST /listings/{id}/publish"]
    A6["Listing live to renters"]
  end

  subgraph SYSTEM["System"]
    S1["Account created<br/>publishing_enabled_at = null"]
    S2{"Email confirmed?"}
    S3{"KYC on file?"}
    S4["Verification PENDING<br/>queued for review"]
    S5["IdentityVerified event"]
    S6["GrantPublishingOnIdentityVerified<br/>sets publishing_enabled_at"]
    S7{"agent.approved<br/>middleware"}
    S8{"Listing quota<br/>ListingQuotaService"}
  end

  subgraph ADMIN["Admin"]
    D1["Review queue<br/>GET /admin/verifications<br/>GET /admin/verifications/{id}"]
    D2{"Approve or reject?"}
    D3["Revoke publishing<br/>POST /admin/agents/{id}/publishing/revoke"]
  end

  A1 --> S1 --> A2 --> S2
  S2 -->|no| E1["403 — platform inert<br/>until address confirmed"]
  S2 -->|yes| A3
  A3 --> A4 --> S4 --> D1 --> D2
  D2 -->|reject| E2["IdentityRejected mail<br/>agent stays draft-only"]
  D2 -->|approve| S5 --> S6
  S3 -.->|gates renter actions too| A4
  A5 --> S7
  S7 -->|publishing_enabled_at null| E3["403 AGENT_NOT_APPROVED"]
  S7 -->|cleared| S8
  S8 -->|at or over limit| E4["422 LISTING_QUOTA_REACHED"]
  S8 -->|under limit| A6
  S6 --> A5
  D3 --> R1["All ACTIVE listings → DRAFT<br/>+ AgentPublishingRevoked mail"]
  R1 --> S7
```

## Decision points

| Gate | Backing code | Client sees | What the UI must do |
|---|---|---|---|
| Email confirmed | `verified.email` middleware | `403` | An unconfirmed account is **inert** — only `/auth/me`, logout, resend, email-change and password-set work. Needs a dedicated "confirm your address" holding state, not an error toast. |
| KYC on file | `POST /verification` → `VerificationStatus::PENDING` | `202`-ish | Review is asynchronous and human. The UI needs a *pending* state that is neither success nor failure, and it can last days. |
| Publishing cleared | `EnsureAgentApproved` | `403 AGENT_NOT_APPROVED` | Distinct from "not logged in" and from "quota reached". Deserves its own screen explaining the review is in progress. |
| Within quota | `ListingQuotaService::assertCanPublish` | `422 LISTING_QUOTA_REACHED` | Message carries the limit and the current count. Free tier = **2** as of #101. |

## What this changes for the UI

**An agent is productive before they are approved.** Properties, draft listings and media are deliberately ungated — only `publish` is. So the agent dashboard cannot be a locked door with "awaiting approval" on it; it has to be a working inventory builder with one disabled action.

**Approval is automatic on KYC, but revocation is manual and independent.** `GrantPublishingOnIdentityVerified` sets the timestamp when identity is approved — but an admin can revoke publishing later *without* touching the identity record. So the UI must never derive "can publish" from "is verified". They are two separate signals and the backend treats them that way on purpose: a verified agent can be frozen mid-investigation without the platform pretending their ID is invalid.

**Revocation takes live listings down.** All `ACTIVE` listings return to `DRAFT` and the agent is mailed. The agent-side listing list needs to explain why things moved, or the support queue becomes the notification channel.

**Revocation also removes their public profile (#134).** `GET /agents/{user}` and `GET /agents/{user}/listings` answer **404** for anyone who isn't an agent cleared to publish — not yet approved, revoked or frozen alike. A 404 rather than a 403, so the route can't be used to ask whether an account exists, and because the listings it would link to are already gone. Any renter-side link to an agent profile therefore has to tolerate a 404 on a profile that worked yesterday.

**The agent's own view is the opposite: it must say why.** `/auth/me` returns `publishing.status` (#133) as `enabled`, `awaiting_identity` or `suspended` — the three cases the public profile deliberately collapses into one 404.

## Not yet covered by wireframes

- Agent registration is a **different endpoint** from renter registration, with two extra required fields (`agency_name`, `zone_coverage`). The current `auth` wireframe has one form.
- No screen exists for the KYC submission, the pending state, or the rejected state.
- No screen exists for "publishing revoked".
