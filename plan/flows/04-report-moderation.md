# 04 — Report → moderation → enforcement

**✅ Closed by #96 (PR #110, merged 2026-08-27).** This flow used to end nowhere — an upheld report moved a trust score by three points and left the agent trading. It is now connected to the enforcement that had existed since #80 but was unreachable from the screen where someone is judged guilty.

```mermaid
flowchart TB
  subgraph REPORTER["Reporter (renter or agent)"]
    R1["POST /reports<br/>throttle:sensitive"]
    R2["ReportResolved notification"]
  end

  subgraph ADMIN["Admin"]
    D1["GET /admin/reports"]
    D2["POST /admin/reports/{id}/review<br/>+ freeze_publishing?"]
    D3{"Outcome?"}
  end

  subgraph SYSTEM["System"]
    S1["Report PENDING"]
    V1{"freeze_publishing<br/>coherent?"}
    T1["Resolve target:<br/>user, or listing owner"]
    P1["reports_against++<br/>trust recompute"]
    F1{"freeze requested?"}
    S4["publishing_enabled_at = null<br/>audit carries report_uuid"]
    S2["Notify reporter of outcome"]
  end

  R1 --> S1 --> D1 --> D2 --> V1
  V1 -->|"dismissed, or<br/>target not an agent"| E1["422 — nothing written<br/>report stays PENDING"]
  V1 -->|ok| D3
  D3 -->|DISMISSED| X2["DISMISSED"] --> S2
  D3 -->|WITHDRAWN| X3["WITHDRAWN"] --> S2
  D3 -->|UPHELD| T1 --> P1 --> F1
  F1 -->|no, the default| X1["Recorded only —<br/>agent keeps publishing"] --> S2
  F1 -->|yes, opt-in| S4 --> M1["Agent mailed the reason"] --> S2
  S2 --> R2
  S4 -.->|listings stay live| N1["Take-down remains a<br/>separate admin action"]

  style N1 fill:#fff3cd,stroke:#856404,color:#856404
```

## How enforcement works

`POST /admin/reports/{report}/review` accepts an optional **`freeze_publishing`** (boolean, default `false`). When it is set **and** the outcome is `upheld` **and** the report resolves to an agent, publishing rights are withdrawn: `publishing_enabled_at` is cleared, the agent is mailed the reason, and an `agent.publishing_revoked` audit row carries the `report_uuid` that caused it — so the freeze and its cause are recoverable from either end of the trail.

Reports against a **listing** resolve to the listing's owner, reusing the same resolution that already applies the reputation penalty. Two implementations of "whose report is this really" would eventually disagree, and the disagreement would be silent.

### Never automatic, never a threshold

A test pins that no number of upheld reports freezes anything on its own. "Freeze after N upheld reports" is the tempting design and it is a trap: it hands anyone able to file N reports the power to stop a competitor trading — **the enforcement becomes the attack**. If a threshold is ever wanted it should raise a flag for a human, not act.

### Live listings stay visible

Taking them down remains a separate admin action on `POST /admin/agents/{user}/publishing/revoke` with `take_down_listings`. Most investigations end in nothing, and an innocent agent's lost visibility cannot be given back — the renters who searched that week are gone.

⚠️ Open product question: a report specifically alleging the *listings* are fraudulent is exactly the case that flag exists for, and it currently takes two API calls.

## What this changes for the UI

**The client app still shows no consequence.** The reporter sees submit → acknowledged → outcome, and nothing more. Whether publishing was frozen is not disclosed to them, so client-side copy still must not promise that reporting leads to visible action. The enforcement surfaces in the **admin** app.

**Two ways the admin screen gets a 422.** `freeze_publishing` on a *dismissed* report, or against a target who is not an agent, is refused and **nothing is written** — the report stays `PENDING` so it can be corrected and resubmitted. So the checkbox should be disabled when the outcome is "dismissed", and hidden when the target is not an agent.

Refusing rather than ignoring is deliberate: an admin who ticks the box and gets no freeze has been told the opposite of what happened, and unlike most validation failures there is no missing record to notice later.

**Reporting is not consequence-free for the reporter.** In the sibling dispute flow, a dismissed dispute increments the reporter's `reports_against` — the same counter, the same `-3` trust weight. The report flow should be presented with comparable seriousness.

**Rate limited on purpose.** `throttle:sensitive` = 5/min. A UI that lets someone hold down the report button will produce 429s.

## Still worth knowing

The reporter-side journey is complete and safe to wireframe: submit → acknowledged → outcome notification. Everything #96 added lives on the admin side, so it changes the admin app's report screen and nothing in the client app.
