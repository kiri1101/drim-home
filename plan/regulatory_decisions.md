# Regulatory Analysis & Decisions

**Last updated**: 2026-04-25
**Status**: Analysis complete; specific decisions marked inline as DECIDED, RECOMMENDED-PENDING, or DEFERRED.

> **Disclaimer**: This document reflects publicly documented regulatory frameworks and informed reasoning, not legal advice. Engagement of a Cameroonian fintech lawyer is required before public launch. Cost of doing this wrong = COBAC platform shutdown.

---

## 1. Why this document exists

The platform handles money — visit fees held in escrow, wallet top-ups, agent earnings, future subscriptions. Some of these activities trigger **electronic money (e-money) regulations** under CEMAC law. Getting the architectural posture right *before* launch avoids:

- Forced shutdown by COBAC
- Retroactive licensing requirements with billion-XAF capital thresholds
- Loss of user trust if the platform is publicly named in regulatory action

This document captures the regulatory landscape, the platform features mapped to it, and the architectural decisions that flow from this analysis. Will be referenced when producing technical and functional documentation.

---

## 2. Regulatory framework (CEMAC region)

Two bodies govern financial activity in the CEMAC region (Cameroon, Central African Republic, Chad, Republic of Congo, Equatorial Guinea, Gabon):

### BEAC — Banque des États de l'Afrique Centrale
The central bank of CEMAC. Issues regulations on payment systems and currency. Sets the rules.

### COBAC — Commission Bancaire de l'Afrique Centrale
The supervisory regulator. Authorizes banks, microfinance institutions, payment institutions, and Établissements de Monnaie Électronique (EMIs). Enforces compliance.

### Key regulatory texts
- **Règlement N°02/18/CEMAC/UMAC/CM (2018)** — payment services in CEMAC
- **Règlement N°04/18/CEMAC/UMAC/CM (2018)** — electronic money
- **COBAC 2022 directive** — prohibits formal cryptocurrency payment facilitation in CEMAC (already factored into our decision to defer crypto payments)

### EMI licensing requirements (for context)
Becoming a licensed Établissement de Monnaie Électronique requires:
- Capital reserve in the order of 1.5 billion XAF
- Board governance with central-bank approval
- Segregated client funds (100% backing of issued e-money in escrow accounts)
- Continuous reporting obligations to BEAC
- Multi-year approval process

**Conclusion**: Direct EMI licensing is not feasible for an early-stage startup. The path forward is either (a) closed-loop design that doesn't trigger e-money regulation, or (b) partnership with an already-licensed EMI.

---

## 3. The closed-loop vs open-loop distinction

This is the single most important regulatory concept for this platform.

### Closed-loop systems (generally NOT regulated as e-money)
- Credit can only be redeemed for the issuer's own services
- Cannot be transferred between users
- Cannot be cashed out back to money
- **Examples**: Steam wallet, Starbucks card, theme-park bracelets

### Open-loop systems (REGULATED as e-money)
- Credit is transferable between users
- Credit can be withdrawn to cash or mobile money
- Credit is spendable at multiple unrelated merchants
- **Examples**: MTN MoMo, Orange Money, PayPal

The architectural implication: every money-handling feature on the platform should be evaluated against this dichotomy. Features pulling toward "open-loop" require either an EMI license, an EMI partnership, or removal/redesign.

---

## 4. Platform features mapped to regulatory exposure

Current and planned features assessed:

| Feature | Loop type | Regulatory exposure | Notes |
|---|---|---|---|
| Top-up wallet via CinetPay | Closed | **Low** | CinetPay is the regulated party for the cash-in leg. Funds land in our bank, then we credit internal balance. |
| Spend wallet on visit fees | Closed | **Low** | Internal accounting, no money leaves the platform. |
| Spend wallet on subscriptions | Closed | **Low** | Same as above. |
| Direct payment for subscriptions (no wallet) | Closed | **Low** | CinetPay charge → activate subscription record. Money path: User → CinetPay → Platform bank → service activated. |
| Direct payment for one-off services (featured listing, reports) | Closed | **Low** | Same model. |
| **User-initiated wallet withdrawal to mobile money** | **Open** | **HIGH** | This is exactly what e-money regulation governs. Triggers EMI requirement. |
| **User-to-user credit transfer** | **Open** | **VERY HIGH** | Even more clearly open-loop. Triggers EMI requirement and money transmitter framing. |
| Agent earnings payout (escrow → agent's mobile money) | **Gray zone** | **Medium** | Defensible as "payment for services rendered to renters via our marketplace" rather than e-money redemption. Not airtight; needs structured invoicing and lawyer review. |
| Refund of unused renter balance to original payment method | Closed | **Low** | Closed-loop refund, not e-money redemption. Funds return to the same instrument that originated them. |

### Critical insight
The current `WalletController::withdraw` endpoint (which D3 was originally going to fully implement with CinetPay disbursement) is the **single largest regulatory exposure** in the platform's design. It allows any user to convert internal credit back to mobile money — the textbook definition of open-loop e-money redemption.

---

## 5. Three postures considered

### Posture 1 — Maximally conservative (RECOMMENDED for launch)
- Wallet operates strictly as **closed-loop credit** for platform services
- **No user-initiated generic withdrawals**
- Agent earnings handled separately, framed as service-rendered payouts with proper invoicing/capping
- Renters with leftover balance get refund-to-original-method (closed-loop)
- No P2P credit transfers
- **Trade-off**: Slightly less flexible UX. Some users may prefer open wallets — accept that as a trade-off for legal launchability.
- **Outcome**: Launchable without EMI partnership. Path stays open to upgrade later.

### Posture 2 — Partner with a licensed EMI
- CinetPay or a partner bank offers "wallet-as-a-service" under their license
- They take the regulatory burden; we pay per-transaction fee (typically 1–3%)
- Enables full open-loop wallet (withdrawals, transfers) legally
- **Trade-off**: Ongoing fees, integration work, dependency on partner's API stability
- **Outcome**: Defer until post-launch when transaction volume justifies the partnership economics

### Posture 3 — Acquire our own EMI license
- Multi-year process, ~1.5B XAF capital reserve
- Only viable at significant scale (hundreds of thousands of users)
- **Outcome**: Not relevant for MVP or early growth phase

---

## 6. Decisions (status)

### DECIDED — Support both direct payment AND wallet flows
For subscriptions and one-off paid services (featured listings, future reports), users can either:
- Pay directly (CinetPay → service activated), or
- Pay from wallet balance (internal debit)

**Why**: Forces no friction on users who want one-off purchases without holding a balance. Aligns with mental model "I'm paying for Pro this month" vs "I'm topping up to maybe buy Pro." Conversion-critical for subscriptions.

**Implementation**: Same CinetPay integration; webhook controller branches on payment intent (topup vs subscription vs featured-listing).

### DECIDED (2026-04-25) — Adopt Posture 1 for launch
- Closed-loop wallet for renter
- Agent earnings ledger separate from wallet
- No user-to-user transfers
- Refund-to-original-method instead of generic withdrawal
- Engage Cameroonian fintech lawyer pre-launch

**Status**: Ratified by user 2026-04-25. Implementation plan reflects this posture.

### DECIDED (2026-04-25) — Rescope D3 (CinetPay payout integration)
Original scope: implement disbursement API call so the existing `WalletController::withdraw` actually pays out money.

Rescoped to:
- **Drop**: Generic `user wallet → mobile money` withdrawal endpoint (regulatory exposure)
- **Build**: `Agent earnings payout` — accrue to a separate `agent_earnings` ledger when escrow releases on completed visits. Agent requests payout of accrued earnings via dedicated endpoint with structured invoicing. Defensible as service-rendered payment.
- **Build**: `Refund-to-original-method` flow for renters with unused balance. Refunds to the same payment instrument that originated the funds. Closed-loop.

Same underlying CinetPay disbursement integration; different access control, framing, and audit trail.

### DEFERRED — User-to-user credit transfers
Originally floated as a "later" feature. Pushed firmly to post-MVP, contingent on:
- EMI partnership in place, OR
- EMI license secured (unlikely at startup scale)

Document this clearly in any feature roadmap to manage expectations.

### RECOMMENDED — Internal terminology shift
Replace "wallet" with "balance" or "platform credit" in user-facing copy and internal documentation.

**Why**: Regulators and lawyers parse "wallet" through the e-money lens. "Balance" or "booking credit" frames the same construct as closed-loop stored value.

**Scope**: User-facing copy, marketing, terms of service. Database schema can keep `wallets` table name (internal nomenclature is unimportant; user-facing language is what matters legally).

### RECOMMENDED — Pre-launch lawyer engagement (non-negotiable)
Engage a Cameroonian fintech lawyer before public launch. Suggested firms (not endorsements; user must vet):
- CHP Avocats
- Kemo Pougoue & Partners
- NGAMBOU & PARTNERS

Scope of engagement should cover:
- Confirmation that closed-loop wallet design does not trigger EMI requirements
- Review of agent earnings payout framing
- Terms of service drafting for wallet/balance, refunds, dispute resolution
- KYC/AML obligations on identity verification flow
- Data protection compliance (Cameroon Law N°2010/012 on cybersecurity and cybercriminality)

### RECOMMENDED — Early outreach to CinetPay
Contact CinetPay's partnerships team to ask about:
- Existing "wallet-as-a-service" or EMI partnership offerings
- Disbursement API access for agent payouts
- Volume-based pricing tiers
- Compliance support / KYC integration

This conversation should happen well before Phase 11 (subscriptions launch), since it may reshape how the wallet/payout architecture is built.

---

## 7. Architectural implications

If Posture 1 is ratified (recommended), the following changes flow into the implementation plan:

### Phase 5.5 (Multi-currency foundations) — UNCHANGED
Multi-currency design is needed regardless of regulatory posture. No impact.

### D3 mini-phase — RESCOPED
- Replace generic withdrawal with two distinct flows (agent payout + renter refund)
- New `agent_earnings` table separate from `wallets`
- New `EarningsService` with `accrue()` (called on escrow release) and `requestPayout()` (agent-initiated)
- New `RefundService` for renter unused-balance returns to original payment method
- `WalletController::withdraw` removed or restricted to admin-initiated refunds
- Audit trail per payout (regulatory defensibility)

### Phase 11 (Subscriptions) — EXPANDED
- Both payment flows supported (direct + wallet)
- `PaymentService::createCharge()` accepts `intent` parameter (topup, subscription, featured_listing, neighborhood_report)
- Webhook controller branches on intent for post-payment side effect
- Subscription activation/renewal logic independent of wallet state

### Pre-launch checklist (added to `plan/strategy.md`)
Add a new pre-launch section that includes:
- [ ] Cameroonian fintech lawyer engaged and review complete
- [ ] CinetPay partnerships discussion held
- [ ] Terms of service finalized with legal review
- [ ] User-facing copy reviewed for "wallet" → "balance" terminology
- [ ] KYC/AML procedures documented and operational
- [ ] Data protection compliance validated

---

## 8. Resolved decisions (2026-04-25 ratifications)

All major regulatory questions ratified:

- ✅ **Posture 1 adopted** — closed-loop wallet, no generic withdrawals, no P2P transfers
- ✅ **D3 rescoped** — agent earnings payout + renter refund-to-original-method (no generic user withdrawal endpoint)
- ✅ **User-facing terminology** — "Balance" (English) / "Solde" (French). Schema retains `wallets` table name; only user-facing copy uses the new terminology.
- ✅ **Fintech lawyer engagement** — two-phase model:
  - **Phase A**: Brief scoping consultation (1–2 hours, ~50–200k XAF) before starting D3 / Phase 11 — validate Posture 1 framing, surface gaps
  - **Phase B**: Full deep review pre-launch — ToS drafting/review, KYC documentation, contracts, data protection compliance
- ✅ **CinetPay partnerships outreach** — informational outreach now (before D3 design) to learn about wallet-as-a-service, disbursement API access, KYC integration, volume tiers. Formal partnership negotiation deferred to pre-launch when traction provides leverage.

## 9. Action items added to pre-launch checklist

The pre-launch checklist in section 7 now formally includes:
- [ ] Lawyer Phase A scoping consultation completed (target: before D3 starts)
- [ ] CinetPay informational outreach completed (target: before D3 starts)
- [ ] Lawyer Phase B deep review completed (target: pre-launch)
- [ ] User-facing copy migrated from "wallet" → "balance" / "solde" (target: as Phase 11 UI lands)

---

## 10. References (for future documentation)

- BEAC official site: beac.int
- COBAC: published via BEAC
- Règlement N°04/18/CEMAC/UMAC/CM — search BEAC publications archive
- Cameroon Law N°2010/012 — cybersecurity and cybercriminality (relevant for KYC and data protection)
- CinetPay developer documentation: cinetpay.com (for partnership/disbursement API specifics)
- COBAC 2022 crypto directive — already documented in `plan/context.md` under the CinetPay decision
