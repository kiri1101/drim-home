# 04 — Report → moderation → enforcement

Drawn deliberately incomplete. **This flow currently ends nowhere**, and that is the finding, not a drafting error.

```mermaid
flowchart TB
  subgraph REPORTER["Reporter (renter or agent)"]
    R1["POST /reports<br/>throttle:sensitive"]
    R2["ReportResolved notification"]
  end

  subgraph SYSTEM["System"]
    S1["Report PENDING"]
    S2["Notify reporter of outcome"]
  end

  subgraph ADMIN["Admin"]
    D1["GET /admin/reports"]
    D2["POST /admin/reports/{id}/review"]
    D3{"Outcome?"}
  end

  R1 --> S1 --> D1 --> D2 --> D3
  D3 -->|UPHELD| X1["Report UPHELD"]
  D3 -->|DISMISSED| X2["Report DISMISSED"]
  D3 -->|WITHDRAWN| X3["Report WITHDRAWN"]
  X1 --> S2 --> R2
  X2 --> S2
  X3 --> S2
  X1 -.->|MISSING — issue #96| G1["No enforcement.<br/>An upheld report against an<br/>agent changes nothing about<br/>their ability to publish."]

  style G1 fill:#fff3cd,stroke:#856404,color:#856404
```

## The gap

An upheld report is recorded, the reporter is notified, and **nothing else happens**. The reported agent keeps publishing, keeps taking bookings, and keeps their listings live. The only enforcement paths that exist — `AgentPublishingService::revoke` and `UserModerationService` suspension — are manual admin actions with no wiring from the report outcome.

Issue **#96** is the fix: wire an upheld report to freeze publishing. It sits third in the current queue, after #101 slices 1 and 2.

## What this changes for the UI

**Do not design a moderation story the backend cannot deliver.** Reporting an agent today produces an outcome notification and no visible change. Any copy along the lines of "we'll take action" would be a promise the system does not keep. Until #96 lands, the honest framing is that a report is *reviewed*, not that it is *enforced*.

**Reporting is not consequence-free for the reporter.** In the sibling dispute flow, a dismissed dispute increments the reporter's `reports_against` — the same counter, with the same `-3` trust weight. The report flow should be presented with comparable seriousness.

**Rate limited on purpose.** `throttle:sensitive` = 5/min. A UI that lets someone spam the report button will produce 429s.

## Recommendation for the diagram set

This flow is worth re-drawing once #96 ships, rather than designing screens against the dashed line. For wireframing purposes, treat the reporter-side journey as complete (submit → acknowledged → outcome notification) and leave the enforcement consequences out of the client app entirely — they surface in the admin app.
