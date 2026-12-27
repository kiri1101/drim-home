# Find Your Apartment — Planning Context

## Purpose
Running context of planning discussions for reference by future sessions.

---

## 2026-04-02 — Initial Setup

- Read all project plan files (context, domains, system prompt).
- Created strategy.md and context.md in /plan.
- **Strategy file rule**: only updated when an idea is confirmed by the user as ready for implementation. Always ask before updating.
- **Context file rule**: captures planning discussions and decisions as they happen, for continuity across sessions.
- Current status: planning phase — no implementation yet.

## 2026-04-02 — Problem Definition

### The Real-World Problem (Cameroon, Douala)
Finding housing (house, apartment, room) is extremely painful due to the agent ecosystem:

**How it works today:**
- "Real estate agents" don't own property — they scout available estates around town
- They advertise on Facebook, WhatsApp, Telegram groups with photos and details
- Some have verbal exclusivity agreements with property owners to manage visits
- Commission = 1 full month's rent per successful deal (e.g., 100,000 FCFA apartment → 100,000 FCFA commission)
- Agents form organized networks/teams covering multiple streets/zones across town
- They relay clients to each other based on location/requirement fit — maximizing collective commissions

**Fraud & trust issues:**
- Scammers create fake ads, collect visit fees (typically 3,000 FCFA), and never deliver visits
- Some agents overcharge for search services over extended periods with no results
- Fake listings use photos of properties in other cities entirely
- Facebook group members actively warn each other about scams
- Victims have no recourse or reporting mechanism

**Cost structure visible in ads:**
- Visit fee: 3,000 FCFA (per property visit, non-refundable)
- Advance typically: 3 months rent + 3 months deposit + 1 month agent commission + caution
- Agent commission alone adds significant cost burden on renters

### Answers to Open Questions
- **Primary target:** Renters (people searching for housing)
- **Position on agents:** Formalize their role — leverage them, don't fight them
  - Agents have irreplaceable ground-level market penetration
  - Many renters genuinely need agents (busy workers, tourists, newcomers)
  - Can't replicate their scouting work or cancel existing owner agreements
  - Strategy: make the platform more valuable for agents than Facebook
- **Revenue model:** Open to discussion — to be refined (see discussion below)

### Key Insight: Facebook's Weaknesses = Our Opportunities
Facebook has massive user base but can't offer:
- Targeted real estate search/filtering
- Agent verification or trust signals
- Structured listing management
- Scam protection or recourse
- Persistent agent portfolios (posts get buried)

## 2026-04-02 — Strategy Discussion: Three Pillars

### Pillar 1: Agent Formalization
- Verified Agent Profiles (ID-verified badge)
- Persistent listing portfolio (not ephemeral like FB posts)
- Client/lead management tools
- Official zone coverage declaration (formalizes the relay network)
- Reputation system (reviews from renters)
- Free tier to eliminate onboarding friction

### Pillar 2: Renter Attraction
- Verified listings (real property, real location, real photos)
- Agent ratings & reviews (trust before paying)
- Structured search (location, price, rooms, amenities filters)
- Visit protection (escrow-like visit fee handling)
- Report system with consequences (suspension, ban)
- Saved searches & alerts

### Pillar 3: Revenue Model (under discussion)
Comparable platforms studied: Meqasa (Ghana), Property24 (South Africa), Zillow (US), Airbnb (trust model)

Proposed phased approach:
- Phase 0 (launch): Everything free — build user base
- Phase 1: Verification fees + featured listings
- Phase 2: Agent subscriptions + visit fee processing commission
- Phase 3: Lead fees + transaction commissions

Revenue streams identified:
1. Freemium agent listings (basic free, pay to boost)
2. Agent subscription tiers (free/pro/premium)
3. Pay-per-lead (charge agents per qualified contact)
4. Visit fee processing commission (10-15% on escrow)
5. Agent verification fee (one-time)
6. Featured/promoted listings
7. Transaction commission on closed deals (long term)

### Open Question
- Visit fee escrow system — core feature or later? (Solves #1 scam pattern: pay-and-ghost)

## 2026-04-02 — Pillar 4: Client Tracking & Property Intelligence

User wants to track renters who become residents and leverage them as data validators.

### Concept: Renter → Resident Transition
- Before move-in: agent provides listing data (unverified claims)
- After move-in: resident provides living data (ground truth)
- Resident reviews validate or contradict agent-provided information

### Resident Review System — Structured Ratings

**Property-level:**
- Facility size accuracy (vs what was advertised)
- Build quality (new / renovated / aging / rundown)
- Water access (frequency, reliability, system type)
- Electricity (prepaid vs postpaid meter, outage frequency)
- General condition (plumbing, roofing, walls)

**Environment-level (location intelligence):**
- Traffic intensity around the street
- Distance from highways / main roads
- Noise levels
- Neighbor interactions / community vibe
- Flooding risk (critical in Douala)
- Road accessibility (paved vs unpaved, rainy season)

**Agent-level:**
- Listing accuracy (did reality match the ad?)
- Visit professionalism
- Hidden fees or dishonesty

### Three Strategic Feedback Loops
1. **Trust loop** — resident reviews police agent honesty automatically
2. **Data loop** — verified, structured property data accumulates over time (no competitor has this)
3. **Map loop** — geolocated property registry for reuse in future projects

### Resident Motivation (why they'd review)
- Gamification (badges, "trusted resident")
- Access to premium features (neighborhood reports)
- Community altruism (FB screenshots show people already do this voluntarily)
- Credits toward future platform services

### User's Vision
- Build a geographical map of all referenced properties
- Data asset reusable for other projects beyond this platform

### Open Questions (awaiting user input)
- Resident identity verification — lease upload, GPS, utility bill, or trust-based?
- Review timing — one-time or periodic (every 3-6 months)?
- Geographical map reuse — what other projects are envisioned?

## 2026-04-02 — Onboarding Data Collection: "You Already Live Somewhere"

### Core Insight
Every new user is already renting somewhere. Their current living situation = free, verified property data from day one. Bootstraps the database from the demand side before agents even join.

### Onboarding Data Collection (proposed tiers)

**Required (30 seconds):**
- City, neighborhood/quartier
- Property type (room, studio, apartment, house)
- Monthly rent amount

**Optional but encouraged (1-2 min):**
- Building name (many Douala buildings have names)
- GPS pin or approximate address
- Water access (reliable / intermittent / none)
- Electricity meter type (prepaid / postpaid)
- How they found their current property (agent, word of mouth, Facebook, walking around)
- If through agent — would they recommend that agent?

**Prompted later (after ~1 week):**
- Deeper review of current property (full rating form)

### Strategic Value
1. **Database bootstrapping** — 1,000 signups = 1,000 property data points without any agent listings
2. **Price transparency** — aggregate rent data per neighborhood (unique in Cameroon market)
3. **Agent validation from day one** — resident data contradicts false agent claims automatically
4. **User investment** — contributing data increases engagement (IKEA effect)
5. **Neighborhood profiles** — "Makepe: avg rent 50-80k, prepaid electricity, reliable water, moderate traffic"

### Future data enrichment ideas (to brainstorm further)
- Landlord responsiveness (repair speed)
- Security (gated, guard, open)
- Parking availability
- Internet/connectivity options
- Proximity to landmarks (markets, schools, hospitals)
- Waste collection reliability

### Ideas raised
- **Privacy concern:** users may not want current landlord/agent to know they're searching. Should current property data be anonymized (aggregated stats only, no linked review)?
- **"Moving out" prompt:** when a user finds new housing via the platform, prompt them: "Leaving your current place? Want to list it as available?" — creates natural supply pipeline from departing tenants.

### Open Questions
- User privacy — anonymize current property data or not?
- "Moving out" listing prompt — include this feature?

## 2026-04-02 — Authentication, Verification & Map Strategy

### Decisions Made
- **Social auth at signup** — Google + Facebook (+ phone OTP as fallback). Reduces onboarding friction before collecting property data.
- **Review timing: periodic & dynamic** — not fixed intervals. AI agent monitors activity and triggers review prompts based on criteria (see below).
- **Geographical map: for paid users** — interactive property map with insights, recommendations based on user criteria and activity log.

### Progressive Identity Verification (decided)
Tiered access model — platform useful unverified, most valuable features require verification:

| Level | How | Unlocks |
|-------|-----|---------|
| Social login | Google/Facebook/phone | Browse, search, save listings |
| Phone verified | SMS OTP | Contact agents, book visits, receive alerts |
| ID verified | CNI/passport upload | Leave reviews, rate properties/agents, access property map, neighborhood insights, priority in search |

Key principle: gate the most attractive features behind verification to incentivize it voluntarily.

### AI-Driven Dynamic Review System (decided)
No rigid review schedule. AI agent monitors signals and prompts contextually:

**Trigger criteria:**
- Time-based: first review at ~1 month, then adaptive
- Event-based: rainy season → flood/road reviews; dry season → water reliability
- Activity-based: user starts searching again → "what changed? Rate current place" (captures why people leave)
- Data gaps: property X missing water rating → nudge its residents
- Contradiction: agent claims "renovated" but reviews say "rundown" → re-confirm with residents
- Community: new review on user's building → "do you agree?"

AI agent maintains per-user activity log:
- Last review date
- Missing data points for their property
- Seasonal windows
- Search behavior (dissatisfaction signals)

### Geographical Map Strategy (decided)

**Recommended tech stack:**
- Base layer: **Leaflet + OpenStreetMap tiles** (free, open-source, no vendor lock-in, active OSM community in Cameroon)
- Property overlay: colored pins by type/price/rating
- Heatmaps: rent prices, water reliability, flooding risk, noise — all from resident reviews
- Geocoding: Nominatim (free, OSM-based), Google Geocoding API as fallback
- Optional: Mapillary integration for street-level imagery layer
- Alternatives evaluated: Google Maps (costly at scale), Mapbox (less coverage), Mapillary alone (sparse Douala coverage)

**Map features for paid users:**
- Property pins with ratings, price, conditions at a glance
- Heatmaps by criteria (rent, water, flooding, noise, etc.)
- "Find me a neighborhood" tool: input criteria → map highlights matching zones
- Route overlay: commute distance from property to key locations
- AI-driven insights: rent trend detection, seasonal warnings, personalized area recommendations based on user activity log

### Open Questions (resolved — see below)
- ~~Which social providers to support at launch~~ → Google, Facebook, Apple. Phone OTP TBD.
- ~~What specific paid tier gets map access?~~ → See tier table below.
- ~~Mapillary integration~~ → Optional layer on top of Leaflet+OSM, not a replacement.

## 2026-04-02 — Consolidated Decisions (from planning session)

### Visit Fee Escrow — CORE FEATURE (confirmed)
- Every user gets a **balance account** on the platform
- Balance loaded via: MTN Mobile Money, Orange Money, Visa, Mastercard, bank transfer
- Visit fees paid through platform, held in escrow, released to agent after confirmed visit
- Solves #1 scam: pay-and-ghost

**Payment aggregator: CinetPay**
- Official PHP SDK (not Laravel-specific, but works natively in Laravel wrapped in a service class)
- Supports all required payment methods, Flutterwave-backed
- Community-built Laravel packages exist (`cobaf/cinetpay-sdk-laravel`, `DarylNoupik/CinetPay-Laravel`) but are unofficial — use official PHP SDK directly
- **Crypto deferred** — COBAC 2022 directive prohibits formal crypto payment facilitation in CEMAC
- Decision: integrated in Laravel (not separate Node.js microservice) — single codebase, direct model access, simpler infrastructure for pre-launch stage

**Other aggregators evaluated but not selected:**
- Campay — Cameroon-focused, flat 2% fee, good for mobile money but limited card support
- Flutterwave — pan-African, huge Laravel community, best for cross-border (future consideration)
- PayUnit — free APIs, Cameroon-developed, less established
- Moneroo — multi-provider aggregation, CEMAC-wide
- WaZaPAY — only one with crypto but poorly documented

### Current Property Data — ANONYMIZED (confirmed)
- Onboarding data contributes to aggregate stats only
- No linked review visible to landlords/agents
- Protects users searching discreetly while still renting

### Social Auth Providers (confirmed)
- **Google, Facebook, Apple**
- Email captured for billing, notifications, communication
- Phone OTP still TBD as additional option

### "Moving Out" Listing Prompt (confirmed)
- When user finds new housing and updates their address, prompt: "Is your old place becoming available?"
- User confirms → old property auto-listed as available (no agent needed)
- Creates organic supply pipeline from user turnover

### Map Access & Pricing Tiers (confirmed — prices tentative, DB-driven)
Prices stored as **database records** — adjustable without code changes, supports A/B testing.

| Tier | Tentative Price | Access |
|------|----------------|--------|
| Free | 0 FCFA | Basic map — property pins (location + price) |
| Explorer | ~2,000-3,000 FCFA/month | Heatmaps, neighborhood scores, ratings overlay, "find me a neighborhood" tool |
| Premium | ~5,000-8,000 FCFA/month | AI recommendations, rent trends, commute overlays, priority alerts, detailed reports |

**Pricing rationale:** estimates based on Douala rent ranges (30k-150k FCFA), comparable digital services in region, and affordability. Not validated — to be refined by user behavior post-launch.

**Billing model:** system designed to support multiple models simultaneously:
- Subscriptions (monthly/annual)
- Pay-per-use (unlock single reports/views via balance account)
- Credit packs (buy N detailed views for X FCFA)
- Escrow commission (automatic on every transaction — churn-proof)

### Move-Out Exit Review System (proposed, awaiting confirmation)

**Capture:** Structured exit form when user marks "moved out":
- Primary reason (dropdown: water, electricity, maintenance, landlord, neighborhood, rent increase, personal, etc.)
- Would you recommend? (Yes / No / With reservations)
- Free text: "What should the next tenant know?"
- Did conditions worsen during stay? (Yes/No + when)

**Verify:** Multi-layer approach:
- Cross-reference against user's own periodic reviews (inconsistency detection)
- Cross-reference against other residents' reviews of same building
- Seasonal pattern matching (AI agent)
- Community corroboration: nudge current residents to confirm/deny claims (anonymized)
- Confidence scoring: 1 source = "Reported", 2-3 = "Multiple reports", 4+ = "Confirmed"
- AI detects suspicious patterns (contradictions, copy-paste, fresh accounts)

**Warn:** Surface insights to renters:
- Condition badges on listings ("Water: Intermittent — 4 residents report")
- Trend arrows (improving/worsening over time)
- Exit review summaries
- Map color-coding (green/yellow/red)
- Proactive alerts when saving flagged properties

**Monetize:** Integrated into tier system:
- Free: see that badges exist but **blurred/locked** (creates upgrade pull)
- Explorer: full condition badges + exit review summaries
- Premium: trend data + individual exit reviews + heatmaps + proactive alerts
- Landlord revenue: paid public responses to reviews + "verified improvement" badge after fixing issues

### Revenue Resilience — "Solve and Leave" Churn (parked for later)
Housing search is temporary — users find a home and leave. Strategies identified:
1. Pay-per-use alongside subscriptions
2. Escrow commission (churn-proof)
3. Post-move-in value (resident features: neighborhood alerts, landlord comms, community)
4. Annual billing discount
5. Referral credits
6. Agent-side revenue (agents are permanent users)
7. Data/insights as product (neighborhood reports for businesses, investors, planners)

Decision: design system to support multiple billing models from day one. Exact strategy by user behavior.

## 2026-04-03 — Open Questions Resolved

### Phone OTP — DEFERRED to post-revenue (confirmed)
- Social auth (Google, Facebook, Apple) covers the target audience — every smartphone user has at least one account
- Facebook penetration in Cameroon is very high (2025 presidential election traffic as evidence)
- SMS costs from day zero with no revenue is not justified
- Will be added as convenience/fallback once platform generates stable income

### Visit Fee Escrow Flow — SILENCE = CONSENT model (confirmed)
Inspired by Alibaba/Alipay escrow:

| Scenario | Renter | Agent | Outcome |
|----------|--------|-------|---------|
| Happy path | "Visit done" | "Visit done" | Fee released immediately |
| Silence rule | *No response* | "Visit done" | Fee released after deadline |
| Renter disputes | "No visit" | "Visit done" | Dispute opened |
| Agent no-show | "No visit" | *No response* | Fee refunded |
| Both silent | *No response* | *No response* | Fee refunded |

- **Deadline duration**: DB-configurable value, adjustable as platform learns behavior
- **Dispute evidence**: GPS proximity logs + platform chat history + trust scores + pattern analysis
- **No photo/video proof**: deepfake risk makes media verification unreliable — eliminated entirely
- **Repeat offenders**: trust score degradation → loss of escrow protection

### Platform Strategy — PWA FIRST (confirmed)
- Web app (PWA) built in Nuxt as the launch platform
- Mobile app deferred to post-revenue phase
- Avoids Play Store (15%) and App Store (30%) fees on payment processing
- Single codebase to maintain and scale
- GPS via Browser Geolocation API on smartphones (~5-30m accuracy) — sufficient combined with other evidence
- Architecture designed for future mobile wrapper (Capacitor/React Native)

### Chat System — LARAVEL REVERB (confirmed)
Laravel's built-in WebSocket server. Native integration, no third-party costs, self-hosted.

**Required features at launch:**
- Text messaging with rich formatting
- Edit sent messages
- Delete for everyone ("This message was deleted")
- Voice notes
- Image/file sharing
- Read receipts
- Typing indicators

**Deleted messages policy:**
- "Deleted" = hidden from UI, retained server-side for fraud investigation
- Accessible only by platform moderators during dispute resolution
- Transparent in Terms of Service
- NOT monetized (selling deleted messages would destroy trust, push users to WhatsApp)

**Strategic purpose:** Keep all agent-renter communication on-platform to maintain escrow control, preserve dispute evidence, track agent responsiveness, prevent off-platform arrangements.

### Exit Review System — CONFIRMED (Capture → Verify → Warn → Monetize)

**Capture** — structured exit form when user marks "moved out":
- Primary reason (dropdown: water, electricity, maintenance, landlord, neighborhood, rent increase, personal, etc.)
- Would you recommend? (Yes / No / With reservations)
- Free text: "What should the next tenant know?"
- Did conditions worsen during stay? (Yes/No + when)

**Verify** — multi-layer:
- Cross-reference user's own periodic reviews (inconsistency detection)
- Cross-reference other residents' reviews of same building
- Seasonal pattern matching (AI)
- Community corroboration: nudge current residents to confirm/deny (anonymized)
- Confidence scoring: 1 source = "Reported", 2-3 = "Multiple reports", 4+ = "Confirmed"
- AI suspicious pattern detection (contradictions, copy-paste, fresh accounts)

**Warn** — surface to renters:
- Condition badges ("Water: Intermittent — 4 residents report")
- Trend arrows (improving/worsening)
- Exit review summaries
- Map color-coding (green/yellow/red)
- Proactive alerts on flagged saved properties

**Monetize** — integrated into tiers:
- Free: badges visible but blurred/locked
- Explorer: full badges + exit review summaries
- Premium: trends + individual reviews + heatmaps + proactive alerts
- Landlord: paid public responses + "verified improvement" badge

### Landlord Role — DEFERRED to Phase 2 (confirmed)
- Launch with 3 user types: **Renter, Agent, Admin**
- Landlords interact indirectly through agents (mirrors real-world dynamic)
- Phase 2: users can claim a property as their own
- Verification: property tax receipt, land title, or corroboration from 2+ residents
- Multiple co-landlords per property supported (family-owned buildings common)
- Claimed property gets "Landlord active" badge
- Landlord features: respond to reviews, "verified improvement" updates, tenant satisfaction dashboard

### AI Review Agent — CONFIRMED, dynamic triggers (confirmed)
No rigid schedules. AI monitors signals and prompts contextually:
- Time-based: first review ~1 month after move-in, then adaptive
- Event-based: seasonal triggers (rainy season → flood reviews, dry season → water reliability)
- Activity-based: user starts searching → "What changed?" (captures why people leave)
- Data gaps: property missing specific rating → nudge its residents
- Contradiction: agent claims vs resident reviews mismatch → re-confirm
- Community: new review on user's building → "Do you agree?"

**Irregular user strategy (3-touchpoint model):**
1. **Onboarding capture** — current property data on signup (guaranteed moment)
2. **Search-triggered capture** — "Quick update on your place?" when they return to search (high-intent moment)
3. **Move-out capture** — exit review form (guaranteed moment)
4. **Passive data** — search behavior, filters, neighborhoods viewed = data without active input
5. **Micro-prompts** — single-question prompts ("Is water still reliable? 👍/👎") during brief visits

### Pricing Strategy — CURRENT PLAN MAINTAINED, SCALABLE (confirmed)
- Current tier structure (Free / Explorer / Premium) and billing models (subscriptions, pay-per-use, credit packs, escrow commission) are approved as the starting point
- All pricing values stored as DB records — configurable without code changes
- System designed to support multiple billing models simultaneously
- **Strategy will evolve** with ongoing planning and post-launch user behavior data
- Architecture must ensure pricing/billing is modular and extensible — no hardcoded assumptions

### Security Principles (established)
- No photo/video as proof (deepfake vulnerability)
- GPS as supporting evidence, not sole proof
- Server-side immutable audit log for all chat messages
- Trust scores gate access to escrow features
- Pattern detection for repeat dispute abuse
- Always evaluate security implications of every feature

### Escrow Deadline — 48 HOURS initial value (confirmed)
- Renter has 48h after scheduled visit time to dispute
- If no dispute within 48h → payment auto-releases to agent (silence = consent)
- Value stored in DB, adjustable based on platform learnings
- Notifications: renter receives reminder at 24h and 6h before deadline

### Dispute Resolution — AI TRIAGE + ADMIN ESCALATION (confirmed)
**AI auto-resolve (clear-cut cases):**
- Auto-refund renter: agent has multiple prior disputes + no GPS proximity + no chat activity around visit time
- Auto-release to agent: GPS confirms both near property + chat shows scheduling + renter has refund-gaming history

**Escalate to admin (ambiguous cases):**
- Mixed evidence, first dispute for both parties, or edge cases
- Admin reviews: GPS logs, chat history, trust scores, dispute patterns
- Admin makes final judgment

**Appeal process:** losing party can appeal once. Re-reviewed by a different admin.

### Agent Subscription Tiers (confirmed — tentative prices, DB-driven, scalable)

| Tier | Price | Features |
|------|-------|----------|
| **Free** | 0 FCFA | Verified profile, up to 5 active listings, basic messaging, accept visit bookings |
| **Pro** | ~5,000 FCFA/mo | Unlimited listings, lead management tools, response time badge, listing analytics, zone coverage declaration |
| **Premium** | ~10,000 FCFA/mo | Everything in Pro + featured/promoted listings, priority in search results, client CRM dashboard, monthly performance report |

- Prices tentative — will evolve based on traction post-launch
- All tier features and prices stored as DB records (configurable without code changes)
- Designed to be scalable — tiers, features, and pricing can be adjusted at any time

## 2026-04-03 — MVP Scope (confirmed)

### MVP (v1 Launch) — "Trust the Search"
Core value: more trustworthy than Facebook groups, with escrow protection.

**Auth & Onboarding:**
- Social auth (Google, Facebook, Apple)
- Progressive identity verification (social → phone verified → ID verified)
- Renter onboarding: current property data collection (required + optional fields)

**Listings & Search:**
- Agent profiles (verified badge, portfolio)
- Property listings: create, browse, search with filters (location, price, rooms, type)
- Listing status lifecycle (draft → active → rented)
- Media uploads (photos for listings)
- Saved listings & search alerts

**Map:**
- Basic Leaflet + OSM map with property pins (location + price)
- Geocoding (Nominatim, Google fallback)

**Trust & Escrow:**
- Balance account (load via CinetPay: Mobile Money, cards)
- Visit booking with escrow (silence = consent, 48h deadline)
- Dispute flow (AI triage + admin)
- Agent ratings & reviews (post-visit)
- Report system (flag scam listings → admin review)
- Trust scores (basic — from reviews + dispute history)

**Chat:**
- Laravel Reverb real-time messaging
- Full features (edit, delete, voice notes, files, read receipts, typing indicators)

**Admin:**
- Admin dashboard (manage users, listings, disputes, reports)

### Phase 2 — "Know Your Neighborhood"
Once there's enough users and data:
- Exit review system (Capture → Verify → Warn → Monetize)
- AI review agent (dynamic triggers, micro-prompts)
- Heatmaps & neighborhood scores
- "Find me a neighborhood" tool
- Agent subscription tiers (Pro/Premium)
- Renter tiers (Explorer/Premium)
- Landlord role (claim property, respond to reviews)
- Periodic resident reviews

### Phase 3 — "Intelligence Layer"
Revenue and data dependent:
- AI recommendations & rent trend analysis
- Commute overlays
- Phone OTP auth
- Mobile app (Capacitor/React Native)
- Data/insights as product
- Credit packs & advanced billing
- "Moving out" auto-listing prompt

## 2026-04-03 — Onboarding Flows

### Renter Onboarding Flow (in progress)

**Step 1 — Landing & Auth**
- User arrives at platform
- Signs up with Google, Facebook, or Apple (one-tap)
- Account created → social login level

**Step 2 — "Tell Us About Your Situation" (situation-based branching, confirmed)**
First question: *What describes you best?*
- "I'm currently renting" → collect current property data (city, neighborhood, type, rent, optional extras)
- "I'm looking for my first rental" → skip property data, go to search preferences
- "I've rented before but not currently" → optionally collect data on last rental (neighborhood, likes/dislikes — feeds recommendations)
- "I'm searching for someone else" → who for? (child, family, other) — tailors search results

Note: not every user is currently renting. First-time renters, returning renters, homeowners searching for others, etc. are all valid user types.

**Step 3 — Search Preferences**
- What are you looking for? (type, budget range, preferred neighborhoods)
- When do you need to move? (urgently / 1-3 months / just browsing)
- Seeds saved search and enables alerts from day one

**Step 4 — Into the Platform**
- Dropped into search/map view with results matching preferences
- Phone verification prompted when user tries to: contact an agent, book a visit
- ID verification prompted when user tries to: leave a review, access map insights

### Identity Verification — HYBRID approach (confirmed)

**MVP: Manual admin review**
- User uploads photo of CNI (national ID) or passport
- User takes a live selfie (camera capture, not gallery upload — liveness check)
- Admin compares document photo to selfie, checks document legitimacy
- Sufficient at MVP scale

**Post-MVP: Automated KYC API**
- When volume makes manual review a bottleneck, integrate third-party KYC service (Smile ID, Veriff, Onfido, or Jumio)
- Upload flow built from day one to be pluggable — swap manual review for API without changing user-facing flow
- Typical cost: $0.50-2 per verification

**Security requirements (MUST be enforced in technical architecture):**
- Document photos stored encrypted at rest (sensitive personal data)
- Selfie must be live camera capture, not gallery upload (prevents using someone else's photo)
- CNI/passport numbers must be unique in the system (prevents one document → multiple accounts)
- Failed verifications have a cooldown before retry (prevents brute-force with different documents)
- Verification data access restricted to admin role only
- Audit log for all verification actions (who reviewed, when, outcome)

### Renter Step 2 — SOFT GATE (confirmed)
- User can skip situation/property data on signup
- Prompted again after first search: "Help the community by sharing your situation"
- Balances low-friction onboarding with data collection

### Agent Onboarding Flow (confirmed)

**Step 1 — Auth**
- Same social auth (Google, Facebook, Apple)
- Selects role "I'm an agent" during signup

**Step 2 — Profile Setup**
- Full name, phone number
- Profile photo
- Agency name (if applicable) or independent
- Zone coverage: which neighborhoods they operate in (multi-select from location hierarchy)
- Years of experience (optional)

**Step 3 — Identity Verification**
- Same hybrid system as renters: CNI/passport upload + live selfie
- Admin review at MVP, automated KYC API post-MVP
- Agent can use platform while verification is pending (with restrictions — see below)

**Step 4 — First Listing**
- Guided flow to create first property listing
- Property details, photos, pricing, location (pin on map)

**Step 5 — Into the Platform**
- Agent dashboard: active listings, incoming visit requests, messages, reviews

### Unverified Agent Listing Policy — LIVE BUT LIMITED (confirmed)

Unverified agents can create listings immediately, but with restrictions:
- Listings **rank lower** in search results (verified agents get priority)
- **No escrow-protected visits** — renters cannot pay visit fees to unverified agents through the platform
- Persistent prompt to verify: "Verify your identity to unlock full visibility and escrow-protected visits"

**Why this works:**
- No onboarding friction — agents can sign up and list immediately
- Legitimate agents verify within hours to unlock full features
- Scammers can't monetize — no escrow access means no way to extract money through the platform
- Self-selecting — the system design filters out bad actors automatically, no policing needed
- Scales without admin bottleneck (unlike per-listing approval)

## 2026-04-03 — Notification Strategy (confirmed)

### Channels (PWA launch)
- **In-app** — always available, works in any browser
- **Email** — important events, works when user is offline
- **Browser push** — PWA push permission (reliable on Android, limited on iOS Safari)

### Notification Matrix

**Critical (in-app + email + push):**
| Event | Recipient | Notes |
|-------|-----------|-------|
| Visit booked (new) | Agent | Someone wants to visit your property |
| Visit confirmed by both parties | Renter + Agent | Fee released |
| Dispute opened | Renter + Agent | Action required |
| Dispute resolved | Renter + Agent | Outcome + fee disposition |
| Escrow deadline approaching (6h left) | Renter | "Dispute now or payment releases" |
| Account verification approved/rejected | User | Access unlocked or retry needed |
| Account suspended/warned | User | Trust violation |

**Important (in-app + email):**
| Event | Recipient | Notes |
|-------|-----------|-------|
| New message in chat | Recipient | Only if not currently in chat |
| New review received | Agent | Someone rated you |
| Listing reported | Agent | Your listing was flagged |
| Saved search alert | Renter | New listing matches criteria |
| Visit reminder (24h before) | Renter + Agent | Upcoming visit |

**Informational (in-app only):**
| Event | Recipient | Notes |
|-------|-----------|-------|
| Balance loaded successfully | User | Payment confirmed |
| Listing view stats (weekly) | Agent | "Your listings got X views this week" |
| Soft gate prompt | Renter | "Share your situation to help the community" |
| Micro-review prompt | Resident | "Is water still reliable? 👍/👎" |
| Profile completion reminder | User | "Add a photo to build trust" |

### Key Principles
- Users can configure notification preferences (opt out of non-critical channels)
- Email frequency capped — max 3-4/day, batch low-priority into digest
- Push permission prompted at meaningful moments (e.g. after booking a visit), not on first page load

### Notification History & Page
- **Every notification sent must be recorded** in the database (type, channel, recipient, timestamp, read/unread status, payload)
- All in-app notifications displayed in a **dedicated notification page** accessible from the main UI
- Notification page structure and UX to be designed during technical architecture phase

### Scalability Requirement
- Notification matrix must be **DB-driven and configurable** — event types, channels, and priority mappings stored as database records, not hardcoded
- Adding new notification types, changing channels, or adjusting priority should require no code changes on client or server
- Client app reads notification configuration from API — new notification types appear automatically
- This allows post-launch evolution (new events, new channels like SMS when Phone OTP is added, etc.) without breaking existing functionality

## 2026-04-03 — Technical Architecture Session

### What happened
- Explored entire codebase: 9 models, 13 migrations, no controllers/routes/services yet
- Designed complete technical architecture for MVP — schema, API, module boundaries, file storage, packages, implementation sequence
- Architecture written to strategy.md (confirmed) and session plan file

### Key decisions made
1. **Roles: Model + pivot table** — `roles` table + `role_user` many-to-many, not enum column, not Spatie. Seeded with renter/agent/admin. Allows multi-role users in future.
2. **Strings over enums (global convention)** — all existing and new enum() columns replaced with string() columns. PHP Enums handle validation + labels. Avoids PostgreSQL enum migration pain.
3. **Existing migrations need refactoring** — enum→string for profiles (active_name, status), locations (type), market_activities (type, status), media (type)
4. **Existing schema gaps** — locations missing `name` column, media missing mime_type/size/alt_text, profiles need agent fields (agency_name, zone_coverage, bio, etc.)

### Schema domains designed (all in strategy.md)
- Roles & social auth (users alterations + roles + role_user)
- Identity verification (verifications + audit logs)
- Onboarding (renter_situations + search_preferences)
- Saved listings & alerts
- Wallet & payments (wallets + wallet_transactions + payment_transactions)
- Visits & escrow (visits with state machine)
- Disputes & reports
- Reviews & trust scores
- Chat via Reverb (conversations + participants + messages)
- Notifications (DB-driven: notification_types + preferences + Laravel notifications extended)
- Subscriptions (DB-driven: plans + features + pivot + user_subscriptions)
- Platform config (platform_settings key-value)

### Architecture highlights
- API versioned under `/api/v1/`, ~80 endpoints across 17 domain groups
- Module structure: thin Controllers → Services (business logic) → Jobs (async) → Events/Listeners (side effects)
- Generic `DrimNotification` reads DB config — new notification = insert row, no code
- `FeatureGateService` checks subscription features via plan → pivot → value
- File storage: public disk for listings/avatars, encrypted local for verification docs, signed URLs for chat media
- New packages: socialite, reverb, socialiteproviders/apple, intervention/image
- 13-phase implementation sequence with dependency ordering

### Discussion status
- Architecture was proposed but **not yet fully discussed with user** — session ended before deep review
- User confirmed the roles + enum→string decisions specifically
- Full API endpoint list, escrow state machine, trust formula, notification system, etc. need user review in next session

## 2026-04-04 — Architecture Review Session (top-to-bottom walkthrough)

### What happened
- Walked through the entire technical architecture top to bottom with the user
- Reviewed every domain schema: verification, onboarding, wallet, visits/escrow, disputes, reports, reviews/trust, chat, notifications, subscriptions, platform config
- User raised important concerns and all were resolved

### New decisions confirmed
1. **SoftDeletes broadly applied** — all tables except append-only system tables (audit logs, wallet_transactions, payment_transactions, platform_settings, notifications, pure pivots)
2. **`restrictOnDelete()` as default FK strategy** — prevents accidental hard-delete cascading. App-layer handles soft-delete cascading via Eloquent `deleting` events. `nullOnDelete()` only for audit/log FKs (`performed_by`, `reviewed_by`, `resolved_by`, `deleted_by`, `sender_id`). `cascadeOnDelete()` only on pure pivots without SoftDeletes (`amenity_property`, `plan_feature`).
3. **FK on every `_id` column** — no exceptions. User caught missing FKs on `renter_situations.user_id`, `search_preferences.user_id`, and others. All fixed.
4. **`verification_audit_logs.admin_id` renamed to `performed_by`** — clearer naming, FK → users with `nullOnDelete()`. Allows future system/AI actions to be logged too.
5. **Wallet created on user registration** — no lazy creation, simplifies code.
6. **Nullable `sender_id` on messages** — for system-generated chat messages (type = `system`). No dedicated system user.
7. **Performance optimization** — composite indexes on all high-traffic query patterns, cursor pagination for chat, eager loading in API resources, `select()` on heavy queries.
8. **`plan_feature` pivot `value` column explained and confirmed** — stores the feature's value per plan (e.g., `"5"`, `"true"`, `"unlimited"`), interpreted via `value_type` on the feature.

### User concerns raised and resolved
- **Why no FK on some tables?** → Oversight, all fixed. Rule: every `_id` column must have FK constraint.
- **What is `admin_id` in audit logs?** → Renamed to `performed_by` with FK → users (`nullOnDelete`).
- **SoftDeletes + cascadeOnDelete conflict** → Explained that `cascadeOnDelete` bypasses SoftDeletes at DB level. Switched to `restrictOnDelete` as default to prevent data loss.
- **What is `value` on `plan_feature` pivot?** → Explained: holds the plan-specific value for each feature (e.g., max listings = 5 for Free, unlimited for Pro).

### strategy.md updated
Full architecture now includes all confirmed conventions (SoftDeletes map, FK strategy, indexes, app-layer cascade) and every table has explicit FK types and SoftDeletes annotations.

## 2026-04-04 — Pre-Phase 5 Cleanup: UUID, Social Auth Enum, API Resources

### What happened
Addressed 4 points of attention from `plan/point_of_attention.md` before starting Phase 5.

### Decisions confirmed and implemented

1. **SocialProvider Enum** — `App\Enums\SocialProvider` (Google, Facebook, Apple). Used in controller (Laravel implicit enum binding), service, User model cast, factory. Replaces raw string validation.

2. **UUID for External API Exposure** — Every model table now has a `uuid` column. `HasUuid` trait (`App\Models\Concerns\HasUuid`) auto-generates UUID on creation and overrides `getRouteKeyName()`. All API resources return `uuid` as `id`. Form requests validate with `exists:table,uuid`. Services resolve UUIDs → internal integer IDs before DB operations. Integer PKs kept for internal FK joins.

3. **API Resource Nesting** — Replaced raw `_id` fields with nested resource objects. Detail endpoints return full nesting (owner, propertyType, location, amenities, media). Collection endpoints use `whenLoaded()` for conditional nesting. Never nest deeper than one level.

4. **Translation Strategy** — Deferred to post-MVP. UI labels: Laravel `__()` + `lang/` files from day one. User content: Spatie Translatable (JSON columns) when multilingual demand emerges. Documented in strategy.md for future reference.

### Files changed
- New: `app/Enums/SocialProvider.php`, `app/Models/Concerns/HasUuid.php`, migration `add_uuid_to_all_tables`
- Updated: all 15 models (HasUuid trait), all 12 API resources (uuid + nesting), all form requests (uuid validation), all services (UUID resolution), all test files, UserFactory, SocialAuthController, SocialAuthService
- All 137 tests pass (325 assertions)

## 2026-04-05 — Phase 5: Wallet + CinetPay

### What happened
Implemented the full wallet and payment system with CinetPay integration.

### Timezone discussion (pre-Phase 5)
- Confirmed that `config/app.php` timezone is already UTC — all DB timestamps stored in UTC
- User's timezone already stored in `profiles.tz` column (set during onboarding/profile update)
- `UserResource` already exposes the `tz` field to the frontend
- Strategy: API always returns UTC, frontend (Nuxt) converts using user's `tz` via `Intl.DateTimeFormat`
- No backend datetime conversion in API resources — clean separation of concerns

### CinetPay SDK decision
- Official `cinetpay/cinetpay-php` composer package is dead — GitHub repo returns 404
- Decision: use Laravel's HTTP client (`Http::post()`) directly against CinetPay REST API
- Benefits: no external dependency, fully testable with `Http::fake()`, cleaner code
- All CinetPay config via `config/services.cinetpay` → env vars (CINETPAY_API_KEY, CINETPAY_SITE_ID, CINETPAY_SECRET_KEY)

### What was built
- **Enums**: WalletTransactionType (topup, withdrawal, escrow_hold/release/refund, platform_fee), PaymentMethod (MTN MoMo, Orange Money, Visa, MC), PaymentStatus (pending, processing, completed, failed, cancelled, refunded)
- **Migrations**: wallet_transactions (append-only, uuid, morph reference, composite indexes), payment_transactions (append-only, uuid, gateway_transaction_id unique)
- **Models**: WalletTransaction, PaymentTransaction — both with HasUuid, proper casts, relationships
- **Wallet model updated**: added transactions() and paymentTransactions() HasMany relationships
- **WalletService**: getOrCreateWallet, credit/debit with `lockForUpdate()` + `DB::transaction(attempts: 3)`, getTransactions with type filter + pagination
- **PaymentService**: initializeTopUp (CinetPay HTTP), handleWebhook (idempotent), verifyTransaction, mapPaymentMethod
- **Form Requests**: TopUpRequest (100-1M XAF), WithdrawalRequest (500-500K, phone), TransactionHistoryRequest (type filter, per_page)
- **Resources**: WalletResource, WalletTransactionResource, PaymentTransactionResource
- **Controllers**: WalletController (balance, transactions, topUp, withdraw), PaymentWebhookController
- **Routes**: authenticated `/wallet/*`, public `/payments/webhook` (named: api.v1.payments.webhook)

### Key technical decisions
- Wallet operations use pessimistic locking (`lockForUpdate()`) inside DB transactions with deadlock retry (3 attempts)
- `bcadd`/`bcsub` for decimal arithmetic — avoids floating point precision issues
- Webhook handler is idempotent — ignores already-completed payments
- Wallet auto-created on first access (getOrCreateWallet) — user always has a wallet
- Factories include state helpers: `withBalance()`, `frozen()`, `topup()`, `withdrawal()`, `completed()`, `failed()`
- 163 tests passing (402 assertions), 26 new wallet tests

## 2026-04-05 — Cross-Check Audit (PAUSED — resume next session)

### Status: Findings collected, fixes NOT yet applied

Two parallel sub-agents completed thorough audits: Security (25 findings) and Code Quality (35 findings). Context file updated. No code changes made yet — all fixes pending.

### Security Audit — 25 findings (3 Critical, 7 High, 7 Medium, 8 Low)

**CRITICAL:**
1. **Webhook has NO authentication** — POST /payments/webhook accepts any caller. CinetPay secret_key loaded but never used for signature verification. No IP whitelist. Attacker can flood with fake transaction IDs causing outbound HTTP to CinetPay verify endpoint. Fix: add HMAC signature check using secret_key, add IP whitelist middleware, add rate limiting.
2. **User-controlled `notify_url`** — PHPDoc on `initializeTopUp` declares `notify_url` param (not currently in form request validation, but intent exists). Also `return_url` accepts any URL — phishing vector. Fix: hardcode notify_url, validate return_url against frontend domain allowlist.
3. **Public listing `show` exposes drafts/archived** — `ListingController::show()` has no status check. Any UUID → any listing regardless of status. Fix: add `if ($listing->status !== ACTIVE) abort(404)`.

**HIGH:**
4. **No rate limiting anywhere** — login, register, top-up, withdrawal all unthrottled. Brute-force and DoS risk. Fix: add `throttle` middleware.
5. **IDOR on property_id in listing creation** — agent can reference any property UUID, not just their own. Fix: add `owner_id` check in validation rule.
6. **`is_frozen` in Wallet $fillable** — mass assignment could let user unfreeze wallet. Fix: remove from fillable.
7. **`user_id` in $fillable on MarketActivity, RenterSituation, SearchPreference, SavedListing** — defense-in-depth risk. Fix: remove from fillable, use relationship methods only.
8. **`owner_id` in Property $fillable** — same issue. Fix: remove from fillable.
9. **Withdrawal has no secondary verification** — instant debit with no OTP/cooldown. Fix: add cooldown or threshold-based admin approval.

**MEDIUM:**
10. LocationController uses raw unvalidated input (type, parent_id).
11. `per_page` unvalidated on myListings, PropertyController, SavedListingController — DoS via per_page=999999.
12. CORS max_age=0 — doubles preflight requests.
13. TopUpRequest return_url accepts any URL (phishing).
14. `status` in MarketActivity $fillable — could bypass publish workflow.
15. No idempotency protection on top-up initialization.
16. Webhook doesn't verify payment amount matches stored amount.

**LOW:**
17. Social auth matches by email not (provider, provider_id) — account hijack risk.
18. Password nullable for social users (future dual-access concern).
19. Sanctum tokens never expire.
20. Old tokens not revoked on login.
21. File upload path uses internal integer ID.
22. `extra_data` accepts unvalidated nested arrays.
23. EnsureRole leaks required role name in 403 response.
24. Default `/api/user` route returns raw model not UserResource.
25. Media upload validates extension not MIME content.

### Code Quality Audit — 35 findings (8 Must Fix, 16 Should Fix, 11 Nice to Have)

**MUST FIX:**
1. **N+1 on EnsureRole** — `hasRole()` always queries DB even when roles loaded. Fix: check `relationLoaded('roles')` first.
2. **Roles never eager-loaded in middleware** — extra DB hit every agent request. Fix: `loadMissing('roles')`.
3. **MediaService::setPrimary N+1** — lazy-loads polymorphic mediable. Fix: pass parent model.
4. **MediaController assumes mediable is always Property** — no morph type check. Fix: check mediable_type.
5. **6 enums missing `declare(strict_types=1)`** — ProfileStatus, ProfileActiveName, LocationType, MarketActivityType, MarketActivityStatus, MediaType.
6. **ListingController::show() exposes drafts** — duplicate of security #3.
7. **Token creation inconsistency** — register creates token in controller, login in service.
8. **payment_transactions missing status index**.

**SHOULD FIX:**
9. Enum case naming inconsistency (UPPER_CASE vs TitleCase) — project guidelines say TitleCase.
10. Profile model missing HasFactory trait, no ProfileFactory.
11-14. Multiple models missing PHPDoc on relations (Property, Location, Amenity, RenterSituation, etc.).
15. Authorization logic duplicated across controllers — should use Policies.
16. `resolveUuids()` duplicated across 3 services — extract to shared trait.
17. LocationController::tree() uses manual `whereNull('deleted_at')` instead of relying on SoftDeletes scope.
18. LocationController::tree() has business logic in controller — move to service.
19. Date formatting inconsistency across API resources.
20. ListingService::search() sort_by should be whitelisted at service level too (defense in depth).
21. WalletService credit/debit accept `float` for money — should accept `string` to preserve precision.

**NICE TO HAVE:**
22. UserResource inlines wallet/profile instead of using dedicated resources.
23. RoleResource defined but never used.
24. profiles table missing unique constraint on user_id.
25. LocationController::index() accepts unvalidated input.
26-35. Various factory improvements, unused parameters, config reading patterns.

### Next steps (when resuming)
1. Fix all CRITICAL and HIGH security issues first
2. Fix MUST FIX code quality issues
3. Fix MEDIUM security + SHOULD FIX quality items
4. Run Pint + full test suite
5. Commit as "Security hardening + code quality fixes"

## 2026-04-05 — Audit Fixes Applied (commit `aa6957b`)

All 25 security + 35 code quality findings fixed, tests green (163/402). See `plan/changelog/devLog.md` for full details.

## 2026-04-05 — Documentation Decisions

### Technical Documentation at End of Project
- At the end of development + deployment phases, produce comprehensive technical documentation
- Must include architectural reasoning and security explanations (the "why", not just the "what")
- Examples: mass-assignment hardening via relationship-based FK injection, HMAC webhook verification, UUID external ID strategy, rate limiting rationale
- Target audience: a new developer joining the project

### Changelogs
- `plan/changelog/devLog.md` — full technical detail for developers (every commit)
- `plan/changelog/prodLog.md` — deployment-focused for ops (migrations, env vars, breaking changes)

## 2026-04-05 — Phase 6: Visits + Escrow (commit `e700cd7`)

### What was built
- **Enums**: VisitStatus (pending, scheduled, completed, cancelled, disputed, expired), EscrowStatus (pending_payment, paid, confirmed, completed, disputed, expired, cancelled, resolved) with `label()` and `isFrozen()` helpers
- **Migration**: `create_visits_table` — composite indexes on (status, escrow_deadline_at), (renter_id, status), (agent_id, status), (scheduled_at). GPS coordinate columns for both parties (decimal:7). SoftDeletes.
- **Model**: Visit with HasUuid, HasFactory, SoftDeletes, relationships (marketActivity, renter, agent, walletTransactions morphMany)
- **Factory**: VisitFactory with 9 states (pending, scheduled, agentConfirmed, renterConfirmed, bothConfirmed, cancelled, disputed, pastDeadline, pastDeadlineAgentConfirmed)
- **EscrowService**: hold (debit renter wallet), release (credit agent wallet), refund (credit renter wallet). All pass Visit as morph reference for wallet transaction audit trail.
- **VisitService**: book (validates listing active, not own listing, no duplicate active visit, holds escrow), cancel (refund + state update), confirm (dual-party with GPS, agent confirms → SCHEDULED, both confirm → immediate escrow release), dispute (renter-only, freezes escrow), listForUser (role/status filter, paginated)
- **ProcessEscrowDeadlines command**: `escrow:process-deadlines` scheduled every 15 min. Queries visits past deadline with PAID/CONFIRMED escrow. Silence rules: agent confirmed + renter silent → release to agent; all other cases → refund to renter. lockForUpdate + DB::transaction with error logging.
- **Form Requests**: BookVisitRequest (market_activity_id uuid, scheduled_at, visit_fee), ConfirmVisitRequest (optional GPS coords), ListVisitRequest (role, status, per_page)
- **VisitResource**: returns uuid as id, nested listing/renter/agent via whenLoaded
- **VisitController**: 6 endpoints (index, store, show, confirm, cancel, dispute)
- **Routes**: `/api/v1/visits/*` under auth:sanctum middleware
- **Schedule**: registered in `routes/console.php`

### Key technical decisions
- WalletService `$reference` parameter broadened from `?PaymentTransaction` to `?Model` — enables Visit morph polymorphism for escrow wallet transactions
- User model gained `visitsAsRenter()` and `visitsAsAgent()` relationships
- Escrow deadline is 48h from scheduled_at, set on booking (if scheduled_at provided) or on agent confirmation (if not)
- Visit fee default 3,000 XAF, configurable per booking (500-100,000 range)
- 27 new feature tests, 190 total passing (462 assertions)

## 2026-04-05 — Scramble API Docs Setup (IN PROGRESS)

### Status: Package installed, configuration pending

**Scramble v0.13.17** installed as `require-dev` dependency. Still needs:
1. Publish and configure `config/scramble.php` (api_path → api/v1, info, Sanctum bearer auth)
2. Configure `AppServiceProvider::boot()` with 3 security layers:
   - `Scramble::ignoreDefaultRoutes()` + manual registration only outside production
   - `viewApiDocs` gate: local → anyone, test/staging → admin only, production → never
   - Middleware: `auth:sanctum` + `role:admin` on test VPS
3. Create `VerifyProductionSafety` command (asserts Scramble not installed + APP_DEBUG false)
4. Update `.env.example` with environment documentation
5. Run tests, Pint, commit

### Deployment environments (confirmed)
- **Local** (dev PC) — full Scramble access, no auth required
- **Test** (future VPS) — Scramble behind auth:sanctum + admin role, for QA and field testers
- **Production** (future VPS) — Scramble physically absent (`composer install --no-dev`), plus deployment guard command

### Security strategy: 4 layers
1. `require-dev` only → `--no-dev` in production = zero code on disk
2. Environment gate + route suppression → routes only register outside production
3. Middleware on test → auth:sanctum + role:admin
4. Deployment safety command → `php artisan app:verify-production` blocks deploy if Scramble detected

### Decision: NOT stripping composer.json in deploy scripts
User proposed stripping Scramble from composer.json during test→production migration. Decided against because `composer install --no-dev` already handles this, and editing lockfiles mid-deploy risks corruption. Post-deploy verification command (Layer 4) is safer.

## 2026-04-05 — Scramble API Docs Setup (COMPLETE)

### What was built
- Published `config/scramble.php` — api_path = `api/v1`, Sanctum bearer auth, project title/description
- `AppServiceProvider::configureApiDocs()` — 4-layer security (require-dev, route suppression, viewApiDocs gate, conditional auth middleware)
- `VerifyProductionSafety` command — deploy pipeline guard (exit 1 if Scramble installed or debug on)
- `.env.example` updated with all missing env vars
- 5 new tests (195 total, 471 assertions)

### Docs access by environment
- **Local**: open at `/docs/api`, no auth
- **Testing**: open (gate allows), for automated tests
- **Test VPS**: behind `auth` middleware + admin role gate
- **Production**: routes suppressed + package absent (`--no-dev`)

## 2026-04-05 — Phase 7: Chat (Reverb) (commit `0a78c54`)

### What was built
- Installed `laravel/reverb` v1.10.0 with broadcasting infrastructure
- 3 migrations: conversations, conversation_participants, messages
- `MessageType` enum (TEXT, IMAGE, FILE, VOICE_NOTE, SYSTEM)
- 3 models: Conversation, ConversationParticipant (full Model, not Pivot), Message
- 3 factories with comprehensive states
- `ChatService` — createConversation, sendMessage, editMessage, deleteMessage, markAsRead, listConversations/Messages, sendSystemMessage, ensureParticipant
- 5 form requests, 3 API resources, 2 controllers (10 endpoints)
- 5 broadcast events: MessageSent, MessageEdited, MessageDeleted (ShouldBroadcast), TypingStarted, TypingStopped (ShouldBroadcastNow)
- Channel authorization: `conversation.{uuid}` — only active participants
- File download endpoint (local disk has no temporaryUrl)
- 28 new tests (223 total, 523 assertions)

### Key decisions
- ConversationParticipant is a full Model — has its own id, SoftDeletes, last_read_at
- Reverb needs pcntl (Linux only) — Windows dev uses BROADCAST_CONNECTION=log, tests use Event::fake()
- Conversation deduplication: same visit_id, or same user+listing combination
- Deleted messages hidden from UI but retained in DB for dispute investigation
- System messages have sender_id=null, type=SYSTEM
- Files stored at `chat/{conversation_uuid}/{uuid}.{ext}` on local disk
- Cursor pagination for messages (infinite scroll ready)
- Authorization in service layer (ensureParticipant), not Policies

## 2026-04-06 — Phase 13: Identity Verification

Built Phase 13 before Phase 8 — identity verification is a trust foundation that Reviews + Trust scores can build on.

### What was built
- 3 enums: DocumentType (CNI, Passport), VerificationStatus (pending/approved/rejected), VerificationAction (submitted/approved/rejected/resubmitted)
- Config file (`config/verification.php`) instead of platform_settings table — max_attempts=3, cooldown_hours=24, disk=local
- 2 migrations: identity_verifications (uuid, doc hash, file paths, status, attempt tracking, cooldown, SoftDeletes) + verification_audit_logs (append-only, no updated_at, no SoftDeletes)
- IdentityVerification model + VerificationAuditLog model
- VerificationService: submit (attempt/cooldown/duplicate doc checks, file storage), approve, reject, getStatus, listPending — all with audit logging
- 6 API endpoints: user submit + status, admin list + review + download doc/selfie
- EnsureIdVerified middleware registered as `verified.id` but NOT applied to existing routes
- User model: identityVerifications(), latestVerification(), isIdentityVerified()
- 25 new tests (248 total, 588 assertions)
- Commit: `9ce3910`

### Key decisions
- document_number_hash uses regular index (not unique) — uniqueness enforced at service layer against APPROVED records of other users only, to handle same-user resubmissions and soft-deleted records
- Config-driven limits instead of platform_settings table — table doesn't exist yet, config is sufficient and easy to migrate later
- verified.id middleware registered but not applied — adding it to agent routes would be a breaking change, defer to deliberate follow-up
- Audit logs are append-only for compliance/dispute evidence
- Files stored on local disk at verifications/{user_id}/ — admin-only access via streamed download endpoints

## 2026-04-06 — Phase 8: Reviews + Trust Scores (commit `03f8e66`)

### What was built
- Config: `config/trust.php` — formula weights and gate thresholds (config-driven, not hardcoded)
- 2 migrations: reviews (uuid, visit_id unique, 3 ratings, overall_rating, comment, is_visible, composite index), trust_scores (uuid, user_id unique, score/counters, score index)
- 2 models: Review (HasUuid, SoftDeletes, scopeVisible), TrustScore (HasUuid, SoftDeletes, isTrusted/isEscrowRevoked/hasRankPenalty)
- 2 factories: ReviewFactory (fiveStars/oneStar/hidden/withComment), TrustScoreFactory (trusted/lowScore/withReviews)
- ReviewService: submit (guards: completed visit, renter-only, ID-verified, no duplicate; auto-compute overall_rating; trust recompute), getAgentReviews, adminIndex, toggleVisibility
- TrustScoreService: recompute (aggregate visible reviews, config formula, clamp 0-100), getScore (firstOrCreate)
- 3 form requests, 2 resources, 2 controllers
- 6 API endpoints: public (agent reviews, trust scores), auth (submit review, show review), admin (list, toggle visibility)
- User model: reviewsGiven(), reviewsReceived(), trustScore()
- Visit model: review() HasOne
- 33 new tests (281 total, 671 assertions)

### Key decisions
- Trust formula weights in config/trust.php — easy to migrate to platform_settings when built
- disputes_won/disputes_lost stay at 0 until Phase 9 — recompute() already reads them
- overall_rating = avg of 3 ratings, computed at service layer
- Trust recomputed synchronously (single aggregate query + arithmetic)
- Public endpoints for agent reviews and trust scores (no auth)
- is_visible in ReviewResource exposed only to admins (conditional)

## Still Open (pre-2026-04-25)
- Phase 9: Disputes + Reports — admin dispute resolution, depends on Visits + Escrow
- Phase 10: Notifications — DB-driven, cross-cutting
- Phase 11: Subscriptions + Feature Gating — agent tiers, depends on Auth
- Phase 12: Admin Dashboard — depends on all
- Phase 4 Frontend — Nuxt 4 + Leaflet map (separate project)
- Final technical documentation (after development + deployment complete)

## 2026-04-25 — Status Review + D1-D5 Resolution + Phase 5.5 Design + Regulatory Posture

### Session goals achieved
- Reviewed implementation status (all 13 strategy phases mapped to commits and remaining work)
- Resolved all 5 open audit items (D1-D5) carried over from pre-Phase 9 audit
- Designed new Phase 5.5 (Multi-currency foundations) prompted by user's expansion thinking
- Conducted full CEMAC e-money regulatory analysis and ratified Posture 1
- Rescoped D3 from generic withdrawal to agent-payout + renter-refund
- Settled three remaining UX/process questions (terminology, lawyer timing, CinetPay outreach)
- Approved consolidated implementation plan
- Created `plan/regulatory_decisions.md` for ongoing reference

### D1 — Multi-session auth (DECIDED)
Replace single-session with multi-device sessions plus guardrails:
- Drop `tokens()->delete()` from `AuthService::login`
- Set `sanctum.expiration` to 30 days (43200 min, env-overridable via `SANCTUM_TOKEN_TTL_MINUTES`)
- Per-device token names from optional `device_name` payload (default = derived from User-Agent)
- Three new endpoints: `GET /auth/sessions`, `DELETE /auth/sessions/{id}`, `POST /auth/logout-everywhere`
- New `SessionController` + `SessionResource`
- Deferred to Phase 10: "new login from new device" notification
- Deferred to Phase 11: per-plan max-concurrent-devices feature gate

### D2 — Visit fee model (DECIDED, folded into Phase 5.5)
Agent-set per-listing visit fee with platform-enforced bounds. Renter sees fee on listing detail before booking. Bounds are per-currency, DB-driven (`currency_visit_fee_bounds` table) for admin tunability without redeploy.

### D3 — Withdrawal payout (RESCOPED — DECIDED)
Original: implement CinetPay disbursement so generic user withdrawal works.
Rescoped (under Posture 1): drop generic withdrawal, build:
- `agent_earnings` append-only ledger (accrue on escrow release)
- `AgentPayoutService` with CinetPay disbursement, status polling, refund-on-failure, structured invoicing for regulatory defensibility
- `RefundService` for renter unused-balance returns to original payment method (closed-loop)
- `WalletController::withdraw` removed or admin-restricted
- All flows audit-logged

### D4 — Doc number hash (DECIDED)
Replace unsalted SHA-256 with HMAC-SHA256 using env-stored pepper:
- `hash('sha256', ...)` → `hash_hmac('sha256', $n, config('verification.hash_pepper'))`
- New env var `VERIFICATION_HASH_PEPPER` (64-byte random hex)
- Runtime guard in `AppServiceProvider::boot()` for non-local environments
- No data migration needed (pre-launch)

### D5 — Social auth flow (DECIDED)
Architecture confirmed: Nuxt drives navigation, Laravel returns redirect URL as JSON, Nuxt navigates browser to provider, provider redirects to Nuxt callback page, Nuxt POSTs `{code, state}` to Laravel callback endpoint, Laravel exchanges code via Socialite and returns Sanctum token.

Three security additions:
1. **Signed state** (Option A — no storage required): state = `base64url(nonce.expires.code_verifier.signature)` where signature = HMAC-SHA256 with `app.key`. 10-min TTL. Validated by recomputing HMAC.
2. **PKCE**: `code_verifier` generated server-side, embedded inside the signed state, `code_challenge` sent to provider. On callback, verifier extracted from validated state and sent to provider's token endpoint.
3. **Email-collision Policy B**: when callback email matches existing account but no `social_provider_id` linked, return `EMAIL_EXISTS_REQUIRES_LINK`. User must log in with password to link.

Apple POST callback handling documented but provider integration deferred until enabled.

### Phase 5.5 — Multi-currency foundations (DECIDED, NEW)
Triggered by user's expansion thinking (CEMAC + neighbouring countries). Build infrastructure now (refactor cost grows quickly), enable only CEMAC at launch.

Decisions:
- Seed all 6 CEMAC countries active (CM, CF, TD, CG, GQ, GA — all on XAF, all on CinetPay)
- Country inference at registration: phone number (libphonenumber) → IP fallback (MaxMind GeoLite2) → user confirms via dropdown
- DB-driven visit fee bounds (`currency_visit_fee_bounds` table)
- `wallets.currency` becomes FK to new `currencies` table

New tables: `currencies`, `countries`, `country_currency` (pivot), `payment_gateways`, `country_currency_gateway`, `currency_visit_fee_bounds`. Plus `country_id` on `profiles`, `currency_id` + `visit_fee` on `market_activities`. Wallets refactored to per-currency unique constraint.

New services: `CountryInferenceService`, `PaymentGatewayResolver`. WalletService becomes per-currency. PaymentService gateway resolved from `(country, currency)` lookup. Listing search auto-scopes to user's country (geo-fence — cross-border bookings disallowed v1).

New packages: `giggsey/libphonenumber-for-php`, `geoip2/geoip2`.

### Regulatory analysis — Posture 1 (DECIDED)
Full analysis in `plan/regulatory_decisions.md`. Key points:
- CEMAC framework: BEAC + COBAC, Règlement N°04/18 governs e-money
- Closed-loop (single-platform credit) generally NOT regulated; open-loop (transferable, withdrawable) IS regulated as e-money requiring EMI license (~1.5B XAF capital)
- **Posture 1 ratified**: closed-loop wallet only; no generic withdrawals; no P2P transfers; agent payouts framed as service-rendered; renter unused balance refunds to original payment method
- Internal `wallets` schema unchanged; user-facing terminology becomes "Balance" (EN) / "Solde" (FR)
- Pre-launch lawyer engagement is non-negotiable

### Three small open questions resolved (2026-04-25)
- **Terminology**: "Balance" (EN) / "Solde" (FR) — schema stays as `wallets`, only user-facing copy migrates
- **Lawyer engagement**: Two-phase model — Phase A scoping consultation (1-2 hrs, ~50-200k XAF) before D3 starts; Phase B deep review pre-launch (ToS, KYC, contracts, data protection)
- **CinetPay outreach**: Informational outreach now/before D3 — learn wallet-as-a-service options, disbursement API tiers, KYC integration. Formal partnership negotiation deferred to pre-launch with traction.

### Approved implementation order
1. **Auth hardening** — D4 + D1 + D5 (next session start point)
2. **Phase 5.5** — Multi-currency foundations + D2
3. **D3 (rescoped)** — Agent earnings payout + renter refund
4. **Phase 9** — Disputes + Reports (original sequence resumes)
5. **Phase 10** — Notifications (DB-driven)
6. **Phase 11** — Subscriptions + Feature Gating (both direct and wallet payment flows)
7. **Phase 12** — Admin Dashboard

### Pre-launch action items (parallel to coding work)
- Lawyer Phase A scoping — schedule before D3 starts
- CinetPay informational outreach — schedule before D3 starts
- Lawyer Phase B deep review — schedule pre-launch
- ToS / KYC documentation — pre-launch
- User-facing copy migration to "Balance/Solde" — when Phase 11 UI lands

### Files created/updated this session
- New: `plan/regulatory_decisions.md` — comprehensive regulatory analysis + decisions, for future technical/functional documentation
- Updated: this `plan/context.md` (current session entry)
- Memory updates: `project_pending_discussions.md` (D1-D5 resolved), `project_next_implementation_sequence.md` (new), `project_regulatory_posture.md` (new), `project_implementation_progress.md` (refreshed)

### Next session entry point
Start mini-phase 1 — Auth hardening (D4 + D1 + D5 in one commit). All design decisions captured in approved plan file `C:\Users\jtuku\.claude\plans\hi-claude-please-go-generic-crayon.md`.

---

## [2026-04-26] Mini-phase 1 — Auth hardening (D4 + D1 + D5) IMPLEMENTED

### Outcome
Single commit `c5f4638` — "Auth hardening (D4 + D1 + D5) — pepper, multi-session, signed-state OAuth". Test suite 286 → 315 (770 assertions), all green. Zero regressions in pre-existing phases.

### What landed

**D4 — HMAC-SHA256 doc hash with env pepper**
- `VerificationService::hashDocumentNumber()` private helper replaces the inline `hash('sha256', ...)` call. Uses `hash_hmac('sha256', $documentNumber, config('verification.hash_pepper'))`. Throws if pepper is empty.
- `config/verification.php` exposes `hash_pepper` from `VERIFICATION_HASH_PEPPER` env.
- `AppServiceProvider::assertVerificationPepperConfigured()` runs in `boot()` and throws outside `local`/`testing` when the pepper is empty.
- `phpunit.xml` seeds a deterministic pepper for tests; existing duplicate-detection test updated to seed via HMAC.
- `.env.example` and `.env` (local dev) updated.
- New tests: pepper-vs-plain assertion, empty-pepper-throws.

**D1 — Multi-session auth with guardrails**
- Dropped `$user->tokens()->delete()` from `AuthService::login`. Tokens now coexist per device.
- `AuthService::issueToken()` private helper resolves the device label (explicit `device_name` → `User-Agent` → `'unknown-device'`, capped at 255 chars) and revokes any prior token of the same name on the same user before creating the new one — keeps the sessions list tidy on same-device re-login.
- `AuthService::register()` and `login()` now accept `?string $deviceName` and `?string $userAgent`.
- `LoginRequest` and `RegisterRequest` accept optional `device_name` (nullable, max 255).
- `AuthController` passes `$request->userAgent()` into the service.
- `config/sanctum.php` `expiration` now reads `SANCTUM_TOKEN_TTL_MINUTES` (default 43200 = 30 days).
- New `App\Http\Controllers\Api\V1\Auth\SessionController`:
  - `index()` → `GET    /api/v1/auth/sessions` — sorted by `last_used_at` desc, returns `SessionResource` collection
  - `destroy($id)` → `DELETE /api/v1/auth/sessions/{id}` — scoped to current user (404 on cross-user attempt)
  - `logoutEverywhere()` → `POST   /api/v1/auth/logout-everywhere`
- New `App\Http\Resources\V1\SessionResource` exposes `id, name, last_used_at, created_at, expires_at, is_current`.
- Routes registered under existing `auth:sanctum` group with `whereNumber('id')`.
- **Latent bug found and fixed**: `App\Models\User` was missing `Laravel\Sanctum\HasApiTokens` trait — `createToken()` and `tokens()` would have errored at runtime. There were no tests covering the auth flow before this commit, so the gap had been hidden.
- New tests in `tests/Feature/Auth/AuthTest.php` (register / multi-session retention / same-device dedup / bad creds / current-token-only logout) and `tests/Feature/Auth/SessionTest.php` (list / revoke / cross-user 404 / logout-everywhere / unauth / expiry config).

**D5 — Social auth: signed state + PKCE + Policy B**
- New `App\Services\Auth\OAuthStateService`:
  - `issue()` → `{state, code_verifier, code_challenge}`. State = `base64url(json{v,n,e,cv}).base64url(hmac_sha256(body, app.key))`.
  - `consume(string $state): string` — validates signature (constant-time), version, expiry; checks cache for nonce reuse and marks consumed; returns the embedded code_verifier.
  - PKCE: 64 random bytes → base64url verifier (≥86 chars), code_challenge = base64url(sha256(verifier)).
  - Replay protection via `Cache::has`/`put` keyed by nonce, TTL = remaining state TTL.
- `config/auth.php` adds `oauth_state_ttl` (env `OAUTH_STATE_TTL_SECONDS`, default 600).
- `SocialAuthService` refactored:
  - `generateRedirectUrl(SocialProvider)` → `{url, state}`. Builds Socialite URL via `->stateless()->with([state, code_challenge, code_challenge_method=S256])->redirect()->getTargetUrl()`. Skips Socialite's own PKCE since that uses the session.
  - `handleProviderCallback($provider, $code, $state, $deviceName, $userAgent)` — consumes state (one-shot), passes `code_verifier` via Socialite's `with([code_verifier])` (stateless mode merges into token-fields), then resolves user.
  - Policy B enforced in `resolveUser()`: existing email + no link → throws `EmailAlreadyExistsException` instead of silently linking.
- New `App\Exceptions\Auth\EmailAlreadyExistsException` with `render()` method returning `422 { message, code: 'EMAIL_EXISTS_REQUIRES_LINK', email, provider }`.
- New `App\Http\Requests\Auth\SocialCallbackRequest` validates `{code, state, device_name?, user?}` (the `user` shape supports Apple's POST callback fields).
- `SocialAuthController::redirect()` returns JSON `{url, state}`. `callback()` is now POST and accepts `SocialCallbackRequest`.
- `routes/api.php` flips `/auth/social/{provider}/callback` from `GET` → `POST`.
- `.env` and `.env.example` repoint `GOOGLE_REDIRECT_URI` / `FACEBOOK_REDIRECT_URI` / `APPLE_REDIRECT_URI` to `${FRONTEND_URL}/auth/{provider}/callback`. **OAuth client redirect URIs in each provider's dashboard must be updated to match before the social flow works against real providers.**
- New env vars documented: `OAUTH_STATE_TTL_SECONDS`, `OAUTH_ALLOWED_REDIRECT_URIS` (the latter is reserved for future use — when the SPA passes a `return_to` URL we'll enforce it; not used today).
- Tests: `tests/Feature/Auth/OAuthStateServiceTest.php` (issue, round-trip, tampered sig, tampered body, malformed, expired, replayed) and `tests/Feature/Auth/SocialAuthTest.php` (redirect URL shape, unknown provider, new user creation, existing linked user, Policy B collision blocks auto-link, invalid state, replayed state, request-body validation).

### Discoveries during implementation

- **`User` model lacked `HasApiTokens`** — discovered when SocialAuthTest first hit `tokens()` and the dynamic call failed. Pre-existing `AuthService::login` and `register` would have errored in production at the `createToken('auth-token')` call. This was a latent bug masked by the absence of any auth-flow tests.
- **Sanctum `expires_at` is null on token rows** — Sanctum enforces TTL via `created_at + config('sanctum.expiration')` in the Guard's `isValidAccessToken()`. The token row's `expires_at` column is only populated when an explicit `DateTimeInterface` is passed to `createToken()`. The session-resource `expires_at` field will mostly be null in our setup.
- **AuthManager caches resolved guards across HTTP requests inside the shared test container.** After a bearer-auth request, `Auth::guard('sanctum')->user()` returns the cached user on the next request inside the same test, even after the underlying token row was deleted. Production isn't affected (each request gets its own container scope). The `logout-everywhere` test calls `Auth::forgetGuards()` between the POST and the follow-up GET — documented in the test with a comment.
- **Socialite PKCE works with stateless flow** by skipping `enablePKCE()` and instead passing `code_challenge` / `code_challenge_method` via `->with(...)` on redirect, and `code_verifier` via `->with(...)` on token exchange. `with()`-supplied values are merged into both `getCodeFields()` and `getTokenFields()` regardless of the `usesPKCE` flag.

### Files created/updated

New files (10):
- `app/Services/Auth/OAuthStateService.php`
- `app/Http/Controllers/Api/V1/Auth/SessionController.php`
- `app/Http/Resources/V1/SessionResource.php`
- `app/Http/Requests/Auth/SocialCallbackRequest.php`
- `app/Exceptions/Auth/EmailAlreadyExistsException.php`
- `tests/Feature/Auth/AuthTest.php`
- `tests/Feature/Auth/SessionTest.php`
- `tests/Feature/Auth/SocialAuthTest.php`
- `tests/Feature/Auth/OAuthStateServiceTest.php`
- `plan/regulatory_decisions.md` (carried forward from 2026-04-25 — committed in this commit)

Modified files (16): `AuthService.php`, `AuthController.php`, `LoginRequest.php`, `RegisterRequest.php`, `SocialAuthService.php`, `SocialAuthController.php`, `VerificationService.php`, `AppServiceProvider.php`, `User.php`, `config/auth.php`, `config/sanctum.php`, `config/verification.php`, `phpunit.xml`, `routes/api.php`, `.env`, `.env.example`, `tests/Feature/Verification/VerificationTest.php`, `plan/changelog/devLog.md`, `plan/changelog/prodLog.md`.

### Pre-deploy checklist (from prodLog)

1. Generate per-environment `VERIFICATION_HASH_PEPPER` (`bin2hex(random_bytes(32))`).
2. Set `SANCTUM_TOKEN_TTL_MINUTES`, `OAUTH_STATE_TTL_SECONDS` in each env.
3. Update Google / Facebook / Apple OAuth client redirect URIs in each provider's dashboard to the Nuxt callback URLs.
4. Confirm Nuxt SPA OAuth flow updated to POST `{code, state}` to Laravel callback (was GET).
5. Communicate to frontend: login no longer revokes other tokens; `EMAIL_EXISTS_REQUIRES_LINK` is a new error code from the social callback.

### Next session entry point

Mini-phase 2 — **Phase 5.5: Multi-currency foundations + D2** per the approved plan file (`C:\Users\jtuku\.claude\plans\hi-claude-please-go-generic-crayon.md`). Schema lives in plan; rollout sequence:

1. Currencies + countries + payment_gateways + pivots (tables + seeders for the 6 CEMAC countries on XAF/CinetPay).
2. `currency_visit_fee_bounds` table + seeder (XAF: min 1000, max 10000, default 3000).
3. Add `country_id` to `profiles` (nullable → backfill → NOT NULL).
4. Refactor wallets (string `currency` → FK `currency_id`, drop unique on `user_id`, add unique `[user_id, currency_id]`).
5. Add `country_id` + `visit_fee` to `market_activities`.
6. Service refactors (`WalletService`, `PaymentService`, `VisitService::book`, listing geo-fence) + tests.
7. New `CountryInferenceService` (libphonenumber + MaxMind GeoLite2) + `RegisterRequest` integration.

Two new packages to install: `giggsey/libphonenumber-for-php`, `geoip2/geoip2`. MaxMind GeoLite2 free DB needs to be downloaded (will need a license key from MaxMind — flag this at session start).

Implementation may want to be split into 2-3 commits if the diff gets large: (a) tables + seeders, (b) wallet refactor, (c) country inference + listing geo-fence. User's commit-after-every-task rule applies — confirm grouping at session start.

---

## [2026-04-26] Phase 5.5 Commit A — Reference data + MaxMind plumbing

### Outcome
Single commit `353ee72` — "Phase 5.5 Commit A — reference data + MaxMind plumbing". Test suite 315 → 333 (821 assertions), all green. Zero regressions.

### Session decisions confirmed
- **Local MaxMind DB approach** (over Web Service tier) — sub-millisecond lookups, no query caps, weekly auto-update via cron.
- **GeoLite2 Country edition** (not City) — country precision is sufficient for CEMAC bloc geo-fencing (~9.4 MB vs ~80 MB for City).
- **Per-environment license keys** — one MaxMind license key per environment (drim-home-dev, drim-home-test, drim-home-prod), each named distinctly. Blast radius = one env on rotation.
- **Gitignored DB + manual first-time install** — `.mmdb` lives in `storage/app/private/geoip/` (private storage, never publicly accessible). First-time install per env is a manual `php artisan geoip:update`; cron handles ongoing refresh weekly Tuesday 03:00.
- **Q1 — Country backfill**: dev DB will be refreshed via `migrate:fresh --seed` for Commit B (no production data to preserve pre-launch).
- **Q2 — Geo-fence for guests**: 3-tier visibility — auth user sees their country only, unauth guests see all listings from `is_active = true` countries, admin bypasses.
- **Q3 — Deploy hook strategy**: scheduler-only + manual first run per env (simplest, no deploy-pipeline coupling).

### What landed in Commit A

**6 new tables** (migrations `2026_04_26_120000-120005`): `currencies`, `countries`, `country_currency` pivot, `payment_gateways`, `country_currency_gateway` triple-pivot, `currency_visit_fee_bounds`.

**4 new models** (HasUuid + SoftDeletes): `Currency`, `Country`, `PaymentGateway`, `CurrencyVisitFeeBound`. Relationships wired: Country→defaultCurrency belongsTo, Country↔Currency belongsToMany via pivot, Country→paymentGateways belongsToMany via triple-pivot.

**5 new seeders** (all idempotent via `updateOrCreate`):
- `CurrencySeeder` — XAF active (FCFA, 0 dec); XOF, NGN, USD, EUR seeded inactive
- `CountrySeeder` — 6 CEMAC active (CM, CF, TD, CG, GQ, GA) on XAF default, with phone prefixes; pivot links each to XAF as default
- `PaymentGatewaySeeder` — cinetpay active; flutterwave, paystack inactive placeholders
- `CountryCurrencyGatewaySeeder` — 6 rows: each CEMAC country routes XAF through CinetPay
- `CurrencyVisitFeeBoundSeeder` — XAF min 1000 / max 10000 / default 3000

**MaxMind plumbing**:
- `composer require geoip2/geoip2:^3.3` (1 new prod dep)
- `config/geoip.php` exposing account_id, license_key, edition_id, database_path, download_url
- `app/Console/Commands/UpdateGeoIpDatabase.php` (`php artisan geoip:update`):
  - License-key-as-query-param auth — **NOT Basic Auth**. The MaxMind permalink endpoint returns 401 for Basic Auth despite some older docs implying it works.
  - Streams via Guzzle `sink` to a per-run tmp dir, extracts via PharData, walks the dated subdir to find the `.mmdb`, atomically renames to final location
  - Cleanup uses recursive `scandir` (RecursiveDirectoryIterator can hold file handles on Windows that block rmdir)
  - SUCCESS/FAILURE exit codes for cron, logs build epoch + size to app log
- `routes/console.php` — `Schedule::command('geoip:update')->tuesdays()->at('03:00')->withoutOverlapping()` (MaxMind ships Tue/Fri; weekly satisfies the 30-day GeoLite2 EULA cadence requirement)
- `AppServiceProvider::assertGeoIpConfigured()` — boot guard mirroring `assertVerificationPepperConfigured()` from D4. Fails outside local/testing if `MAXMIND_LICENSE_KEY` is empty
- `.gitignore` — `/storage/app/private/geoip/`

**Latent bugs surfaced + fixed in same commit**:
- **`DatabaseSeeder` had `WithoutModelEvents`** — silently disabled `HasUuid::bootHasUuid()` (the `creating` event hook). Any `Model::updateOrCreate(...)` seeder call would fail with `null value in column "uuid" of relation X violates not-null constraint` once the UUID migration was active. Hidden because the dev DB had been seeded once *before* the UUID migration landed and was never refreshed since. Trait removed; commented out reason in code.
- **`PropertyTypeSeeder` and `AmenityCategorySeeder`** used raw `DB::table()->insert()` — same UUID failure path because raw inserts skip model events entirely. Refactored both to `Model::updateOrCreate(...)` (also gives idempotency).

**Tests**: 18 new across `tests/Feature/Seeders/{Currency,Country,PaymentGateway,CountryCurrencyGateway,CurrencyVisitFeeBound}SeederTest.php` and `tests/Feature/Console/UpdateGeoIpDatabaseTest.php`. The console test builds an in-memory `.tar.gz` fixture via `PharData` so we don't ship MaxMind data in the repo. Suite 315 → 333.

**Real end-to-end smoke**: `php artisan geoip:update` ran successfully against MaxMind with the dev license key — installed `GeoLite2-Country.mmdb` (~9.4 MB), tinker verified `8.8.8.8 → US` and `41.205.0.1 → CM`.

### Discoveries during implementation

- **MaxMind permalink endpoint auth quirk** (worth remembering): `https://download.maxmind.com/app/geoip_download` does NOT use HTTP Basic Auth despite older docs and several Stack Overflow answers implying otherwise. Use `?license_key=...` as a query parameter; account_id is only used by the `geoipupdate` Go binary for request tracking. Initial Basic Auth attempt returned HTTP 401.
- **License key propagation delay** — MaxMind sometimes takes a few minutes after key generation for the key to start working. First 401 vs subsequent 200 was likely a propagation/server caching effect, not Basic Auth alone.
- **Windows file-handle quirk** — `RecursiveDirectoryIterator` can hold file handles on Windows that prevent `rmdir` from succeeding inside the same process. `scandir` recursion sidesteps the issue.
- **`Schedule::TUESDAY` constant doesn't exist on `Illuminate\Support\Facades\Schedule`** — it's only on the Carbon-backed `PendingDispatch`. Use `->tuesdays()->at('03:00')` instead of `->weeklyOn(Schedule::TUESDAY, '03:00')`.
- **`Http::fake` + `sink` work together correctly** in tests — Guzzle's mock handler honours the sink option and writes the fake response body to the given path, so the command's atomic-extract-and-rename logic can be tested end-to-end with an in-memory tarball fixture.

### Files created/updated

**New files (16)**:
- `app/Models/{Country,Currency,PaymentGateway,CurrencyVisitFeeBound}.php`
- `app/Console/Commands/UpdateGeoIpDatabase.php`
- `config/geoip.php`
- 6 migrations
- 5 new seeders
- 6 test files

**Modified files (10)**:
- `app/Providers/AppServiceProvider.php`, `routes/console.php`
- `database/seeders/{DatabaseSeeder,AmenityCategorySeeder,PropertyTypeSeeder}.php`
- `.env.example`, `.gitignore`, `composer.json`, `composer.lock`, `plan/changelog/{devLog,prodLog}.md`

### Pre-deploy checklist (from prodLog)

1. Generate per-environment MaxMind license keys (`drim-home-test`, `drim-home-prod`); set `MAXMIND_ACCOUNT_ID` + `MAXMIND_LICENSE_KEY`.
2. Run `php artisan migrate` then `php artisan db:seed --class=DatabaseSeeder` (idempotent).
3. Run `php artisan geoip:update` once manually after first deploy in each env.
4. Verify `php artisan schedule:list` shows `geoip:update`.

### Pre-launch action items (still parallel to coding work)
- Lawyer Phase A scoping consultation (before D3)
- CinetPay informational outreach (before D3)
- Test/prod MaxMind license keys (will generate when those envs come online)
- Lawyer Phase B deep review (pre-launch)

### Next session entry point

**Phase 5.5 Commit B** — wallet refactor + `market_activities` currency/country/visit_fee + `profiles` country_id. Per the approved plan file (`C:\Users\jtuku\.claude\plans\where-did-we-end-idempotent-pony.md`), the rollout for Commit B is:

1. Migration: `add_currency_id_to_wallets` (nullable FK, no row backfill — dev DB refresh covers it)
2. Migration: `migrate_wallets_to_per_currency_unique` (drop unique on `user_id`, add unique `[user_id, currency_id]`, NOT NULL on currency_id, drop string `currency` column)
3. Migration: `add_currency_country_visit_fee_to_market_activities` (3 NOT NULL FKs/columns, no backfill)
4. Migration: `add_country_id_to_profiles` (NOT NULL FK, no backfill)
5. Service refactors:
   - `WalletService::getOrCreateWallet(User, Currency): Wallet`
   - `User::wallets()` → HasMany; new `User::defaultWallet()` HasOne scoped via profile.country.default_currency_id
   - `App\Services\Payment\PaymentGatewayResolver::resolve(Country, Currency): PaymentGateway` (new) + `App\Exceptions\Payment\NoGatewayConfiguredException`
   - `PaymentService` — replace hardcoded CinetPay with resolver call
   - `EscrowService` — operate on listing currency (not implicit XAF)
6. Request validation:
   - `BookVisitRequest` — visit_fee matches listing's; verify within bounds at booking time
   - `StoreMarketActivityRequest` + `UpdateMarketActivityRequest` — `visit_fee` (between currency_visit_fee_bounds.min/max), `currency_id` (must exist + active; defaults to listing country's default currency)
7. Resource changes — `WalletResource`, `MarketActivityResource`, `VisitResource` expose `currency` as object `{iso_code, symbol, decimal_places}` instead of string
8. Factory updates — `WalletFactory`, `MarketActivityFactory` get `currency_id`, `country_id`, `visit_fee` states
9. Config cleanup — remove `fee` and `currency` keys from `config/visits.php`; update any `config('visits.fee')` references in services + tests
10. Tests — `Wallet/PerCurrencyWalletTest`, `Payment/PaymentGatewayResolverTest`, `Visit/VisitFeeBoundsTest`, `MarketActivity/CurrencyContextTest`; update existing wallet/escrow/visit/listing tests
11. Run `php artisan migrate:fresh --seed` to repopulate dev DB with new schema
12. Pint + full suite green; commit; update changelogs + memory; pause.

After Commit B: **Commit C** — `composer require giggsey/libphonenumber-for-php`, `CountryInferenceService` (phone-first via libphonenumber, IP fallback via local `.mmdb`), Reader singleton binding in `AppServiceProvider::register()`, `RegisterRequest` country override + auto-inference + `requires_country_confirmation` flag, 3-tier listing geo-fence (auth user / guest / admin), `BookVisitRequest` cross-country reject (`LISTING_OUT_OF_REGION`), tests, devLog/prodLog/memory consolidation.

### Reminder
- Local dev MaxMind license key is in local `.env` only (gitignored).
- Test/prod license keys still need to be generated when those environments come online (per memory `project_deployment_environments.md`).
- All Commit A discoveries above are worth keeping handy when adapting the geoip command for production deploy (the auth-quirk + Windows file-handle issues are easy to retrigger).

## 2026-04-27 — Phase 5.5 Commit B done (`8ea506d`)

**What shipped**: wallet refactor + market_activities currency/country/visit_fee + profiles country_id. Threads currency + country context through the wallet, payment, visit, and listing domains. After this commit every fee and balance carries explicit currency context — no more hardcoded `'XAF'` literals or global `config('visits.fee')` reads. D2 (agent-set per-listing visit fee with platform-enforced bounds) is now fully live (reference data + domain wiring).

### Three decisions made this session (worth carrying forward)

1. **Wallet auto-creation at signup is dropped (lazy-only)** — `WalletService::getOrCreateWallet(User, Currency)` is the single entry point. `AuthService::register` and `SocialAuthService::createUserFromSocial` no longer create wallets. PaymentService creates the wallet on first top-up; VisitService creates it on first booking. **Why**: cleanest decoupling, auth no longer needs to know about currency context, and post-Commit-C the country itself is inferred lazily.

2. **Visit fee is server-only at booking (Option A)** — renter does NOT submit `visit_fee` in the booking POST. Server reads `market_activity.visit_fee`, copies it onto the new Visit, holds escrow. **Why**: matches existing API patterns (renter never echoes prices), smaller diff, and the mid-edit fee race (agent bumping the fee while renter is on the booking page) is rare and recoverable via the dispute flow (Phase 9). Frontend can mitigate by re-fetching the listing on click before submitting.

3. **Dual payment path (book + pay via CinetPay UX) deferred to a new Phase 5.6 mini-phase** — inserted between Commit C and D3. **Why**: the unified UX needs careful design (`awaiting_payment` Visit state, atomic top-up-then-debit via webhook, idempotency under double-fire webhooks, abandoned-payment cleanup, frontend redirect coordination). It's its own focused commit. Today renters with empty wallets can already top up via `POST /wallet/top-up` then book — capability exists, only the unified UX is missing.

### What landed

**Schema (6 reversible migrations)**:
- `2026_04_27_100000_add_currency_id_to_wallets` — nullable FK + defensive XAF backfill
- `2026_04_27_100001_migrate_wallets_to_per_currency_unique` — drop unique on `user_id`, add unique `[user_id, currency_id]`, set `currency_id` NOT NULL, drop string `currency`
- `2026_04_27_100002_add_country_currency_visit_fee_to_market_activities` — three new columns NOT NULL with backfill, drop string `currency`
- `2026_04_27_100003_add_country_id_to_profiles` — `country_id` FK NOT NULL with backfill to CM
- `2026_04_27_100004_add_currency_id_to_payment_transactions` — same pattern (consistency: every monetary row carries `currency_id`)
- `2026_04_27_100005_add_currency_id_to_visits` — same pattern

NOT NULL flips use raw `DB::statement('ALTER TABLE ... ALTER COLUMN ... SET NOT NULL')` so no `doctrine/dbal` dependency. Each migration has a clean `down()` that reverses both the column drops and the constraint changes.

**Domain models**:
- `User::wallet(): HasOne` → `User::wallets(): HasMany`; new `User::defaultWallet(): ?Wallet` returns the wallet matching `profile.country.default_currency_id`
- `Wallet`: `currency` string → `currency_id` FK; new `currency()` BelongsTo
- `MarketActivity`: new `currency_id`, `country_id`, `visit_fee` columns; new `currency()`, `country()` relationships; `visit_fee` cast to `decimal:2`
- `Profile`: new `country_id` FK + `country()` relationship
- `Visit`, `PaymentTransaction`: same `currency` string → `currency_id` FK + `currency()` relationship pattern

**Services**:
- New `App\Services\Payment\PaymentGatewayResolver::resolve(Country, Currency): PaymentGateway` — queries `country_currency_gateway` pivot, prefers `is_default = true`, throws `NoGatewayConfiguredException` (422 `NO_GATEWAY_CONFIGURED`) on miss or inactive gateway
- New `App\Exceptions\Payment\NoGatewayConfiguredException` — mirrors `EmailAlreadyExistsException` render() pattern
- `WalletService::getOrCreateWallet(User, Currency)` — currency now mandatory, idempotent on `[user_id, currency_id]`
- `PaymentService::initializeTopUp(User, Currency, array)` — currency now explicit; resolves gateway via the new resolver; dispatches on resolved gateway code (`match` on `$gateway->code`); `customer_country` now derived from `$user->profile->country->iso_code` instead of hardcoded `'CM'`. CinetPay-specific implementation extracted to private `initializeCinetPayTopUp`.
- `VisitService::book` — drops `config('visits.fee')` and `config('visits.currency')` reads; copies `visit_fee` and `currency_id` from `$marketActivity` onto the new Visit
- `EscrowService` — agent and renter wallet auto-creation now passes the visit's currency (`getOrCreateWallet($user, $visit->currency)`)
- `AuthService::register` — accepts `country_iso_code`; threads through to profile creation; dropped wallet pre-creation; new private `resolveCountry($isoCode)` helper defaults to CM until Commit C wires phone/IP inference
- `SocialAuthService::createUserFromSocial` — dropped wallet pre-creation; new `defaultCountry()` helper

**Validation**:
- New `App\Rules\WithinVisitFeeBounds` — checks fee against `currency_visit_fee_bounds.min_fee/max_fee`; fails with literal string `VISIT_FEE_OUT_OF_BOUNDS` so frontend can branch on a code rather than parse a message
- `RegisterRequest` — adds optional `country_iso_code` (size:2, must be active in `countries` table)
- `StoreMarketActivityRequest` — adds **required** `currency_iso_code`, `country_iso_code`, `visit_fee`; auto-fills missing ISO codes from agent's profile country in `prepareForValidation`; new `resolved()` method swaps ISO codes for FK ids before passing to the service
- `UpdateMarketActivityRequest` — `sometimes` variants with the same `resolved()` indirection

**Resources** (breaking — pre-launch frontend coordination needed):
- New `App\Http\Resources\V1\CurrencyResource` — `{ iso_code, symbol, decimal_places }`
- `WalletResource`, `MarketActivityResource`, `VisitResource`, `PaymentTransactionResource` — `currency` is now a `CurrencyResource` object (was a string)
- `MarketActivityResource` — adds `country: { iso_code, name }` and `visit_fee`
- `UserResource` — `wallet` block removed (no longer auto-loaded; clients fetch via `/wallet/balance`); `profile` block exposes `country` when loaded
- `WalletController::resolveCurrency(User)` — private helper reads through `profile.country.defaultCurrency`; all 4 endpoints (`balance`, `transactions`, `topUp`, `withdraw`) now operate on the user's default-currency wallet
- `ListingService::mapPins` — joins `currencies` to expose `iso_code as currency` (the column it was selecting was dropped)

**Test infrastructure**:
- `tests/Pest.php` — global `pest()->beforeEach(...)` seeds reference tables (currencies, countries, gateways, pivots, fee bounds) for every Feature test that opts into `RefreshDatabase`. All seeders are idempotent (`updateOrCreate`) so this is safe to run on every test.
- `UserFactory::configure()` — auto-creates a `Profile` (with default CM country) after every user creation, so existing tests that don't explicitly create a profile keep working unchanged. New `inCountry(Country)` state for cross-country test scenarios.
- `WalletFactory` / `MarketActivityFactory` / `ProfileFactory` / `VisitFactory` / `PaymentTransactionFactory` — all updated to resolve `currency_id` / `country_id` from seeded reference data; new `forCurrency(Currency)`, `inCountry(Country)`, `withVisitFee(float)` states

**Tests**:
- 17 new tests across 4 files: `Wallet/PerCurrencyWalletTest` (5), `Payment/PaymentGatewayResolverTest` (4), `Visit/VisitFeeBoundsTest` (4), `MarketActivity/CurrencyContextTest` (4)
- Existing tests updated: `Wallet/WalletTest`, `Models/WalletTest`, `Models/UserTest`, `Visit/VisitTest`, `Factories/UserFactoryTest`, `Listing/ListingTest`
- Suite: 333 → 350 tests, 821 → 878 assertions, all green. Pint clean.

### Implementation notes worth keeping

- **Postgres NOT NULL flips need raw SQL**, not Laravel's `change()`, to avoid pulling in `doctrine/dbal`. Pattern: add column nullable → backfill via `DB::statement('UPDATE ...')` → `DB::statement('ALTER TABLE ... ALTER COLUMN ... SET NOT NULL')`. Same in `down()` to reverse cleanly.
- **`firstOrCreate` is the correct primitive for lazy wallet creation** — race-safe under Postgres' default isolation; the unique constraint on `[user_id, currency_id]` does the heavy lifting.
- **`prepareForValidation` is the cleanest place to thread profile defaults** into FormRequest validation. Keeps controllers free of conditional logic and makes the API ergonomic in the single-currency launch.
- **ISO codes in requests, FK ids internally**. Clients never see internal ids; the request `resolved()` helper does the lookup once after validation passes. Mirrors the project's UUID-vs-id pattern.
- **Tests/Pest.php auto-seeding via class_uses_recursive(static::class)** — the only safe way to scope a global `beforeEach` to RefreshDatabase users without disrupting unit/architecture tests.

### New error codes

- `VISIT_FEE_OUT_OF_BOUNDS` — 422, on listing create/update when fee is outside `currency_visit_fee_bounds`
- `NO_GATEWAY_CONFIGURED` — 422, on top-up when no active gateway is configured for the user's `(country, currency)` tuple

### Frontend coordination needed (pre-launch)

- Currency object shape on every resource (was a string)
- Listing create form needs `visit_fee` field + `VISIT_FEE_OUT_OF_BOUNDS` error handling
- Drop `user.wallet` from auth/me response — fetch via `/wallet/balance`
- Register form may add optional country picker (until Commit C inference lands)

### Updated implementation sequence (locked 2026-04-27)

| Order | Mini-phase | Status |
|-------|-----------|--------|
| 1 | Auth hardening (D4 + D1 + D5) | DONE `c5f4638` |
| 2a | Phase 5.5 Commit A (reference data + MaxMind) | DONE `353ee72` |
| 2b | **Phase 5.5 Commit B (wallet refactor + currency wiring)** | DONE `8ea506d` ← THIS COMMIT |
| 2c | **Phase 5.5 Commit C (geo + register flow)** | NEXT |
| 2d | **Phase 5.6 (NEW) — Booking via gateway** | TODO |
| 3 | D3 (rescoped agent payout + renter refund) | TODO |
| 4 | Phase 9 (Disputes + Reports) | TODO |
| 5 | Phase 10 (Notifications) | TODO |
| 6 | Phase 11 (Subscriptions + Feature Gating) | TODO |
| 7 | Phase 12 (Admin Dashboard) | TODO |

### Next session entry point — Phase 5.5 Commit C

**Goal**: country inference + register-flow integration + listing geo-fence.

**Authoritative plan**: section "Commit C" in `C:\Users\jtuku\.claude\plans\where-did-we-end-idempotent-pony.md`. Adjusted for what already shipped in Commit B:

1. `composer require giggsey/libphonenumber-for-php`
2. New service: `App\Services\Geo\CountryInferenceService`
   - `inferFromPhone(string $phoneE164): ?Country` — uses `libphonenumber\PhoneNumberUtil::getRegionCodeForNumber()` → ISO2 → `Country`
   - `inferFromIp(string $ip): ?Country` — uses `GeoIp2\Database\Reader` against the local `.mmdb`
   - `infer(string $phoneE164, ?string $ip): ?Country` — phone-first, IP fallback, null if both fail
3. `AppServiceProvider::register()` — bind `GeoIp2\Database\Reader` as a singleton (lazily opens the `.mmdb` once per request); throw clear exception if DB file is missing in non-testing environments
4. `RegisterRequest` — already accepts `country_iso_code` from Commit B; Commit C adds inference: if absent, controller calls `CountryInferenceService::infer($phone, $request->ip())`. If inference returns null OR returns an inactive country, response includes `requires_country_confirmation: true` + a candidate list of CEMAC countries. **Drop the temporary CM fallback in `AuthService::resolveCountry`** — replace with the inference path.
5. Listing geo-fence — 3-tier visibility on `MarketActivityController::index/search`:
   - **Authenticated non-admin user**: `WHERE country_id = auth()->user()->profile->country_id`
   - **Unauthenticated guest**: `WHERE country_id IN (SELECT id FROM countries WHERE is_active = true)`
   - **Admin**: bypasses via a `BypassGeoFence` ability
6. `BookVisitRequest` — reject cross-country bookings with `LISTING_OUT_OF_REGION` error code
7. Tests:
   - `Geo/CountryInferenceServiceTest.php` — phone-only path (mock libphonenumber), IP-only path (Mockery on Reader), both-fail, both-agree. **Do not download the real MaxMind DB in CI** — register a stubbed Reader binding in `tests/TestCase.php` or via a Pest helper.
   - `Auth/RegisterCountryInferenceTest.php` — `+237` phone → CM resolved; no phone + `8.8.8.8` IP → US (inactive, triggers confirmation flow); explicit override wins over inference
   - `MarketActivity/GeoFenceTest.php` — agent in CM creates listing; renter in CG cannot see/book it; admin sees both; guest sees both (any active country)
8. Memory + changelog consolidation — devLog/prodLog entries for Commit C; memory updates for Phase 5.5 fully complete
9. Pint + full suite green; commit; pause

**Packages still pending**: `giggsey/libphonenumber-for-php` (Commit C only).

**MaxMind**: dev license key already in local `.env` (Commit A). Test/prod keys deferred until those envs come online.

### Pre-launch action items (still parallel to coding)
- Lawyer Phase A scoping consultation (before D3)
- CinetPay informational outreach (before D3)
- Test/prod MaxMind license keys (when those envs come online)
- Lawyer Phase B deep review (pre-launch)
- Frontend updates for the breaking resource shape changes from Commit B

---

## [2026-05-14] Phase 5.5 Commit C — Country inference + listing geo-fence + register flow IMPLEMENTED

### Outcome

Single commit closes Phase 5.5. Test suite 350 → 371 (878 → 926 assertions), all green. No regressions.

### Design decisions confirmed this session
1. **Geo-fence on `index` + `map` only** — `show` (single fetch by UUID) stays unfenced so cross-country share links work. UUIDs are unguessable so there's no info-leak risk.
2. **Cross-country booking reject in `VisitService::book`** as a `RuntimeException`, matching existing rejection patterns (own-listing, inactive, duplicate). Domain rule belongs in the service, not the FormRequest.
3. **`requires_country_confirmation` fires only for `source === 'ip'`** — phone-derived answers are high-confidence; the silent CM-default fallback shouldn't trigger a confirmation UI.

### What landed

**Country inference**
- New package `giggsey/libphonenumber-for-php:^9.0`.
- New `App\Services\Country\CountryInferenceService` with public `infer(?explicitIso, ?phone, ?phoneCode, ?ip): CountryInferenceResult`. Resolution order: explicit ISO → phone (via libphonenumber → `getRegionCodeForNumber()` → Country lookup) → IP (via MaxMind `Reader::country()` → ISO → Country lookup) → CM default.
- New readonly DTO `App\Services\Country\CountryInferenceResult { Country country; string source; requiresConfirmation(): bool }`.
- `AppServiceProvider::register` now binds `GeoIp2\Database\Reader` as a singleton; factory throws if the `.mmdb` file doesn't exist, and the inference service catches and falls through. So a fresh deploy without `php artisan geoip:update` still allows registration via phone or default.
- `normalizePhone` rejects any phone with zero digit characters — libphonenumber would otherwise interpret `+237not-a-phone` as a bare country code with empty NSN and hand back CM.

**Register flow**
- `AuthService::__construct(CountryInferenceService)` (dropped private `resolveCountry`). `register()` now takes a third arg `?string $ip` and returns a third key `requires_country_confirmation` in the result array.
- `AuthController::register` passes `$request->ip()` and surfaces the flag as a top-level field in the 201 JSON response.
- `RegisterRequest` comment refreshed; rule unchanged (still optional, still must be `is_active=true`).

**Listing geo-fence (3-tier)**
- `ListingController` gained a `CountryInferenceService` dep and a private `resolveGeoFenceCountryId(Request): ?int`. Uses `Auth::guard('sanctum')->user()` because the public listing routes don't run auth middleware so `$request->user()` is always null.
- Tier 1 (admin): returns null → no fence
- Tier 2 (auth non-admin): returns `profile.country_id`
- Tier 3 (guest): returns `CountryInferenceService::inferFromIp($request->ip())?->id` (null if IP can't resolve → no fence)
- `ListingService::search` and `mapPins` both gained `?int $countryId = null` second param — non-null adds a `where('country_id', ...)` filter.

**Cross-country booking reject**
- `VisitService::book` loads `$renter->profile` after the duplicate check; throws `RuntimeException('You cannot book a visit for a listing in a different country.')` if `profile->country_id !== $listing->country_id`. Skipped if either side is null (defensive).

**Tests (+17)**
- `tests/Feature/Country/CountryInferenceServiceTest.php` — 11 cases covering all 4 signals and their priority order
- AuthTest — 4 new register inference cases (default/phone/IP/explicit override)
- ListingTest — 5 new geo-fence cases (auth non-admin / admin bypass / guest IP / guest unresolvable / show unaffected)
- VisitTest — 1 new cross-country reject case
- All use anonymous-class `Reader` doubles bound via `app()->instance(Reader::class, ...)` so the suite needs no `.mmdb`

### What's next

Phase 5.5 is fully closed. Next mini-phase is **Phase 5.6 — Booking via gateway**: `awaiting_payment` Visit state, top-up-then-debit atomically via CinetPay webhook, `BookVisitRequest.payment_method` enum (`wallet`/`cinetpay`), abandoned-payment cleanup job. Design notes already captured in `project_next_implementation_sequence.md`.

### Files touched

New: `app/Services/Country/CountryInferenceService.php`, `app/Services/Country/CountryInferenceResult.php`, `tests/Feature/Country/CountryInferenceServiceTest.php`

Modified: `app/Providers/AppServiceProvider.php`, `app/Services/Auth/AuthService.php`, `app/Http/Controllers/Api/V1/Auth/AuthController.php`, `app/Http/Requests/Auth/RegisterRequest.php`, `app/Services/Listing/ListingService.php`, `app/Http/Controllers/Api/V1/Listing/ListingController.php`, `app/Services/Visit/VisitService.php`, `tests/Feature/Auth/AuthTest.php`, `tests/Feature/Listing/ListingTest.php`, `tests/Feature/Visit/VisitTest.php`, `composer.json`, `composer.lock`, `plan/changelog/devLog.md`, `plan/changelog/prodLog.md`

---

## [2026-05-14] Phase 5.6 — Booking via gateway IMPLEMENTED

### Outcome

Single commit closes Phase 5.6. Test suite 371 → 378 (926 → 956 assertions), all green.

### Design decisions confirmed this session
1. **`payment_method` enum is `wallet` / `gateway`** (abstract). PaymentGatewayResolver picks the actual gateway per country at request time. Frontend doesn't need to know "CinetPay" specifically.
2. **Default `payment_method = wallet`** when omitted. Existing clients keep working unchanged; opting in to the gateway path is explicit.
3. **30-minute payment timeout** via `VISIT_PAYMENT_TIMEOUT_MINUTES`. Tracks CinetPay's checkout session lifetime.
4. **Booking response is always `{data: {visit, payment?}}`**. Same shape for both paths; `payment` is null on wallet, `{url, transaction_uuid, expires_at}` on gateway. Breaking from the old `{data: <visit>}` shape but pre-launch — no compat shim.

### What landed

**Schema (1 migration, additive + reversible)**
- `payment_transactions.purpose` (string(32) NOT NULL default `'topup'`) — distinguishes plain top-ups from booking-funding payments.
- `payment_transactions.visit_id` (nullable FK to `visits.id`, restrictOnDelete) — set on `purpose=visit_booking` rows so the webhook can find the awaiting Visit.

**Domain layer**
- `VisitStatus::AWAITING_PAYMENT` — new lifecycle case before `PENDING`.
- `App\Enums\BookingPaymentMethod` — new enum (`wallet`/`gateway`).
- `PaymentTransaction` model — `PURPOSE_TOPUP`/`PURPOSE_VISIT_BOOKING` class constants + `visit()` BelongsTo.

**Service layer**
- New `App\Services\Visit\BookingPaymentService` with three responsibilities:
  - `book(User, array)` — preconditions + branch by method; returns `{visit, payment?}`
  - `settle(PaymentTransaction)` — called inside `PaymentService::handleWebhook`'s DB transaction; debits the freshly-credited amount into escrow and flips Visit to PENDING/PAID; idempotent on visit-status re-check inside lock
  - `cancelAbandoned(Visit)` — flips AWAITING_PAYMENT visit to CANCELLED, marks PaymentTransaction CANCELLED; used by both the cleanup command and `VisitService::cancel`
- `VisitService::book` removed — now lifecycle-only (cancel/confirm/dispute/list). `cancel` gained an early branch for AWAITING_PAYMENT that delegates to `cancelAbandoned`.
- `PaymentService` gained `initializeVisitBookingPayment(User, Visit, ?returnUrl)` and a private `dispatchCinetPayPayment` helper shared with `initializeCinetPayTopUp`. `handleWebhook` now routes to `BookingPaymentService::settle` when `purpose=visit_booking`. Constructor injects `Container` to lazy-resolve BookingPaymentService and break the dependency cycle.

**HTTP layer**
- `BookVisitRequest` adds optional `payment_method` (enum) + `return_url` (URL).
- `VisitController::store` returns the new `{data: {visit, payment}}` envelope.

**Console / scheduler**
- New `visits:cancel-abandoned-payments` artisan command — cancels visits in AWAITING_PAYMENT past `config('visits.payment_timeout_minutes')` (default 30).
- Scheduled every 5 min in `routes/console.php` with `withoutOverlapping`.

**Tests (+7 new)**
- `tests/Feature/Visit/VisitTest.php` regression for new envelope + 7 new cases covering: gateway booking returns awaiting_payment + payment block; settle flips visit and consumes credited wallet to escrow; settle idempotent on re-fired webhook; settle no-ops when visit already cancelled; cancel AWAITING_PAYMENT visit no-refunds; cleanup command triages stale/fresh/non-awaiting; invalid payment_method rejected.

### Edge cases handled
- **Late webhook after cleanup** — `settle` no-ops when visit isn't AWAITING_PAYMENT. The wallet credit stands; renter ends up with topped-up balance, refundable via Posture-1 closed-loop refund (D3, next).
- **Re-fired webhook** — covered by both PaymentService's existing payment-tx-status idempotency AND BookingPaymentService::settle's status re-check inside the visit lock.
- **Concurrent cleanup vs. webhook** — both lockForUpdate the Visit. Whichever wins flips status; loser sees the new status and no-ops.
- **Booking attempt while AWAITING_PAYMENT exists for same renter+listing** — `assertBookable` rejects (AWAITING_PAYMENT is not in the "considered finished" list, so it counts as an active visit).

### What's next

D3 (rescoped per Posture 1) — Agent earnings payout + renter refund-to-original-method. Drops the generic withdrawal path entirely. Builds `agent_earnings` ledger, `AgentPayoutService` (CinetPay disbursement, polling, refund-on-failure), `RefundService` (renter unused balance back to gateway). Will also unblock the late-webhook UX issue from Phase 5.6 by giving renters a "request refund" path.

### Files touched

**New:**
- `app/Services/Visit/BookingPaymentService.php`
- `app/Enums/BookingPaymentMethod.php`
- `app/Console/Commands/CancelAbandonedBookingPayments.php`
- `database/migrations/2026_05_14_155520_add_purpose_and_visit_id_to_payment_transactions.php`

**Modified:**
- `app/Enums/VisitStatus.php`, `app/Models/PaymentTransaction.php`, `app/Services/Wallet/PaymentService.php`, `app/Services/Visit/VisitService.php`, `app/Http/Controllers/Api/V1/Visit/VisitController.php`, `app/Http/Requests/Visit/BookVisitRequest.php`, `config/visits.php`, `routes/console.php`, `tests/Feature/Visit/VisitTest.php`, `plan/changelog/devLog.md`, `plan/changelog/prodLog.md`

---

## [2026-05-15] Strategic pivot — Pure SaaS architecture (supersedes Posture 1)

### Why this happened

User consulted attorneys about the Cameroonian regulatory environment and concluded that even technically-compliant practices leave attack surface for bad-faith actors at COBAC, tax authority, judiciary, or competitors. Posture 1 (closed-loop wallet, ratified 2026-04-25 in `plan/regulatory_decisions.md`) was sound for *good-faith* regulators — it doesn't protect against *bad-faith* corruption.

The risk reframing: from "are we compliant?" to "can a corrupt actor weaponize anything we do?" The clean answer is to make the platform structurally incapable of being framed as a financial intermediary — never touch transactional money at all.

### What was decided

**1. Alternative A ratified — Pure SaaS architecture.** The platform never holds, transmits, or routes other parties' money. Revenue comes only from money paid TO US for OUR own software (subscriptions, featured listings, B2B data, verification badges). Visit fees move off-platform — renters and agents arrange them directly via mobile money / cash. Wallet, escrow, and visit-fee processing are dismantled.

**2. Anti-scam shifts from financial deterrent to reputational deterrent.** Hard KYC gate before booking + visible renter trust signals on the agent's view + concurrent-booking throttle + (Phase 9) no-show penalty mechanic. Replaces escrow's protection of agents against fake-refund scams. Pre-payment via mobile money is left to chat — platform doesn't formalize it (would recreate the "platform touches money" optics we're escaping).

**3. D3 cancelled.** No wallet to refund and no escrow accrual to pay out. The whole D3 mini-phase becomes obsolete.

**4. Phase 14 inserted as next mini-phase.** Financial Restructure: dismantle wallet/escrow/visit-fee processing; repurpose CinetPay integration for direct subscription charges only; add the three agent-protection mitigations.

**5. Phase 11 moved to second-next.** Subscriptions + Feature Gating + Trial System are now the launch revenue floor, not a Phase 11 add-on. Build them immediately after Phase 14 so the rails are exercised before any user pays.

**6. Trial-grant system designed (Phase 11 work).** Four mechanisms, all admin-toggleable from day one:
- **Launch calendar promo** — anyone signing up before date X gets Premium until date X
- **Per-user signup trial** — every new user gets N days from signup
- **Action-earned days** — verify ID / complete profile / leave 5 reviews → +N days each (powers the data-bootstrapping flywheel; KYC compliance becomes an unlock not a tax)
- **Referral grants** — invite a friend, both get +N days (free virality)

Plus manual grants via `php artisan grants:issue {user} {plan} {days}` for support tooling until Phase 12 admin UI lands.

**7. Soft paywall, never hard cutoff.** When a grant or paid subscription expires, 7-day grace period where the feature still works but the upgrade banner shows. Free tier remains generous (browse, contact, book, search) — losing the trial only loses the *intelligence layer* (heatmaps, neighborhood scores, AI alerts).

### What this obsoletes

- **D3** (agent earnings payout + renter refund-to-source) — cancelled outright.
- **`WalletController` and the entire `app/Services/Wallet/` directory** — being deleted in Phase 14.
- **`EscrowService`, `BookingPaymentService`, `EscrowStatus`, `BookingPaymentMethod`** — being deleted.
- **`wallets`, `wallet_transactions`, `currency_visit_fee_bounds` tables** — being dropped.
- **`WithinVisitFeeBounds` validation rule** — being dropped (visit_fee becomes informational).
- **CinetPay wallet-as-a-service partnership outreach** — no longer needed.
- **"Balance / Solde" user-facing terminology migration** — there is no balance anymore.
- **Lawyer Phase A scoping consultation** — still useful but narrower scope (ToS, KYC, data protection — no longer needs to validate fund-handling framing).

### What stays valuable

- **Identity verification (Phase 13)** — load-bearing now; gates booking.
- **Trust scores (Phase 8)** — load-bearing now; exposed to agents at confirmation time.
- **PaymentGatewayResolver, CinetPay HTTP client, signature verification** — repurposed for direct subscription charges.
- **Country/currency reference data (Phase 5.5 Commit A)** — needed for localized subscription pricing.
- **Visit scheduling / confirmation / dispute lifecycle** — keeps existing business logic minus the money parts.

### What agents experience

- They keep 100% of visit fees forever (previous plan implied a future 10-15% platform commission on escrow).
- Visit fees hit their mobile money instantly (no wait for escrow release / payout request).
- They lose the escrow safety net against fake-refund scams (good — that scam category is now structurally impossible) but gain exposure to no-show renters.
- The big-money flow (rent commissions on closed deals — ~100k XAF per deal) was always off-platform and is unaffected.
- During launch, free Premium trial means professional tools (CRM, analytics, featured placement, leads) at zero cost.
- Earning trial extensions through verifying ID, completing profile, leaving reviews, and referrals turns onboarding into a positive-feedback loop.

### New phase order

1. ✅ **Phase 14 — Financial Restructure** — DONE 2026-05-15 (see Phase 14 wrap entry below)
2. **Phase 11 — Subscriptions + Feature Gating + Trial System** ← NEXT
3. **Phase 9 — Disputes + Reports** (reframed as pure reputation events)
4. **Phase 10 — Notifications**
5. **Phase 12 — Admin Dashboard** (includes trial-grant config UI)

Plan file (Phase 14 + Phase 11 detail): `C:\Users\jtuku\.claude\plans\i-have-thought-it-snoopy-marshmallow.md`.

---

## [2026-05-15] Phase 14 wrap — financial-stack out, agent-protection mitigations in

Phase 14 shipped in 7 commits over a single working session. The platform now provably touches no transactional money: every wallet/escrow code path, every supporting model/enum/resource/factory/test, and every schema table is gone. Agent protection is reputation-based: KYC at booking, trust signals on the agent's view, and a per-renter throttle on concurrent pending visits.

### Commit chain

| # | Commit | What |
|---|---|---|
| 1 | `534c125` | Strategic pivot preface (docs + memory only) |
| 2 | `83efc3b` + `c74fbce` | Dismantle financial stack — deletions + reference updates landed as a pair because the modifications missed initial staging; net effect is one atomic green-suite change |
| 3 | `f62906d` | Drop wallet/escrow schema — 5 reversible migrations + orphaned fee-bounds model/rule/seeder removed |
| 4 | `77e5151` | KYC gate on `POST /api/v1/visits` (verified.id middleware + `IDENTITY_VERIFICATION_REQUIRED` code) |
| 5 | `1bd4608` | Renter trust signals on `VisitResource` (agent view only) |
| 6 | `6ec6ff8` | Concurrent-booking throttle (`VISIT_MAX_CONCURRENT_PENDING`, default 3, returns `429 TOO_MANY_PENDING_VISITS`) |

### Test suite delta

Pre-Phase-14: 378 tests / 956 assertions
Post-Phase-14: 327 tests / 806 assertions
Net: -51 tests (wallet/escrow/fee-bounds removed), +12 tests (agent-protection scenarios).

### What's structurally gone

- **Code**: `app/Services/Wallet/` (whole directory), `EscrowService`, `BookingPaymentService`, `Wallet`/`WalletTransaction`/`PaymentTransaction` models, `CurrencyVisitFeeBound` model + `WithinVisitFeeBounds` rule, `WalletController`, `PaymentWebhookController`, `Wallet*` request/resource classes, 5 enums (`WalletTransactionType`, `EscrowStatus`, `BookingPaymentMethod`, `PaymentMethod`, `PaymentStatus`), 2 commands (`CancelAbandonedBookingPayments`, `ProcessEscrowDeadlines`), `VisitStatus::AWAITING_PAYMENT` case.
- **Schema**: `wallets`, `wallet_transactions`, `payment_transactions`, `currency_visit_fee_bounds` tables; `visits.escrow_status`, `escrow_deadline_at`, `currency_id` columns.
- **Routes**: `/api/v1/wallet/*` (4 endpoints), `/api/v1/payments/webhook`.
- **Scheduled jobs**: `escrow:process-deadlines`, `visits:cancel-abandoned-payments`.
- **Env vars**: `VISIT_ESCROW_DEADLINE_HOURS`, `VISIT_PAYMENT_TIMEOUT_MINUTES`.

### What's structurally new

- **Middleware enrichment**: `EnsureIdVerified` now adds `code: IDENTITY_VERIFICATION_REQUIRED` to its 403 body. Other consumers (`POST /api/v1/reviews`) inherit the new field automatically.
- **Trust signals contract**: `VisitResource.renter` for agent view includes `trust_score` (decimal:2 string), `completed_visits_count` (int), `no_show_count` (int, hard-zero until Phase 9), `identity_verified` (bool). Renter view never sees these keys.
- **Factory helper**: `User::factory()->identityVerified()` attaches an APPROVED `IdentityVerification` record.
- **Env var**: `VISIT_MAX_CONCURRENT_PENDING` (default 3).
- **Error code**: `TOO_MANY_PENDING_VISITS` returned with HTTP 429.

### What's deferred to later phases

- **No-show penalty mechanic** — Phase 9. The `no_show_count` field is already published on `VisitResource`; Phase 9 just needs to make the underlying count real (TBD: column on `users` vs derived from `visits.status = EXPIRED` with a flag).
- **Phase 11 PaymentService rebuild** — the original `app/Services/Wallet/PaymentService.php` was deleted rather than slimmed. Phase 11 will rebuild a subscription-shaped `app/Services/Payment/PaymentService.php` from the git-history shape. CinetPay HTTP integration is small enough to rebuild cleanly without dragging in the wallet/booking-payment cruft.
- **`payment_transactions` schema** — Phase 11 will create a fresh table with subscription-friendly columns (`purpose: subscription_charge`, no `wallet_id`, etc.).

### Pre-Phase-11 reminders (for next session)

- The detailed Phase 11 plan lives at `C:\Users\jtuku\.claude\plans\i-have-thought-it-snoopy-marshmallow.md`.
- Reuse: `PaymentGatewayResolver`, `CountryInferenceService`, `HasUuid` trait, existing role + identity-verification flows.
- New files expected: `Plan`, `Feature`, `UserSubscription`, `PromotionalCampaign`, `UserGrant` models; `FeatureGateService`, `GrantService`, `SubscriptionService`; `SubscriptionController`; grant-issuing listeners on `IdentityVerified`/`ProfileCompleted`/`ReviewSubmitted` events; `grants:issue` and `subscriptions:check-expiring` commands; seeders for plans + the launch promo campaign.
- Schema additions: `plans`, `features`, `plan_feature`, `user_subscriptions`, `promotional_campaigns`, `user_grants` tables; `referral_code` on `profiles`.
- Soft paywall: 7-day grace window after grant/subscription expiry; `FeatureGateService::can()` still returns true during grace but flags `is_in_grace_period=true` so frontend renders the upgrade banner.

---

## [2026-05-16] Phase 11.3 wrap — full grant mechanism layer shipped

Phase 11 has been picked up and the entire **grant mechanism layer** is now in: schema, resolver integration, service, signup hooks, action-earned listeners, referral, and the manual admin CLI. Seven sub-commits over a single working session. The launch growth lever now exists in functional form — every new signup gets two 30-day Premium grants (one per audience) and the four canonical campaigns are seeded so an operator can flip the launch promo from inactive to active without writing a line of code.

### Commit chain

| # | Commit | What |
|---|---|---|
| 1 | `b3a159a` | **11.1** Subscription core schema (plans/features/plan_feature/user_subscriptions) + 4 enums + PlanSeeder (6 plans) + FeatureSeeder (16 features) |
| 2 | `ae86fd8` | **11.2** FeatureGateService singleton + FeatureGate fluent wrapper + User::activePlan(audience). Tier resolution via `tier_rank DESC`, per-instance memoization |
| 3 | `dddb636` | **11.3.a** `promotional_campaigns` + `user_grants` tables + CampaignType/GrantSource enums + 2 models. Resolver UNIONs subscriptions + grants. Referral two-column model (inviter_id + referred_user_id) |
| 4 | `513aff9` | **11.3.b** GrantService + PromotionalCampaignSeeder (8 campaigns) + signup grant wiring in AuthService + SocialAuthService |
| 5 | `aca65ea` | **11.3.c** 3 domain events (IdentityVerified, ProfileCompleted, ReviewSubmitted) auto-discovered to listeners. issueForAction signature change: `?UserGrant` → `array<UserGrant>` so dual-audience grants both fire. Exact-`5` gate on `reviews_count_5` |
| 6 | `d017c4d` | **11.3.d** `profiles.referral_code` (8-char alphanumeric, unique, auto-generated). `RegisterRequest` accepts `referral_code` with `exists` validation; AuthService fires `issueReferralPair` inside the registration transaction |
| 7 | `36d92fe` | **11.3.e** `php artisan grants:issue` admin CLI with `--reason` (required) and `--by` (optional). `Str::isUuid()` switches identifier lookup between email/slug and UUID columns |

### Test suite delta

- Pre-session (post-Phase-14): 327 tests / 806 assertions
- Post-Phase-11.3: 386 tests / 925 assertions
- **Net Phase 11 so far: +59 tests, +119 assertions** across 6 new test files in `tests/Feature/Subscription/`:
  - `PlanSchemaTest.php` (5)
  - `FeatureGateServiceTest.php` (20 — includes grant-resolution scenarios added in 11.3.a)
  - `GrantServiceTest.php` (14)
  - `ActionEarnedListenersTest.php` (6)
  - `ReferralSignupTest.php` (7)
  - `GrantsIssueCommandTest.php` (7)

### Load-bearing design decisions

- **Plan tier_rank** as ordering primitive (0/1/2 for Free/Pro-or-Explorer/Premium). Unique on `(audience, tier_rank)` makes adding a Pro+ tier later trivial.
- **JSONB plan_feature.value** with sentinel `-1` for unlimited. Decoded with `JSON_THROW_ON_ERROR`.
- **`plan_feature` pivot table name** passed explicitly to `belongsToMany` — Laravel's alphabetical default would be `feature_plan`.
- **FeatureGateService as container singleton** with two memoization arrays. Tests don't flush because `RefreshDatabase` rebuilds the app.
- **UNION resolver** — `Plan::query()->...->union(...)` over subscriptions + grants, then `ORDER BY tier_rank DESC LIMIT 1`. Paid and granted plans are peers.
- **`issueForAction` returns `array<UserGrant>`** (was `?UserGrant`) because each trigger maps to two audience campaigns and the single-return signature was silently dropping one grant. **This is the one API shape change in the session — preserve it.**
- **Referral two-column model**: `inviter_id` (set on invitee row) and `referred_user_id` (set on inviter row). Three idempotency rules in GrantService: self-referral rejected, invitee can only redeem one code lifetime, inviter gets one grant per unique invitee.
- **8 seeded campaigns**: launch-promo inactive at rest; signup-trial/identity-verified-bonus/referral all active. Launch promo activated by `update is_active=true, starts_at=..., ends_at=...`.
- **Pest auto-seeds** now include `FeatureSeeder`, `PlanSeeder`, `PromotionalCampaignSeeder`. Tests needing roles still call `$this->seed(RoleSeeder::class)` in `beforeEach`.

### What's NOT done yet (next session)

- **11.4 — Soft paywall signals on `SubscriptionResource`**: `effective_plan`, `effective_until`, `is_in_grace_period`, `grace_until`, `paid_plan`. Backend exposes the grace flag during the 7-day window so the frontend renders the upgrade banner without the feature being hard-locked.
- **11.5 — Direct CinetPay subscription charge flow**:
  - Rebuild a slim `App\Services\Payment\PaymentService` (the original was deleted in Phase 14)
  - Fresh `payment_transactions` migration with subscription-shaped columns (`purpose: subscription_charge`, no `wallet_id`)
  - `POST /api/v1/subscriptions/{plan_uuid}/subscribe` → returns CinetPay redirect URL
  - Webhook that writes `user_subscriptions` row idempotently on `cinetpay_ref`
  - `php artisan subscriptions:check-expiring` reminder command (3-day window)
- **11.6 — End-to-end verification tests**: full signup → grant → expiry → grace → lock cycle with `Carbon::setTestNow`; CinetPay sandbox round-trip via mocked HTTP; admin grant flow via the CLI.

### Pre-11.4 reminders (for next session)

- `SubscriptionResource` does not exist yet — must be created from scratch.
- `effective_plan` should be the `Plan` model returned by `FeatureGateService::effectivePlan`, serialized via a new `PlanResource`.
- `grace_until` = `expires_at + 7 days` for the most recently expired grant/subscription. During grace, `can()`/`limit()` still return as if the plan were active, but the resource exposes `is_in_grace_period=true`.
- The 7-day grace value should live in `config/subscription.php` (new file) so it's tunable per environment.
- `User::activePlan(audience)` currently returns null when nothing is active — the resource needs to distinguish "no plan ever" from "in grace after expiry."

### Why we stopped here

The grant layer is a self-contained unit. 11.4 (paywall UX) and 11.5 (payment surface area) are substantive new code that benefit from a fresh session rather than being squeezed in at the end of a long working day. Phase 11.3 wrap is a natural commit boundary.

---

## [2026-05-16] Phase 11.4 — Soft paywall signals on `SubscriptionResource`

Phase 11.4 shipped in one focused commit. The backend half of the soft paywall is now in place: `FeatureGateService` keeps an expired plan effective for a configurable grace window, and a new `GET /api/v1/subscriptions/current` endpoint surfaces the state the frontend needs to render the upgrade banner without locking the user out.

### Load-bearing design decisions

- **Grace-aware `effectivePlan`.** Previously strict "currently active or null". Now: active → return active; else most-recently-expired-within-grace → return that plan, flagged as in-grace; else null. `can()`/`limit()` inherit grace because they go through `effectivePlan` → `featureValue`. Soft paywall by construction.
- **Resolution tuple, not a single Plan.** Internal `resolve()` returns `{plan, ends_at, in_grace, grace_until}` and the public methods read fields off it. Single memoization key per `{user, audience}`. `effectiveUntil()`, `isInGracePeriod()`, `graceUntil()` are zero-cost reads after the first call.
- **UNION → two queries.** The old `resolveBestPaidPlan` UNIONed subscriptions+grants. We need both the plan *and* the source record's expiry, which is awkward through a UNION. Replaced with one query per table (each ordered by `tier_rank DESC`, take top 1), then PHP-pick the winner. Cleaner code, same number of round-trips.
- **Active beats grace.** If an expired-but-in-grace record exists alongside a currently active record, active wins — even when active is a lower tier. Rationale: if the user re-subscribed (even to a worse plan) they're not in grace, that's a deliberate state.
- **Most recently expired wins inside the grace window.** When multiple expired records sit inside the window, the one with the latest `expires_at` is "the grace plan" (not the highest-tier one). Matches user expectation: "the plan you had most recently is the one carrying you through grace."
- **`paid_plan` separate from `effective_plan`.** `paid_plan` queries only `user_subscriptions` with `status=active` and `ends_at>now`. No grants, no grace. Lets the resource say "Premium because of a launch grant" vs "Premium because they paid" without baking that semantics into the gate service.
- **`SubscriptionResource` is a non-conventional `JsonResource`.** Takes `(User, PlanAudience)` rather than a single resource model — there's no `Subscription` model to wrap, it's a computed state. Constructor passes the user through to `parent::__construct`, audience is a readonly public property.
- **`audience` query param required.** Frontend always knows which audience it's asking about (renter dashboard vs agent dashboard). A no-param "give me both" variant can be layered on later if needed.
- **`config/subscription.php` with one key.** `grace_days` env-overridable via `SUBSCRIPTION_GRACE_DAYS`. Tunable per environment so test/staging can shorten the window for QA.

### Files touched

**NEW**
- `config/subscription.php` — `grace_days` config.
- `app/Http/Resources/V1/PlanResource.php` — id/slug/name/audience/tier_rank/price/currency/billing_period/description/features (when loaded).
- `app/Http/Resources/V1/SubscriptionResource.php` — state-shaped resource described above.
- `app/Http/Controllers/Api/V1/Subscription/SubscriptionController.php` — `current()` action only for now; index/subscribe land in 11.5.
- `app/Http/Requests/Subscription/ShowCurrentSubscriptionRequest.php` — required `audience` query param.
- `tests/Feature/Subscription/GracePeriodTest.php` — 8 tests on grace mechanics.
- `tests/Feature/Subscription/SubscriptionResourceTest.php` — 7 tests on resource shape per state.
- `tests/Feature/Subscription/SubscriptionCurrentEndpointTest.php` — 5 tests on endpoint contract.

**CHANGED**
- `app/Services/Subscription/FeatureGateService.php` — see decisions above. Cache shape changed: `planCache` → `resolutionCache` + `paidPlanCache`.
- `app/Models/User.php` — `activePlan()` docblock clarifies grace inclusion (no behavior change at the model layer).
- `routes/api.php` — `GET /api/v1/subscriptions/current` inside `auth:sanctum`.

### Test suite delta

- Pre-Phase-11.4: 386 tests / 925 assertions.
- Post-Phase-11.4: 406 tests / 985 assertions.
- **Net: +20 tests, +60 assertions.** Phase 11 cumulative: +79 tests, +179 assertions.

### Pre-11.5 reminders (for next session)

- `PaymentService` still does not exist after the Phase 14 deletion. 11.5 rebuilds it from the git-history shape, slimmed to subscription-shaped columns only.
- `payment_transactions` migration is greenfield: `purpose=subscription_charge`, no `wallet_id`, ties to `user_subscriptions` via `cinetpay_ref`.
- `POST /api/v1/subscriptions/{plan_uuid}/subscribe` returns the CinetPay redirect URL; webhook writes `user_subscriptions` idempotently on `cinetpay_ref`.
- `subscriptions:check-expiring` artisan command — 3-day window — schedules notifications when 11.5 wires the reminder.
- `PaymentGatewayResolver` and `CountryInferenceService` are still in place from Phase 14 and should be reused.

### What's still ahead in Phase 11

- 11.5 — Direct CinetPay subscription charge flow.
- 11.6 — End-to-end verification tests (signup → grant → expiry → grace → lock with `Carbon::setTestNow`, CinetPay sandbox mock, admin grant flow via CLI).

---

## [2026-05-17] Phase 11.5 — CinetPay direct subscription charge flow

Phase 11.5 shipped in a single coherent commit. The platform now has a working revenue path end-to-end: subscribe endpoint → CinetPay → webhook → activated paid subscription → renewal reminder. The grant layer (11.3) and the soft paywall (11.4) flow into this naturally — a user whose launch grant expires can pay to keep their plan without anything new in the resolver.

### Load-bearing design decisions

- **Greenfield `payment_transactions`, not a restore.** The pre-pivot table was dropped in Phase 14; rebuilding it from scratch was cheaper than chasing every reference. New shape drops `wallet_id`, `visit_id`, and the old per-user `idempotency_key` composite — `gateway_transaction_id` is unique, and that's all we need.
- **`plan_id` lives on `payment_transactions`.** Nullable so future purposes (`featured_listing`, `report_purchase`) can leave it null without a schema change. Today it's required for `purpose=subscription_charge` and the SubscriptionService rejects payments missing it.
- **Idempotency anchor is `gateway_transaction_id` (and the derived `user_subscriptions.cinetpay_ref`).** Both unique-indexed. The webhook handler's fast-path early-return on `status === COMPLETED` plus the `lockForUpdate`-reload inside the transaction means concurrent webhooks for the same tx end up as one create at most.
- **Amount-mismatch is a fraud signal, not a retry.** If the gateway reports a different amount than we recorded, the payment flips to `FAILED` with a `Log::critical` and the subscription is never activated. Trying to "reconcile" would mask the fact that something's wrong.
- **PaymentService is dependency-injected into SubscriptionController, SubscriptionService into PaymentService.** No circular dependency — the dispatch path is unidirectional: controller → PaymentService → (on webhook) SubscriptionService. Activation flushes the FeatureGateService cache so the same request that processed the webhook sees the new subscription.
- **Signature verification happens BEFORE body parsing.** `verifySignature($request)` runs on raw `$request->getContent()`; if it fails we 403 with no detail. Empty `CINETPAY_SECRET_KEY` is treated as "fail closed" (also 403, but with a server-side error log) so a misconfigured production environment can't accept arbitrary webhooks.
- **Open-redirect defense on `return_url`.** Caller-supplied `return_url` is dropped (silently — not 422'd) when its host doesn't match `FRONTEND_URL`. The fallback is `FRONTEND_URL + /subscriptions`. Dropping silently rather than failing means an attacker can't differentiate "valid auth + malicious URL" from "valid auth + normal URL" via error response shape.
- **`SubscriptionExpiring` is a domain event, not a notification call.** The command dispatches the event; no listener yet. Phase 10 (Notifications) registers the listener. Keeps the command testable today and stops it from needing to change shape when notification channels evolve.
- **Daily 09:00 UTC schedule.** Chosen so users in the CEMAC region (UTC+1) get the reminder in their morning. `withoutOverlapping` covers long-running runs (won't matter at launch volumes but easy to add upfront).
- **Profile-country guard is defensive.** `profiles.country_id` is NOT NULL at the schema level since Phase 5.5, so this state is impossible via the registration flow. We still throw `MissingProfileCountryException` because (a) profiles can be soft-deleted, (b) we don't want a stack trace if the impossible happens.

### Files touched

**NEW**
- Enums: `PaymentStatus`, `PaymentMethod`, `PaymentPurpose`.
- Schema: `database/migrations/2026_05_16_225206_create_payment_transactions_table.php`.
- Model + factory: `PaymentTransaction`, `PaymentTransactionFactory`.
- Services: `App\Services\Payment\PaymentService` (slim rebuild), `App\Services\Subscription\SubscriptionService`.
- Controller: `App\Http\Controllers\Api\V1\Payment\PaymentWebhookController`.
- Form request: `App\Http\Requests\Subscription\SubscribeRequest`.
- Exceptions: `App\Exceptions\Payment\MissingProfileCountryException`, `App\Exceptions\Payment\PaymentInitializationException`.
- Command: `App\Console\Commands\CheckExpiringSubscriptions` (signature `subscriptions:check-expiring`).
- Event: `App\Events\Subscriptions\SubscriptionExpiring`.
- Tests: `SubscribeEndpointTest.php` (7), `SubscriptionWebhookTest.php` (7), `CheckExpiringSubscriptionsTest.php` (7).

**CHANGED**
- `SubscriptionController` — `subscribe()` action.
- `routes/api.php` — webhook (public, named `api.v1.payments.webhook`) + subscribe route inside `auth:sanctum`.
- `routes/console.php` — daily 09:00 schedule.

### Test suite delta

- Pre-Phase-11.5: 406 tests / 985 assertions.
- Post-Phase-11.5: 427 tests / 1043 assertions.
- **Net: +21 tests, +58 assertions.** Phase 11 cumulative: +100 tests, +237 assertions.

### Pre-11.6 reminders (for next session)

- 11.6 covers end-to-end verification tests, not new production code. The infra to time-travel through a full lifecycle is already in place: `Carbon::setTestNow`, `Http::fake`, the seeded plans+campaigns, factories for every model in the chain.
- Critical scenarios to verify:
  1. Signup → signup-trial grant → grant expires → grace window → grace expires → effective_plan goes null + can() returns false.
  2. During grace, user subscribes → webhook arrives → user_subscriptions activates → effective_plan flips to paid → is_in_grace_period flips to false.
  3. Subscription enters its last 3 days → `subscriptions:check-expiring` fires `SubscriptionExpiring` for it → command output reflects the count.
  4. Webhook replays for the same `cinetpay_ref` produce no duplicate subscriptions and don't reset `started_at`/`ends_at`.
  5. Referral signup gives both inviter and invitee referral grants (already covered in `ReferralSignupTest` but worth tying into the end-to-end picture).
- No new env vars expected for 11.6. The CinetPay sandbox flow should be exercised via `Http::fake` matching `Http::is('*api-checkout.cinetpay.com*')` patterns rather than via real HTTP.

---

## [2026-05-17] Phase 11.6 — End-to-end lifecycle verification. Phase 11 complete.

Phase 11.6 ships as one commit. No production code changes — `tests/Feature/Subscription/EndToEndLifecycleTest.php` is the only new file. Six integration tests verify that all the Phase 11 pieces fit together when the time clock advances: signup-trial grant → grace → lock; in-grace user pays → webhook → reactivated; webhook replay idempotency; reminder command fires; referral pair flows; admin CLI feeds into the gate service. This closes Phase 11 — 10 commits over 2 days, 106 new tests.

### Load-bearing decisions captured in this work

- **`FeatureGateService` cache is flushed between assertions in time-travel tests.** The service is a container singleton with per-instance memoization keyed `{user_id}:{audience}`. A test that inserts a grant, time-travels, and then queries the gate gets a stale cache hit on the second query if you reuse the same service instance — symptomatically the lifecycle test passes its "after grant" assertion but fails the "after grace expiry" one with the grant still showing up. The fix is a `gateFor($user)` helper that calls `flush()` before returning the singleton. Memoization is fine in production where each request gets a fresh container instance; it's only test-time time travel that breaks the assumption.
- **Tests that hit `/auth/register` must seed `RoleSeeder` explicitly.** Pest's auto-seeds (currencies, countries, gateways, features, plans, campaigns) intentionally do not include roles, because most subscription tests don't need them. Any test that exercises the registration flow does — `AuthService::register` looks up the default role by name. Test failure manifests as a 404 from the register endpoint (Laravel's default ModelNotFoundException → 404) which is misleading; the actual cause is a missing role row, not a missing route.
- **`Http::fake` covers both `/payment` and `/payment/check`** in the e2e tests. CinetPay's checkout initialization (`POST /payment`) and verification (`POST /payment/check`) are both hit during a single subscription flow — `subscribe` calls `/payment`, the webhook handler calls `/payment/check`. A single `mockCinetPayAccepted()` helper that fakes both keeps the tests readable; faking only one and forgetting the other produces real HTTP attempts in CI which is exactly the failure mode we want to prevent.
- **Webhook replay test uses `assertion.equalTo` on `ends_at`**, not `assertion.toBe` — Carbon instances aren't === comparable by reference even when they represent the same moment. `Carbon::equalTo($other)` is the right primitive for "same point in time."
- **`Http::fake` and `Event::fake` cannot be mixed in the same test.** The reminder test uses real `Http::fake` for the subscribe + webhook flow that prepares state, then calls `Event::fake([SubscriptionExpiring::class])` *after* state setup, *before* the command runs. Faking the event earlier would silence the `IdentityVerified`/`ProfileCompleted`/etc. listeners that earlier subscriptions might trigger. Scope event-faking as narrowly as possible.
- **One e2e file, not six.** Integration tests benefit from shared setup (`Http::fake`, `signWebhookBody`, `mockCinetPayAccepted`, `gateFor`). Splitting them across files duplicates the helpers or pulls them into Pest helper functions that get harder to discover. The file is ~250 lines and stays readable; Phase 12+ tests can colocate here or split off if the file grows past ~500.

### Phase 11 — final tally

10 commits over 2026-05-16 → 2026-05-17:

| # | Commit | Sub-phase |
|---|---|---|
| 1 | `b3a159a` | 11.1 — Schema (plans, features, plan_feature, user_subscriptions) + 4 enums + seeders |
| 2 | `ae86fd8` | 11.2 — FeatureGateService + FeatureGate fluent wrapper + User::activePlan |
| 3 | `dddb636` | 11.3.a — Campaigns + grants schema + resolver UNION + referral two-column model |
| 4 | `513aff9` | 11.3.b — GrantService + 8 seeded campaigns + signup grant wiring |
| 5 | `aca65ea` | 11.3.c — 3 domain events + action-earned listeners + dual-audience array return |
| 6 | `d017c4d` | 11.3.d — Referral codes on profiles + register acceptance |
| 7 | `36d92fe` | 11.3.e — `php artisan grants:issue` admin CLI |
| 8 | `41b60bd` | 11.3 wrap — context.md + memory sync |
| 9 | `3aa49fe` | 11.4 — Soft paywall signals + `GET /subscriptions/current` |
| 10 | `0efe296` | 11.5 — CinetPay direct subscription charge + webhook + reminder command |
| 11 | (this commit) | 11.6 — End-to-end lifecycle verification tests |

Test suite trajectory: 327 → 433 (+106 tests, +280 assertions). Phase 11 net result: a working launch growth lever (4 grant mechanisms + soft paywall) AND a working revenue path (CinetPay subscription charges with idempotent webhook activation).

### What's next

Phase 9 — Disputes + Reports, reframed as pure reputation events (no escrow disputes, since there's no escrow). The Phase 14 work already exposed `no_show_count: 0` on `VisitResource`; Phase 9 makes the underlying count real and adds the no-show penalty mechanic. After Phase 9 → Phase 10 (Notifications, which will wire the `SubscriptionExpiring` listener that Phase 11.5 is waiting on) → Phase 12 (Admin Dashboard).

---

## [2026-05-17] Phase 9 — Reputation event system. Phase 9 complete.

Three commits shipped Phase 9 in a single working day. The reputation system now has the three feedback loops that the strategy doc has been promising since pre-pivot:

1. **No-show penalty mechanic (9.1, `e64195e`)** — scheduled command `visits:process-confirmations` runs daily at 02:00 UTC, scans SCHEDULED visits past `scheduled_at + VISIT_CONFIRMATION_GRACE_HOURS` (default 24h), increments `trust_scores.no_show_count` on whichever party didn't confirm, transitions visit to EXPIRED, fires trust recompute.
2. **Admin dispute resolution (9.2, `c85173e`)** — `POST /admin/visits/{visit}/resolve-dispute` with outcome upheld|dismissed. Symmetric reputation effects: upheld → `agent.disputes_lost++` + CANCELLED; dismissed → `renter.reports_against++` + COMPLETED. Audit row in `visit_dispute_resolutions` (unique on visit_id — one resolution per visit ever).
3. **User-submitted reports (9.3, this commit)** — polymorphic `reports` table targets either users or listings. `POST /reports` (auth, idempotent). `GET /admin/reports` + `POST /admin/reports/{report}/review` (admin). Upheld → target user (or listing owner) `reports_against++` + recompute.

All three feed the same `TrustScoreService::recompute` pipeline that's been in place since Phase 8. Weights live in `config/trust.php` and are tunable per environment without code changes.

### Load-bearing design decisions

- **Penalty rules for no-show (9.1)** — the missing party absorbs the count. Both missing → renter (booked the slot, holds the bag). Both confirmed → never reaches the no-show path; handled by `confirm()` flow which marks COMPLETED before the scheduled scan touches it.
- **Symmetric dispute outcomes (9.2)** — dismissed disputes punish the renter, not just dismissed-with-no-effect. Reuses the existing `reports_against` counter rather than a dedicated `false_disputes` column. Same reputational message, same `-3` weight. If launch data shows false disputes warrant a steeper penalty, we'll split them then.
- **Polymorphic reports (9.3)** — one table backs both user and listing reports. Idempotency via `UNIQUE(reporter_id, reportable_type, reportable_id)`. Self-reports rejected at the service layer (own user, own listing).
- **TrustScore.firstOrCreate before increment (all three legs)** — repeating defensive pattern. A user can be the target of a penalty before any other code path has materialised their `trust_scores` row. Without `firstOrCreate` the `increment()` silently affects zero rows and the penalty never lands. This is now a Phase-9-wide invariant.
- **`reports_against` reused across multiple feedback loops** — dismissed dispute (9.2) and upheld user/listing report (9.3) both increment the same column. Same weight, same semantic ("this user is getting flagged"). Avoids fragmenting the trust math across four near-identical columns.
- **Audit tables are append-only** — `visit_dispute_resolutions` and `reports.status` transitions have no edit flow. A single decision is final. Manual reversals require direct DB editing + a fresh `TrustScoreService::recompute`. Phase 12 admin dashboard will add a support-driven reversal UI if launch data shows we need it.
- **`SubscriptionExpiring`, `DisputeResolved`, `ReportResolved` are dispatched without listeners** — Phase 10 (Notifications) will register the listeners. The events define the boundary; the command/service code never changes when notification channels evolve.
- **Admin endpoints share the `role:admin` middleware pattern** established by Phase 8 review management. New endpoints slot into the existing admin route groups in `routes/api.php` without scaffolding new auth surface.

### Phase 9 — final tally

| # | Commit | Sub-phase |
|---|---|---|
| 1 | `e64195e` | 9.1 — No-show penalty mechanic |
| 2 | `c85173e` | 9.2 — Admin dispute resolution |
| 3 | (this commit) | 9.3 — User-submitted reports + admin review |

- 3 new tables (`reports`, `visit_dispute_resolutions`) + 1 additive column (`trust_scores.no_show_count`)
- 4 new enums (`DisputeOutcome`, `ReportStatus`, `ReportReason`, plus existing payment/subscription enums untouched)
- 3 new models (`Report`, `VisitDisputeResolution`) + factories
- 3 new services (`VisitConfirmationService`, `VisitDisputeService`, `ReportService`)
- 3 new domain events (`DisputeResolved`, `ReportResolved`, plus 9.1's `SubscriptionExpiring` from Phase 11 still pending its listener)
- 1 new scheduled command (`visits:process-confirmations`)
- 4 new endpoints (`POST /reports`, `GET /admin/reports`, `POST /admin/reports/{r}/review`, `POST /admin/visits/{v}/resolve-dispute`)
- 1 new resource (`ReportResource`)
- 1 new env var (`VISIT_CONFIRMATION_GRACE_HOURS`)
- 1 new config weight (`trust.weights.no_show = -4`)
- 5 new test files / 40 new tests / 102 new assertions

Test trajectory across Phase 9: 433 → 473 (+40 tests, +102 assertions).

### What's next

Phase 10 — Notifications (DB-driven). Cross-cutting; wires user-facing notifications against the events Phases 9 + 11 have already wired up:

- `App\Events\Subscriptions\SubscriptionExpiring` (Phase 11.5) — "your subscription expires in N days, renew now"
- `App\Events\Visit\DisputeResolved` (Phase 9.2) — "your dispute was upheld/dismissed"
- `App\Events\Reports\ReportResolved` (Phase 9.3) — "your report was upheld/dismissed" + target-side "you were reported and the report was upheld"
- `App\Events\Grants\IdentityVerified` / `ProfileCompleted` / `ReviewSubmitted` (Phase 11.3) — already fire grant listeners; can also fire notification listeners

Phase 10 will add a `notifications` table + `GET /api/v1/notifications` endpoint (paginated, filter by read/unread, mark-as-read). After Phase 10 → Phase 12 (Admin Dashboard, the final backend mini-phase before frontend integration).

---

## [2026-05-24] Phase 12 — Admin Dashboard (SCOPE — ✅ COMPLETE 2026-05-25)

> **STATUS: ✅ PHASE 12 COMPLETE (2026-05-25).** All 7 sub-phases shipped — 12.1 `1bbcb57`, 12.2 `648e356`, 12.3 `70ad863`, 12.4 `dc1aae4`, 12.5 `794f4b8`, 12.6 `e998d98`, 12.7 `bb2c1ab`. Suite **556 tests / 1479 assertions** green. **The entire backend is now feature-complete — no backend mini-phases remain.** Next: separate Nuxt admin UI + frontend integration. See devLog/prodLog `[2026-05-25]` entries for per-sub-phase detail and [[phase-12-scope]] in memory.

Phase 10 closed (`5dc4498`). Phase 12 is the **last backend mini-phase before frontend**. This is the agreed scope from the 2026-05-24 scoping session.

### Confirmed decisions

- **Delivery: admin REST API only**, under `/api/v1/admin/...` guarded by `role:admin` (the established pattern). The admin *UI* is a separate later Nuxt frontend project — out of scope here. No Filament/Blade in the API backend.
- **Modules in scope (all four):** user management & moderation · dashboard metrics · trial-grant config API · notification config + preferences.
- **Platform config: slim `platform_settings`** — a small DB-backed override store for a handful of genuinely admin-tunable values, with config defaults as fallback. All obsolete post-pivot keys (escrow deadline, visit-fee commission) are dropped.

### Reality check (what already exists vs gaps)

- **Exists:** admin endpoints for reports (`/admin/reports`), reviews (`/admin/reviews`), verifications (`/admin/verifications`), dispute resolution (`/admin/visits/{v}/resolve-dispute`). These stay; Phase 12 does not rebuild them.
- **Gap — user moderation:** `ProfileStatus::SUSPENDED` is defined and `ReportService` references "the existing admin role-strip path", but **no such path exists**. No suspend/reactivate, no role assignment, no `GET /admin/users`, and nothing enforces suspension (a suspended user's token would still work).
- **Gap — grant config:** `grants:issue` is CLI-only; launch-promo activation is "via tinker". No API over `promotional_campaigns` / `user_grants`.
- **Gap — notification config:** the Phase 10 deferral — no `notification_types` registry, no `user_notification_preferences`; the 8 listeners notify unconditionally.
- **Gap — metrics:** none.
- **Gap — platform_settings:** table never created.

### Proposed sub-phase breakdown (one commit each)

**12.1 — Foundations: audit log + suspension enforcement** *(recommended — confirm)*
- `admin_actions` append-only audit table (`admin_id`, `action`, morph `target` nullable, `metadata` jsonb, `created_at`) + an `AdminAudit::record()` helper. Every mutating admin action in 12.2–12.6 writes one row → the whole phase is accountable.
- `EnsureActiveAccount` middleware on the `auth:sanctum` group → `403 ACCOUNT_SUSPENDED` for suspended users. Without this, "suspend" is toothless.
- `GET /api/v1/admin/audit-logs` (paginated, filterable).

**12.2 — User management & moderation**
- `GET /admin/users` (paginated; search name/email/phone; filter role/status/verified).
- `GET /admin/users/{user}` — detail: profile, roles, trust_score, report/dispute/visit counts, subscription state.
- `POST /admin/users/{user}/suspend` (reason) → set `SUSPENDED` + revoke tokens (immediate effect) + audit.
- `POST /admin/users/{user}/reactivate` → `ACTIVE` + audit.
- `POST /admin/users/{user}/roles` (assign) + `DELETE /admin/users/{user}/roles/{role}` (strip) + audit. Safety guards: can't strip the last admin, can't self-demote.
- `AdminUserResource` (richer than `UserResource`). Reuses `User::assignRole`/`removeRole`.

**12.3 — Dashboard metrics/overview**
- `GET /admin/metrics/overview` — one aggregate snapshot: users (total, by role, new 7/30d, suspended), pending verification/report counts, disputed-visit count, active subscriptions by plan/audience + expiring-soon, completed-payment revenue (by currency, period + all-time), active grants. Read-only count queries; short-TTL cache optional. Timeseries endpoint deferred.

**12.4 — Trial-grant config API** (over existing `promotional_campaigns` / `user_grants` + `GrantService`)
- `GET /admin/campaigns`, `GET /admin/campaigns/{c}`, `PATCH /admin/campaigns/{c}` (flip `is_active`, set `starts_at`/`ends_at`, tune days — this replaces the tinker launch-promo flip), optional `POST /admin/campaigns`.
- `POST /admin/grants` — manual issuance over the same logic as `grants:issue` (user, plan, days, reason) → feeds `FeatureGateService`.
- `GET /admin/users/{user}/grants`. `CampaignResource` + `GrantResource`. Audited.

**12.5 — Notification config + preferences** (the Phase 10 deferral — most invasive)
- `notification_types` (key, name, description, category, `default_channels` jsonb, `is_active`) seeded for the 8 existing types; `user_notification_preferences` (user_id, type_id, `is_muted`, channel override; unique on the pair).
- **Retrofit:** route the 8 Phase-10 listeners through a `NotificationPreferenceService::isAllowed($user, $typeKey)` gate (keyed on each notification's `databaseType()` slug) — muted-by-user or type-disabled-by-admin ⇒ no row written.
- User endpoints: `GET /notification-preferences`, `PUT /notification-preferences/{type}`. Admin: `GET /admin/notification-types`, `PATCH /admin/notification-types/{type}`.

**12.6 — Slim platform_settings** — ✅ SHIPPED 2026-05-25 (7 tests; 553 total). See devLog/prodLog `[2026-05-25] Phase 12.6`.
- `platform_settings` (unique `key`, `value` text **nullable**, `value_type` enum, `description`) + `SettingValueType` enum + cached `platform_setting(key, default)` helper that reads DB override then falls back to config.
- **COVERAGE RESOLVED (2026-05-25):** exactly **6 operational knobs** wired, keyed identically to their config dot-paths so the helper's fallback is a plain `config($key, $default)`:
  - `subscription.grace_days` (7), `visits.confirmation_grace_hours` (24), `visits.max_concurrent_pending` (3), `visits.max_schedule_days` (90), `verification.max_attempts` (3), `verification.cooldown_hours` (24).
  - **Trust weights deliberately OUT** — interdependent set (must tune together to keep 0–100 band), security-adjacent (gates badge/ranking), and a change needs a full `TrustScoreService::recompute` to apply, which a settings PATCH doesn't model. Trust tuning stays a reviewed deploy via `config/trust.php`. Revisit only if launch data shows frequent tuning.
  - **Never exposed:** `verification.hash_pepper` (secret), `verification.disk`/`path_prefix` (infra).
- **Registry model:** seed all 6 keys as rows (`value` = null ⇒ use config default; PATCH sets an override; null again reverts). GET lists the registry with type + description + effective value; admins see every tunable.
- `GET /admin/settings`, `PATCH /admin/settings/{key}` (validate by `value_type`, cache bust, audit `setting.updated`).

**12.7 — e2e + wrap** — cross-module e2e (suspend blocks access end-to-end; launch-promo flip changes gate resolution; muted type suppresses a real notification), final changelog/memory, Phase 12 closes.

### Open questions to settle at implementation kickoff

1. **Audit log (12.1)** — include the `admin_actions` table + enforcement foundation, or skip auditing for launch? (Strong recommend: include.)
2. **Campaign create** — full CRUD incl. `POST /admin/campaigns`, or edit-only over the 8 seeded campaigns?
3. **platform_settings coverage** — ✅ RESOLVED (2026-05-25): 6 operational knobs in, trust weights OUT, secrets/infra OUT. See the 12.6 spec above.
4. **Metrics caching** — fine to compute live at launch volume, or add a short cache now?

### Size note

This is the largest remaining backend phase (~7 commits). 12.5 is the only piece that retrofits existing code (Phase 10 listeners); the rest is additive.

---

## [2026-05-25] Backend audit + remediation (post-completion hardening)

With the backend feature-complete, we ran a full audit (dead code, unused enums/classes/methods, security, spaghetti/perf) before starting the Nuxt frontend. Full findings + decisions saved to memory `[[project-backend-audit-2026-05]]`.

### Audit verdict

The codebase is very clean: **zero** unused imports, zero uncalled private methods, zero commented-out code/TODOs, all SQL parameter-bound (no injection surface), no `$request->all()` mass assignment, file uploads validated, verification disk private, suspension + role gating enforced, all 30 enums + their cases genuinely used. Findings were a short list of real issues, not noise.

### Findings → agreed remediation (one commit each)

1. **Profile update feature** — ✅ DONE this session (commit pending at write time). The audit's `ProfileCompleted`-never-dispatched "dead code" was really a **missing feature**: profiles were only created at register, never editable. Built `GET`/`PATCH /api/v1/profile` + `ProfileService` + `profiles.profile_completed_at`; the event now fires once on completion. 13 tests. See devLog/prodLog `[2026-05-25] Post-audit #1`.
2. **Auth & error standardization** — ✅ DONE this session (commit pending at write time). Added `BusinessRuleException` (422 + machine `code`) and `InvalidOAuthStateException` (403); 7 auto-discovered policies (`Property`, `MarketActivity`, `Media`, `Visit`, `SearchPreference`, `Review`, `Message`) + `AuthorizesRequests` on the base `Controller`; the 15 inline `return 403` blocks became `$this->authorize()`. Service throws split: 403 (`AuthorizationException`) for participant/party checks resolved in-service, 422 (`BusinessRuleException`) for state/domain rules, with the duplicate service auth checks removed (no double-check) — `VisitService::cancel`/`dispute` and `ChatService::editMessage` shed their unused `User` params. Genuine server/config/seed faults stay `RuntimeException`/500 (pepper, unsupported reportable type, gateway-not-impl, CM-not-seeded, webhook invariants). **D3** folded in: `verifyTransaction` + `issueForCampaign` now `private`. Rewrote 30 `assertStatus(500)`/`assertInternalServerError()` across 9 files (+ `OAuthStateServiceTest` exception type). 569 tests green. See devLog/prodLog `[2026-05-25] Post-audit #2`.
3. **S1 — PII fix (chat-only)** — ✅ DONE this session (commit pending at write time). Added `PublicUserResource` (slim: id, names, roles, profile, created_at — no contact PII) and swapped it into all 10 embedding resources (Visit/MarketActivity/Property/Review/TrustScore/Message/ConversationParticipant/Report/IdentityVerification/AdminAuditLog). `UserResource` now spreads the slim shape + appends the 6 PII fields and is kept only on the self endpoints (auth register/login/me, social callback, `/api/user`); admin stays on `AdminUserResource`. 5 regression tests pin the contract (public listing, visit both directions, agent reviews, chat — no email/phone; self endpoint still has contact). 574 green. **Breaking response-shape change** — see devLog/prodLog `[2026-05-25] Post-audit #3`.
4. **S3 — rate limiting** — ✅ DONE this session (commit pending at write time). Three named limiters in `AppServiceProvider::configureRateLimiting()`: `api` 60/min/user (baseline on the `auth:sanctum` group), `sensitive` 5/min/user (layered on `POST /verification` + `POST /reports`), `webhook` 60/min/IP (public CinetPay callback). Numbers confirmed with user. Public browse/reference GETs left unthrottled (read-only, revisit if scraping appears). Test isolation: `tests/Pest.php` beforeEach now `Cache::flush()`es so limiter counters don't accumulate across in-process tests. 3 regression tests. 577 green. See devLog/prodLog `[2026-05-25] Post-audit #4`.

Kept as scaffolding (not removed): `ChatService::sendSystemMessage()` + `MessageType::SYSTEM`.

### Resume point for next session

**All five remediation items (#1 profile, #2 auth/error standardization, #3 PII chat-only, #4 rate limiting, #5 D3 encapsulation) are DONE — the post-completion backend audit queue is fully closed.** Backend is feature-complete and hardened (577 tests green).

**Shipped to GitHub (2026-05-25):** remote `origin` = `https://github.com/kiri1101/drim-home.git` (private). `main` pushed (real project history + repo LICENSE, merged via `--allow-unrelated-histories` over the initial stub). The audit work sits on branch `feature/profile-update` → **open PR #1** (`https://github.com/kiri1101/drim-home/pull/1`), not yet merged. `gh` CLI is now installed locally (v2.92.0; new terminal needed for PATH).

**CI + branch protection (2026-05-25):** Added `.github/workflows/tests.yml` (workflow name **CI**) on `feature/profile-update` — two jobs/checks: **`tests`** (PHP 8.4 + Postgres 16 service, `php artisan test --compact`) and **`lint`** (`vendor/bin/pint --test`); triggers on PRs to `main` + pushes to `main`. First run is on PR #1. User is configuring a **`main` branch ruleset**: restrict deletions, block force pushes, require a PR (0 approvals — GitHub blocks self-approval; require conversation resolution), and (once CI has run) require the `tests` + `lint` status checks. The workflow reaches `main` when PR #1 merges, gating all future PRs. Note: tests need no real `.mmdb` (GeoIP `Reader` is stubbed in tests / `inferFromIp` catches a missing reader); phpunit.xml already supplies test env incl. `VERIFICATION_HASH_PEPPER`; CI sets `APP_KEY` via `key:generate`.

**NEXT SESSION = Nuxt frontend planning** (admin UI + client app). Per the planning workflow, draft into strategy.md and confirm with user before building. Carry forward for the frontend API contract:
- Breaking change #2 — error **status codes**: domain-rule rejections now **422** (+ machine `code`), authorization now **403**, invalid OAuth state **403** (were 500).
- Breaking change #3 — **response shape**: embedded users (listings, reviews, trust scores, visits, chat) no longer carry `email`/`phone`/verification timestamps/`social_provider`; contact PII is only on `/api/user`, `/auth/*`, and admin views. Contact is chat-only by design.
- Reference frontend project: `www/ewa-epurement-fo/` (Nuxt 4 BFF) for stack conventions; this app's likely frontend is a Nuxt client + admin per CLAUDE.md.

---

## [2026-05-25] CI made green on PR #1 (before frontend planning)

Picked up the loose thread from last session: PR #1 was open but its first CI runs were **failing both jobs**. Diagnosed and fixed in two commits; no application logic changed.

### Two independent failures, both fixed

1. **App-boot during `composer install` (both jobs).** The `post-autoload-dump` hook runs `php artisan package:discover`, which boots the full app. CI copies `.env` + runs `key:generate` in a *later* step, so at install time `APP_ENV` defaulted to `production`, and the `AppServiceProvider` fail-fast guards (`VERIFICATION_HASH_PEPPER`, then `MAXMIND_LICENSE_KEY`) threw `RuntimeException`. **Fix (`4c47c1c`):** workflow-level `env: APP_ENV: testing` — both guards early-return for `local`/`testing`. Minimal, semantically correct (CI *is* a test env), no clash with the tests job's `env:` block or phpunit.xml.
2. **Repo-wide Pint drift (`lint`).** CI runs `vendor/bin/pint --test` over the **whole** repo, but the project workflow only ever ran `pint --dirty` on changed files, so 6 older files (`UtcDateFormatter` trait, two `2026_04_04` migrations, `routes/web.php`, `RoleTest`, `UserRoleRelationshipTest`) were non-conforming. **Fix (`0fae21b`):** full `vendor/bin/pint` pass — mechanical only (arrow-fn spacing, phpdoc trims, quote/brace style, import ordering, one dropped unused import).

### Outcome

- ✅ **Both checks green on PR #1** (run `26411508680`: lint 24s, tests 2m49s). Full suite 577 green in CI. devLog entry `afebb7f`. Branch HEAD `afebb7f`.
- PR #1 remains **open and mergeable** with passing checks — not yet merged. The `main` ruleset's required-checks can now select `tests`/`lint` (they've reported at least once).
- ⚠️ Follow-up (dated): `actions/checkout@v4` + `actions/cache` run on Node 20; GitHub force-migrates to Node 24 on **2026-06-02**. Bump action majors before then.
- **Process lesson carried forward:** run full `vendor/bin/pint` (not just `--dirty`) before pushing, and any new non-local fail-fast guard must exempt `testing` or it breaks CI's composer-install.

### ▶️ Now beginning: Nuxt frontend planning

Per the planning workflow, frontend ideas go to strategy.md only after user confirmation; this context log captures the discussion. Carrying forward the two breaking API-contract notes (422/403 status codes; no contact PII in embedded users — contact is chat-only).

---

## [2026-05-25] Frontend architecture + workflow decisions (confirmed)

Settled the foundational frontend shape before any design/build work. See memory `[[project-frontend-architecture]]`.

### Two separate Nuxt apps (not one)

The frontend is **two independent Nuxt projects**, created by the user under `www/` (outside the Laravel repo), following the per-backend naming convention:

- **`drim-home-fo`** — client app (renters + agents).
- **`drim-home-fo-admin`** — admin app.

Rationale: distinct audiences, security boundaries, and release cadences; mirrors the established `*-fo` sibling-project pattern under `www/`. Reference for conventions: `ewa-epurement-fo` (Nuxt 4 + Pinia + Tailwind + i18n + `server/api/` BFF proxy layer).

### Design-first workflow (confirmed)

For **each** app, the strict sequence is:

1. **Wireframes** — structure/flow first.
2. **Mockups** — visual fidelity.
3. **Design system** — tokens, components, patterns.
4. **User validation** — explicit sign-off gate.
5. **Integration** — API wiring, *only after* validation.

Hard rule: **no API integration / data wiring until designs for that app are validated.** The two breaking API-contract notes (422/403; no embedded-user contact PII) apply at the *integration* stage, not design.

### Status / next

User is creating the two project folders now. On resume: inspect both skeletons (Nuxt version, starter deps, layout) to match scaffolding, then decide **which app to design first** (client vs admin) and start with **wireframes**. Nothing written to `strategy.md` yet — awaiting confirmed scope per the planning workflow. Backend branch `feature/profile-update` (HEAD `fe451a0`), PR #1 open + CI green.

### Session housekeeping note

Working-process feedback captured this session (memory `[[feedback-background-process-cleanup]]`): kill background shells/tasks via `TaskStop` as soon as they're moot — don't leave phantom/hung shells lingering. (A stuck `git credential fill` from early token retrieval lingered until the user flagged it.)

---

## [2026-05-25] Frontend skeletons confirmed + design kickoff decisions

Both Nuxt projects now exist under `www/` (created by the user), each a clean **Nuxt 4.4.6** skeleton (Vue 3.5.34, vue-router 5, bare `app/app.vue`, no pages/components/stores/modules/extra deps yet) with its own `.git` (nothing committed). Each carries a frontend-scoped `CLAUDE.md` setting a **web-designer/frontend persona** + a "DrymHome" design-proposal seed (logo, design system, responsive wireframes desktop+mobile). These instructions *complement* — do not override — the planning we did backend-side; they scope the type of work over there (design/frontend).

- **Design inspiration per app:** client `drim-home-fo` → **Etsy** (consumer marketplace feel); admin `drim-home-fo-admin` → **TailAdmin** (dashboard template).

### Decisions confirmed this session

1. **Public brand name = `DrymHome`** (with a *y*), per the frontend docs. The backend repo/slug stays `drim-home` as the internal name — no backend rename. All user-facing copy, logo, and wordmark use **DrymHome**.
2. **Client app (`drim-home-fo`) is designed first** — it's the public product (renters + agents), carries the core value prop, and establishes the brand identity the admin app can later borrow. Admin app follows.
3. **Fixed the client app's filename typo** `CLAUD.md` → `CLAUDE.md` (so Claude Code auto-loads it in that folder; content unchanged). Admin app was already correct.

### Next: client-app wireframes (design-first step 1)

Per the design-first workflow (wireframes → mockups → design system → user validation → integration), the immediate next step is to agree the **client-app screen inventory / sitemap** (derived from the backend feature set + the onboarding flows already designed), then wireframe screen-by-screen. **No API integration until designs for the client app are validated.** Carry-forward API-contract notes (422/403 status codes; no embedded-user contact PII — contact is chat-only) apply only at the later integration stage.

Backend branch `feature/profile-update`, PR #1 open + CI green, untouched this session.

---

## [2026-05-25] Client-app wireframes — kickoff + Variant A locked

Began the design-first work for `drim-home-fo`. Built an HTML/CSS wireframe kit under `drim-home-fo/design/wireframes/` (kept out of `app/` so it never touches the Nuxt build): shared `assets/wf.css` owns the whole grayscale convention; `index.html` is the sitemap hub + progress tracker for all 25 screens.

### Decisions confirmed

- **Wireframe medium:** rendered grayscale **HTML/CSS** pages (no color/branding until mockup stage), responsive, clickable, version-controlled. Grayscale convention approved.
- **Annotations kept:** the yellow `✎ NOTE` callouts (each ties a screen to a real built backend behavior) stay.
- **Layout orientation = Variant A** (classic split: top nav + results list + sticky map). The user reviewed four rendered orientations (A split / B map-first / C Etsy grid / D sidebar app — see `design/wireframes/layouts/compare.html`) and chose to stick with the Variant A search page wired in `index.html` (`public/search.html`). The B/C/D explorations remain on disk as reference but are not the chosen direction.
- **Responsiveness = Tailwind breakpoints** (NEW durable rule — memory `[[feedback-responsive-tailwind-breakpoints]]`): every screen must be verified at `<sm`/`sm`/`md`/`lg`/`xl`/`2xl`. The kit's single 860px cutoff was refactored to Tailwind-aligned media queries + utilities (`.hide-mobile`/`.hide-md`/`.hide-lg`/`.mobile-only`).

### Search page (`public/search.html`) refinements applied

1. `<sm` (<640): the in-nav search bar relocates to its own row **below the nav, above the sticky filter bar** (`.nav-search` hidden, `.sub-search` shown).
2. Removed the gap above the sticky filter bar — it now pins flush under the wf chrome via `top:var(--wf-bar-h)` (was `top:62px`, which assumed a sticky nav and left an empty strip).
3. Filter bar is now **semi-transparent** (`rgba(255,255,255,.72)` + backdrop blur) so list content scrolls visibly behind it when pinned.
4. Map column shows only at `lg`+; below that it's hidden and a `🗺 Map` toggle chip appears; cards stack at `<sm`.

### Next

Roll out the remaining 23 screens against this kit + Variant A shell, starting with the rest of the public funnel (listing detail, agent profile, auth). Verify each at all six Tailwind breakpoints.

### Update — public funnel complete (5/5)

All five **public** screens are now built under `design/wireframes/public/`: `landing`, `search`, `listing-detail`, `agent-profile`, `auth`. Each verified responsive across `<sm`/`sm`/`md`/`lg`/`xl`/`2xl`. Notable per-screen patterns:
- **listing-detail**: 2-col (content + sticky escrow/agent booking card) at `lg`+, single column below; photo gallery (hero + thumb column) stacks to hero + 3-col thumb row `<md`; key-facts/conditions grids step down via kit `cols-4`/`cols-3`. Surfaces escrow (3,000 FCFA, 48h silence=consent), resident-backed condition badges, report-listing.
- **agent-profile**: header (avatar+info+CTA) stacks `<md`; stats `cols-4`; portfolio grid 3→2→1; verified/trust/response-time signals.
- **auth**: split brand panel + social-auth card at `lg`+, brand panel drops `<lg` with the card centered (in-card logo shows `<lg` to fill the gap); Google/Facebook/Apple + renter|agent role toggle; notes social-only launch, deferred phone OTP, later CNI+selfie.

Search-page interaction refinements this session also: filter chips switched to **horizontal scroll** (`flex-wrap:nowrap; overflow-x:auto`) at `<sm` per user (after trying flex-wrap then grid auto-fill); fixed a specificity bug where `.row.wrap-row` (2 classes) beat the single-class override — now scoped under `.filterbar`.

The `index.html` hub marks all 5 public screens Built. **Remaining: 20 screens** (onboarding ×5, renter ×6, agent ×4, shared ×4 — note shared "Report + dispute" may merge as contextual modals). Next batch likely onboarding or the authed shell.

### Correction — escrow leak scrubbed from wireframes (2026-05-25)

User flagged an obsolete **escrow** note on `listing-detail`. Root cause: screen content was derived from the **pre-pivot MVP-scope sections of this file (2026-04-02/03)** where visit-fee escrow was core — the **2026-05-15 Pure SaaS pivot** ([[project-regulatory-posture]]) was not applied when building the wireframes. Escrow/visit-fee-holding language had leaked into **6 places** (listing-detail booking card, landing hero + pillar, auth pillar, search unverified-card + note, agent-profile note) plus the index sitemap descs. All scrubbed:
- Visit fee is now framed as **off-platform / informational** ("Agent's visit fee · paid directly to the agent (mobile money / cash)"). DrymHome never handles payments.
- Anti-scam framing is **reputation-based** everywhere: verified IDs, trust scores, reviews, no-show penalties, reports.
- Booking still happens on-platform (for no-show/reputation tracking), gated by identity verification — just no money held.
- Verified grep confirms zero `escrow|silence|held|48h|visit fees protected` remain.

**Lesson recorded in memory:** design/UI copy (not just code) must reflect Pure SaaS; the pre-2026-05-15 scope text in this file is stale on money-handling and must be reframed before use.

### Authed shell settled (2026-05-25) — Variant A: top bar + sidebar / bottom-tabs

Before building the dashboards, locked the **authenticated shell** that all ~14 logged-in screens reuse. User chose **Variant A**: a global top bar (logo · global search · 🔔 notifications · avatar menu) consistent with the public Variant A pages, plus a primary nav that is **responsive in three states**:
- **`lg`+ (≥1024):** full left sidebar (icon + label).
- **`md` (768–1023):** sidebar collapses to an **icon-only rail** (64px).
- **`<md` (<768):** sidebar hidden, **fixed bottom tab bar** (native-app feel — fits the PWA-first, mobile-dominant audience).

Shell styles live in `wf.css` (`.appbar`, `.appshell`, `.appside`, `.appmain`, `.navitem`, `.apptabs`, `.role-chip`) so every authed page reuses them; markup skeleton is copied per page (static HTML, no templating). Decisions baked in:
- **Role-aware:** sidebar renders the active role's items; a `role-chip` ("🏠 Renter ▾") header acts as a **role switcher shown only for dual-role accounts** (backend allows multiple roles/user). Agent screens swap the nav items.
- **Verification nudge** is a `note` banner at the top of content ("Verify your identity to unlock reviews, map insights, visit booking").
- **No money anywhere** — the dashboard's visit section reiterates visits are tracked for accountability (no-show → trust), fee arranged directly with the agent.

Built **`renter/dashboard.html`** as the canonical shell template + first renter screen (verify nudge, quick stats `cols-4`, saved searches w/ alert toggles, recently-saved `cols-3`, upcoming visits). Verified across all six breakpoints. Hub marks it Built. **Next authed screens reuse this exact shell** — swap `.appmain` content + active nav item (+ agent nav set for agent screens).

---

## ▶️ RESUME POINT — next session (2026-05-25 EOD)

**Where we are:** Client-app (`drim-home-fo`) wireframing, design-first phase. **6 of 25 screens built**, all grayscale HTML/CSS in `drim-home-fo/design/wireframes/`, verified across all six Tailwind breakpoints. Backend untouched (PR #1 open + CI green).

**Built:** public — `landing`, `search`, `listing-detail`, `agent-profile`, `auth`; renter — `dashboard` (= the authed-shell template).

**Foundations locked (don't re-litigate):**
- Brand **DrymHome**; grayscale wireframes; `✎ NOTE` annotations kept.
- Layout **Variant A** (top nav + list + sticky map).
- Authed shell **Variant A** (top bar + sidebar `lg` → icon-rail `md` → bottom-tabs `<md`); styles in `wf.css`; template = `renter/dashboard.html`.
- Tailwind breakpoints are the responsive system (kit refactored); verify every screen at `<sm/sm/md/lg/xl/2xl`.
- **Pure SaaS** copy discipline (no escrow/wallet — reputation + off-platform fees). Pre-2026-05-15 scope text here is stale on money; reframe before reuse.

**Next up (agreed direction): finish the RENTER set** reusing the authed shell — `Saved`, `Visit bookings list`, `Visit detail` (confirm/no-show, reputation, no money), `Leave review`, `Subscription / upgrade`, `Billing & receipts` (subscription payments only, no wallet). Then the **agent set** (define the agent nav set once: dashboard, listing management, visit requests, subscription) → onboarding ×5 → shared ×4 (chat, notifications, settings; report/dispute likely contextual modals). Then the **admin app** (`drim-home-fo-admin`).

**How to resume:** open `drim-home-fo/design/wireframes/index.html` to see the hub/progress; copy the shell skeleton from `renter/dashboard.html`, swap `.appmain` content + active nav item. Memory: [[project-frontend-architecture]] has the durable decisions.

---

## 2026-07-07 — Tooling fix: Laravel Boost MCP connection timeout (not a code change)

**Symptom:** `/mcp` reconnect failed — `MCP server "laravel-boost" connection timed out after 30000ms`.

**Diagnosis (systematic-debugging, evidence-based):** The server is **healthy**. `php artisan boost:mcp` (from `.mcp.json`) boots Laravel 13.3.0 cleanly and completes the MCP `initialize` handshake in **~0.8–1.1s** — including under a faithful Node `child_process.spawn` repro with stdin held open (924ms), i.e. exactly how Claude Code launches it. `php` resolves to the same Laragon PHP 8.4.19 in both Git Bash and Windows; no competing binary; no hung processes.

**Root cause = intermittent cold-start contention** (connection logs: 8 OK / 4 timeouts across 07-02→07-07). At Claude Code session launch, `boost:mcp` does a full framework boot (hundreds of `vendor/` reads) while ~10 MCP servers spawn concurrently, on Windows with Defender scanning php.exe on a cold file cache. Occasionally the boot exceeds the **default 30s** handshake window and gets killed → clean timeout, no stderr (a spawn/PATH error would fail fast, not hang 30s).

**Fix applied:** added `"env": { "MCP_TIMEOUT": "120000" }` to `.claude/settings.local.json` (raises the handshake window 30s→120s). JSON validated; existing permissions (31 rules) + notification hook preserved. **Requires a Claude Code restart to take effect.**

**✅ POST-RESTART VERIFICATION DONE (2026-07-07):** after restart, `laravel-boost` connected cleanly — `application-info` returned in a normal window (PHP 8.4, Laravel 13.3.0, Boost v2.4.1, MCP v0.6.5), no timeout. The `MCP_TIMEOUT=120000` fix holds. If timeouts ever recur, the escalation path stands: Windows Defender exclusion for `D:\laragon` (biggest boot speedup), remove the dormant duplicate `laravel-boost` marketplace plugin (last used 07-02, redundant with project `.mcp.json`), and/or `php artisan config:cache`; global fallback `setx MCP_TIMEOUT 120000`. Memory: [[project_mcp_boost_timeout_fix]].

---

## 2026-07-07 — Full backend audit (codebase-audit skill) — ✅ COMPLETE

**✅ RESUMED & COMPLETED (2026-07-07):** re-ran Security + Quality (Opus 4.8), verified every High finding against source, consolidated all four domains into root **`AUDIT.md`**. Result: **59 findings** (0 Critical, 13 High, 18 Medium, 19 Low, 9 Info; ~55 unique after dedup). No exploitable Critical in app code; app-layer authz model is sound. Top risks: (1) 24 dependency advisories incl. scramble RCE + pre-auth Laravel CRLF — one batched `composer update` + constraint pins fixes most; (2) recurring check-then-act concurrency across grants/KYC/booking/dispute/last-admin (QUAL-2/3/4/5/6) — uniform fix = unique indexes + transactional locks + post-lock re-validation; (3) IDOR in `ChatService::createConversation` (QUAL-1, party check after duplicate short-circuit). Perf: N+1 on every listing list (HIGH-1) + missing geo-fence index (HIGH-2). Fix order = 4 waves in AUDIT.md (deps → data-integrity → authz → perf → dead-code/docs). **No fixes applied** — findings feed the issue tracker. Full detail: `AUDIT.md` + `plan/audit/{security,performance,gap,quality}-findings.md`. Historical pause context below.

---

### (historical) pause checkpoint — superseded by the completion note above

**Task:** Complete project audit / code review / test of the **Laravel backend only** (frontends skipped — still bare wireframe skeletons). Scope: security (incl. dependencies/packages), dead code, unreachable code, performance, gaps. Directive: meticulous, dig deep. Model: **Opus 4.8** (see cost lesson below). Findings feed a GitHub issue tracker — **do NOT apply fixes** unless asked.

**Method:** `codebase-audit` skill — fan out parallel domain agents (security / performance / gap / quality-deadcode) → each writes findings incrementally to `plan/audit/<domain>-findings.md` with a status marker → consolidate to root `AUDIT.md` → report. Per user: keep parallel agents but **track progress + support cross-account resume** (if this account's tokens run out, another account resumes from the banked files).

**Resilience pattern (how to resume):** each findings file starts with `<!-- AUDIT-STATUS: IN_PROGRESS -->` and the agent flips/appends `<!-- AUDIT-STATUS: COMPLETE -->` when done. **Resume protocol:** `glob plan/audit/*.md`, and **re-run any domain whose file lacks a `COMPLETE` marker.**

**💡 Cost lesson (do not repeat):** the first fan-out used **4 parallel Fable-5 deep-dive agents → instantly exhausted the account session limit**, all died before writing anything. Fable-5 deep dives are too token-hungry to run 4-wide. **Opus 4.8 is the sustainable model** for this audit. Combined with incremental writes, partial progress always survives an interruption.

### Verified baseline (banked)
- **Pint:** clean. **Tests:** 577 passed / 1577 assertions green. `composer audit`: folded into the (to-be-re-run) security agent.

### Domain status
| Domain | File | Status | Notes |
|---|---|---|---|
| Gap / contract | `plan/audit/gap-findings.md` | ✅ COMPLETE | 8 findings |
| Performance | `plan/audit/performance-findings.md` | ✅ COMPLETE | 12 findings (2 High) |
| Security + deps | `plan/audit/security-findings.md` | ⏸️ RE-RUN | agent killed just before final write |
| Quality / dead code | `plan/audit/quality-findings.md` | ⏸️ RE-RUN | agent hit session limit mid-run |

### Banked findings — Gap (COMPLETE)
Verdict: backend strong; all 13 contracts implemented; Pure-SaaS pivot applied cleanly. Key items:
- **F3 (Medium):** `IssueGrantOnProfileCompleted` + `IssueGrantOnReviewSubmitted` call `issueForAction('profile_completed')` / `('reviews_count_5')`, but `PromotionalCampaignSeeder` only seeds an `identity_verified` campaign → those two actions **grant nothing silently** (`reviews_count_5` is also undocumented).
- **F2:** dead `auto_released_at` column on `visits` — still `@property` / `#[Fillable]` / cast in `Visit.php`, never read or written (escrow remnant).
- **F1:** `config/scramble.php:32` still advertises "Escrow-protected visits" (stale copy).
- **F4:** `regulatory_decisions.md` lacks a superseded/stale banner. **F5/F6:** `strategy.md` stale wallet/escrow schema + names unbuilt middleware. **F7/F8:** Info.

### Banked findings — Performance (COMPLETE)
12 findings (2 High, 5 Med, 4 Low, 1 Info):
- **HIGH-1:** `MarketActivityResource.php:21` unconditionally `loadMissing(['currency','country'])`, but **5 list queries don't eager-load** → N+1: `ListingService::search:92`, `ListingController::myListings:110`, `VisitService::listForUser:186`, `ChatService::listConversations:99`, `SavedListingController::index:27`.
- **HIGH-2:** `market_activities.country_id` unindexed + missing `(country_id,status,created_at)` composite (PG `foreignId()->constrained()` does **not** auto-index).
- **MED:** `conversation_participants.user_id` unindexed (MED-1); referral-pair no unique constraint → double-grant race (MED-2); `processOverdue` / `CheckExpiringSubscriptions` no chunking + sync notifications, one inside a `lockForUpdate` txn (MED-3); admin metrics ~12 uncached aggregates (MED-4); admin user-search leading-wildcard ILIKE (MED-5).
- Verified-healthy: CinetPay webhook verifies HTTP before opening lock txn; `PlatformSettingService`/GeoIP cached; `FeatureGateService` memoized; `VisitService::listForUser` uses `withCount`; `EnsureRole` preloads roles.

### ▶️ On resume — do exactly this
1. Re-run **Security** domain agent (Opus 4.8, incremental writes to `plan/audit/security-findings.md`, flip marker to COMPLETE). Fold in `composer audit` + transitive `symfony/http-kernel` version check (where the prior agent stopped).
2. Re-run **Quality / dead-code** domain agent (Opus 4.8, incremental writes). Prior agent stopped mid-check of `MediaService` (primary-flag race, cross-property authz) + `ReportController` target resolution.
3. **Verify** every Critical/High finding against actual code (mandatory spot-check).
4. **Consolidate** all four domains → root `AUDIT.md` (GitHub-issue format, Critical→Info) + severity×category table, top-3 risks, suggested fix order. **Do NOT apply fixes** unless asked.

Memory: [[project_backend_audit_2026_07]].

---

## 2026-07-07 — Audit remediation (fixes) — Waves 0 & 1 shipped

Audit is fully complete (above). Findings were filed as **GitHub issues #2–#60 + tracking epic #61** and are being fixed in **waves**, each a dedicated branch off `feature/profile-update` with its own PR (base `feature/profile-update`, independent of one another so they review cleanly):

- **Wave 0 — dependency refresh** (#2–#9): `fix/wave-0-dependency-refresh` (`ffab170`), **PR #63**. `composer update` (framework 13.3→13.19, symfony 8.0→8.1, guzzle/psr7, phpseclib, scramble) + pinned the two `*` constraints. **`composer audit` 24 advisories → 0**, 577 tests green. Friction: Windows Defender/Search-Indexer vendor-lock during `composer install` — recovered by retrying until it converges (see memory [[project_windows_composer_lock]]).
- **Wave 1 — concurrency / data-integrity** (#10–#18): `fix/wave-1-concurrency` (`b335c38`), **PR #64**. One migration adds **7 PostgreSQL partial unique indexes** (grants ×3, KYC, booking, media, conversation) + race-safe service code (transactional issuance + catch-unique-violation; `confirm()` post-lock status re-check blocking DISPUTED→COMPLETED; `stripRole` admin-set lock; `book()` renter-row lock). **10 new regression tests; 587 tests green**, Pint clean. All 9 issues closed; epic **17/59**.

**Waves remaining:** 2 authz+hardening (#19–#28, incl. QUAL-1 IDOR `createConversation` reorder — deliberately deferred here), 3 performance (#29–#38), 4 dead-code/docs (#39–#60).

### ⚠️ Design note — Wave-1 partial indexes hardcode enum strings (keep in sync)

The Wave-1 migration's partial unique indexes embed enum **string values** in raw SQL, and Postgres has no knowledge of the PHP enums. Most likely to bite: `visits_renter_listing_active_unique` on `(renter_id, market_activity_id) WHERE status NOT IN ('cancelled','completed','expired')` — the "active" set is the complement (pending/scheduled/disputed) and mirrors `VisitService::assertBookable`. **If a new `VisitStatus` is added and it is terminal, it must be added to BOTH that index's `WHERE NOT IN` (new migration) AND `assertBookable`'s `whereNotIn`**, or renters get wrongly blocked from re-booking. Same coupling for the `user_grants` (`source <> 'referral'`) and `identity_verifications` (`status = 'approved'`) indexes vs their enums. Captured in memory [[project_visits_active_index_invariant]]. Not yet an in-code comment near the enums — candidate follow-up.

---

## 2026-07-24 — Merge train unblocked (Waves 0 & 1 merged to `main`) + CI hardening

Picked up a status review that surfaced a silent, two-month verification gap. Three finished PRs — **#62** (audit docs), **#63** (Wave 0), **#64** (Wave 1) — had been open since 2026-07-07 with **zero CI runs**, because all three targeted `feature/profile-update` as their base while the workflow only triggered on `pull_request: branches: [main]`.

### Why it was invisible

A base-branch filter that doesn't match produces **no check runs at all** — not a failure, not "pending", just an empty `statusCheckRollup`. Nothing on the PR page signals that verification was skipped. "Waves 0 and 1 done, 587 tests green" was true *locally* and had never been reproduced in CI.

Compounding factors:
- `feature/profile-update` had already merged to `main` via PR #1 on 2026-05-25, then collected 4 more doc commits that never returned to `main` — so the stack sat on a merged, diverged branch.
- Wave 0 and Wave 1 were **siblings, not stacked**: Wave 1 had never been exercised against Wave 0's upgraded dependency tree.
- Local `main` was stale at `784b10d` **with no upstream tracking** at all.

### How it was fixed (no history rewrite)

A rebase was considered and **rejected**: `git merge-tree --write-tree` proved all three branches merged into `main` conflict-free, so retarget-and-merge reached the identical end state without rewriting 6 SHAs or force-pushing — and without orphaning the base the other two branches sat on.

Order was load-bearing. Merging #62 first pulled the shared base into `main`, collapsing #63 and #64 to one unique commit each. Then Wave 0 before Wave 1: because Actions checks out `refs/pull/N/merge` (the *result* of merging head into base), CI on #64 automatically exercised Wave 1 **against** the upgraded dependencies — closing the untested-combination gap for free.

Retargeting alone did **not** wake CI: `on: pull_request:` with no `types:` defaults to `[opened, synchronize, reopened]`, and a base change fires `edited`. `gh pr close && gh pr reopen` triggered runs with no empty commit and no rewrite.

### Result

| PR | Merge | CI |
|---|---|---|
| #62 audit docs | `b982189` | lint 30s / tests 3m9s — 577 passed |
| #63 Wave 0 | `0f5b72f` | lint 29s / tests 2m32s — 577 passed |
| #64 Wave 1 | `c1ced5b` | lint 32s / tests 2m31s — **587 passed / 1591 assertions** |

`main` post-merge run green at **587 passed**. Zero open PRs. All four merged branches deleted from the remote, including the `feature/profile-update` trap. Local `main` now tracks `origin/main`.

### CI hardening (branch `chore/ci-hardening`)

- Dropped `branches: [main]` from the `pull_request` trigger — **every** PR now gets CI regardless of base. This is the real fix.
- `actions/checkout@v4` → `@v7`, `ramsey/composer-install@v3` → `@v4`. Both were on Node 20, force-migrated by GitHub to Node 24 on **2026-06-02** — the dated follow-up logged back on 2026-05-25 had come due and every run since was emitting deprecation annotations. `composer-install@v4` covers the transitive `actions/cache` half. Verified by comparing annotations: present on the last `main` run, absent after the bump.

#### Tried and reverted — an `edited` re-trigger for retargets

Worth recording because the reasoning is non-obvious. Adding `edited` to `types` would make a retarget re-verify the PR. Testing it on PR #65 killed the idea:

- `edited` fires on **any** PR edit including title/body, so it needs a job-level `if` to avoid a full run per description tweak. The guard works (both jobs skip, zero compute) — **but a skipped job still publishes a check run under the same name**, and GitHub surfaces the latest check run per name. The skipped `tests`/`lint` overwrote the real green ones and the PR displayed "skipping" for checks that had actually passed. That is the *same* misleading-signal failure mode as the original incident, so the cure was worse than the disease.
- Separately, concurrency is evaluated at the run level *before* the job `if`, so with a shared group and `cancel-in-progress` a mid-run title edit cancelled the real verification. Isolating the group fixed that, but couldn't fix the check-run masking.

**Residual gap accepted:** retargeting leaves checks describing the old merge result — after a base change, push a commit or close/reopen the PR. Documented in the workflow header. Much narrower than the original hole, since no PR can skip CI at open time any more.
- Backfilled the **devLog + prodLog entries for Waves 0 and 1**, which had only ever been recorded here in context.md.

### ⚠️ Surfaced while writing prodLog — Wave-1 migration is not production-safe as written

`2026_07_07_120000_add_wave1_concurrency_constraints.php` issues plain `CREATE UNIQUE INDEX` with **no pre-deduplication pass** and **without `CONCURRENTLY`**. On a populated database: any pre-existing violating rows make the statement fail and abort the migration partway (some indexes created, some not), and each build takes an `ACCESS EXCLUSIVE` lock blocking writes. Harmless on today's unlaunched DB; a landmine at launch. Recorded in prodLog with the pre-deploy duplicate check. **Candidate follow-up before first production deploy.**

### Backlog state

Epic #61 at **17/59**; 43 issues open. Waves remaining: **2** authz+hardening (#19–#28 — includes **#19 QUAL-1**, the IDOR in `ChatService::createConversation` and the only open `sev:high` security finding), **3** performance (#29–#38, incl. HIGH-1 N+1 and HIGH-2 missing composite index), **4** dead-code/docs (#39–#60). Frontend still unstarted and still blocked on the two Nuxt project folders.

New memory: `[[project_ci_pr_base_trap]]`.

---

## 2026-07-24 — Wave 2 begun: #19, #20, #21 shipped (chat authorization)

Three findings closed, two PRs, both merged with CI green. Epic #61 moves **17/59 → 20/59**; 40 issues open. `main` tip `a1c90e1`, **595 tests / 1611 assertions**.

### #19 [QUAL-1] — IDOR in `createConversation` (`818d571`, PR #66, merge `3f88ddd`)

The only `sev:high` **security** finding in the backlog. The `visit_id` branch ran its duplicate-conversation short-circuit *before* the party check, so when a conversation already existed any authenticated caller holding the visit UUID received it with `participants.user` + `latestMessage` eager-loaded. `POST /conversations` has no policy, so the service was the only gate. The leak was bounded to the envelope — `ensureParticipant` still blocked the thread — but it was a real IDOR. The `market_activity_id` branch was never affected because its existence check is already participation-scoped; that asymmetry is what exposed it.

**Fix:** move the party check above the short-circuit. One-line reorder.

**Deliberately shipped only half the audit's recommendation.** It also advised scoping the visit lookup with `whereHas('participants', user_id)`. With the party check first, the only callers reaching the lookup are the renter and agent — exactly who is entitled to the conversation — so the scoping buys no security. It *would* add a failure mode: `ConversationParticipant` soft-deletes, so a party whose participant row was trashed would get `$existing = null`, fall through to `create`, trip the Wave-1 `conversations_visit_unique` index, and receive their result via the `UniqueConstraintViolationException` catch block. Routing a normal read through an exception is worse than the redundancy is worth.

### #20 [SEC-10] + #21 [QUAL-15] — typing broadcast unauthorized (`bb849e6`, PR #67, merge `a1c90e1`)

One defect filed from both the security and quality passes. `ConversationController::typing()` fired `TypingStarted`/`TypingStopped` with no participation check while every sibling action routes through `ChatService::ensureParticipant` — allowing indicator spoofing at real participants plus a conversation-existence oracle. Correctly rated low: no data disclosure, and `routes/channels.php` always gated delivery.

**The audit's literal fix was unreachable** — it says "call `ChatService::ensureParticipant()` at the top of `typing()`", but that method is **private**, and the 2026-05 D3 item deliberately made it so. Widening it for one caller would undo that work.

The real defect underneath was architectural: `typing()` reached *around* the service to fire events itself. Moved the broadcast into `ChatService::broadcastTyping(Conversation, User, bool)`, which calls `ensureParticipant` first — closing the authz hole and the inconsistency together, with no visibility, route, or response-shape change.

**Small behaviour clarification:** a user who *left* a conversation (soft-deleted participant row) now gets 403 on `/typing`, consistent with every other conversation endpoint. Pinned by test and noted in prodLog.

### Process notes

- **TDD throughout, red verified before any production code.** #19's outsider received **201 with the full envelope**; all three of #20/#21's non-participant cases returned **200**. 8 tests added total (3 + 5); `ChatBroadcastTest` previously had no typing coverage at all.
- **`Closes #20 and #21` only auto-closed #20.** GitHub binds the closing keyword to the next number only — it needs `Closes #20, closes #21`. #21 was closed by hand with a cross-reference. Relevant again for Wave 4, which has the #40/#41/#42 triple.
- The hardened CI trigger was confirmed working: both PRs got checks reported at open time, on a non-`main`-filtered `pull_request` event.

### Wave 2 remaining — #22–#28

`#22` `Profile.fillable` mass-assignment · `#23` login timing enumeration · `#24` per-IP-only brute force · `#25` self-service agent role · `#26` wildcard Sanctum abilities · `#27` CORS wildcards · `#28` `APP_DEBUG=true` in `.env.example`.

The two genuine code changes are **#22** and **#24** (which pairs naturally with #23 — same auth path). #26–#28 are config hardening and could land as one commit.

---

## 2026-07-24 — Correction: the frontend is NOT unstarted

An earlier status summary in this session said the frontend was "still blocked on the two Nuxt project folders". **That was wrong** — it came from reading the 2026-05-25 entries above, which were written mid-decision and never updated. Verified against the filesystem today:

- **`www/drim-home-fo`** — Nuxt **4.4.6**, exists, with `design/wireframes/` populated: `index.html` hub, 5 public screens (`landing`, `search`, `listing-detail`, `agent-profile`, `auth`), `renter/dashboard.html`, and 4 rejected layout explorations under `layouts/` (`compare`, `search-b-map-first`, `search-c-grid`, `search-d-sidebar`). **6 of 25 screens built**, matching `[[project_frontend_architecture]]`.
- **`www/drim-home-fo-admin`** — Nuxt **4.4.6**, scaffolded only, no `design/` directory yet. Designed second, per the confirmed sequence.

### ⚠️ Both frontend repos have `.git` but **zero commits**

Every wireframe is untracked. `git status` in each shows only `??` entries. That directly contradicts the standing version-control discipline (`[[feedback_version_control]]` — use git from the start, commit after every completed task), and it means ~6 screens of design work exists only as unversioned working-tree files on one machine.

**Recommended before any further frontend work:** make an initial commit in each repo. Neither has a remote, so that decision is open too.

---

## 2026-07-24 — Wave 2 continued: #22, #23, #24 shipped (mass assignment + auth hardening)

Three more findings closed across two PRs, both merged with CI green. Epic #61 **20/59 → 23/59**; 37 issues open. `main` tip `fe9049f`, **610 tests / 1661 assertions**.

### #22 [SEC-11] — `Profile.status` + `country_id` were mass-assignable (`c9e1bac`, PR #69, merge `af35351`)

`profiles.status` drives suspension (`EnsureActiveAccount` / `User::isSuspended`); `country_id` drives the listing geo-fence. Both sat in the `#[Fillable]` attribute, shielded only by `UpdateProfileRequest` omitting them from its rules. Nothing was exploitable as shipped — this closed a *latent* surface, where any future path filling a Profile from less-filtered data would let a user self-lift a suspension or move between country scopes.

**The part the finding understated.** Two docblocks already asserted the guard existed — `ProfileService::update` ("status, country, and referral_code are intentionally excluded from the Fillable set") and `UpdateProfileRequest` ("status, country_id and referral_code are deliberately absent") — while the attribute listed both. Only `referral_code` was genuinely excluded. The intent had been reasoned through, written down, and never implemented, so the comments actively misled anyone auditing the model. That is worse than a silent gap: it stops the reader looking. Both statements are now true.

Removed both keys from `#[Fillable]`; the four legitimate writers force-write (`UserModerationService::suspend`/`reactivate` → `forceFill()->save()`, `AuthService::register` + `SocialAuthService` → `forceCreate()`). Factories needed nothing — Laravel runs them inside `Model::unguarded()`.

Six existing fixtures across three admin test files used `profile->update(['status' => …])` as *setup* and failed the moment the guard landed — the guard proving itself. They now use the same `forceFill` path; assertions untouched.

**Convention this sets:** these columns are write-only through explicit privileged paths. Any future admin tool, importer, or seeder must force-write deliberately. More broadly — a form request's whitelist is not sufficient as the only guard on a security-critical column.

### #23 [SEC-9] + #24 [SEC-12] — login timing leak + brute-force budgets (`c381e57`, PR #70, merge `fe9049f`)

`login()` tested `! $user || ! Hash::check(...)`. `||` short-circuits, so an unknown email skipped the deliberately-slow bcrypt compare and answered measurably faster than a registered one — identical JSON, different clock, enough to enumerate accounts.

**Two traps in the obvious fix:**

1. **`?? ''` is not a fix.** `password_verify()` rejects an empty or malformed hash immediately without doing any work, so comparing against `''` is exactly as fast as skipping. The fallback must be a real digest.
2. **Social-only accounts leaked identically.** `User.password` is `string|null` and those rows hit the same path — the finding only names the unknown-email case.

**Why the placeholder digest is a constant, not `Hash::make()` output.** Bcrypt bakes the work factor into the digest and `password_verify` reads cost from the hash rather than config, while `BCRYPT_ROUNDS` is **12** in `.env.example` and **4** in `phpunit.xml`. Generating it at runtime would make the placeholder path *cheaper* than real users' stored hashes in any lower-rounds environment, reopening a smaller version of the same leak. Its docblock says to regenerate if 12 ever moves.

**Brute force — four layers** (numbers confirmed with the user):

| Layer | Limit | Catches |
|---|---|---|
| `login` per (email + IP) | 5/min | ordinary brute force |
| `login` per IP | 20/min | spraying many accounts from one source |
| per-account, failed-only (in `AuthService`) | 10 per 15 min | distributed attack on **one** account — the only layer that sees it |
| `register` | 5/min per IP | bulk signup, on its own budget |

**Accepted tradeoff, decided with the user:** the per-account counter lets an attacker burn a targeted account's budget and slow that user up to 15 minutes. It is a backoff, not a lockout — only failures count, a success calls `RateLimiter::clear`, and 10 is far above realistic human error. Omitting it would leave exactly the gap the finding names. Support note in prodLog: "locked out with the correct password" resolves itself within 15 minutes, no admin action.

⚠️ **Client-visible:** four new 429 surfaces, one of which returns a *validation-shaped body with a 429 status* (`ValidationException::withMessages(...)->status(429)`) rather than the standard throttle response. Carry this into frontend integration alongside the existing 422/403 notes.

### Process notes

- **A test that would have proved nothing.** The first version of the #23 hash tests asserted only that `Hash::check` *was called* — and passed before the fix, because for an existing user it always ran, just with `''`. Strengthened to assert the compare receives a real bcrypt digest (`str_starts_with($hash, '$2y$')`) before implementing. Watching a test fail for the *right reason* is the whole point; a green assertion over a live bug is worse than no test.
- **`Closes #23, closes #24` auto-closed both.** The keyword-per-number form works, unlike the `Closes #20 and #21` attempt earlier today. Still relevant for Wave 4's #40/#41/#42 triple.

### Wave 2 remaining — #25–#28

**#26, #27, #28** (Sanctum wildcard abilities, CORS wildcards, `APP_DEBUG=true` in `.env.example`) are all config-only `sev:info` items and would land cleanly as one hardening commit.

**#25** (self-service agent role, no id-gate on listing publish) is **not purely a security fix** — whether agents should be admin-approved or KYC-gated at launch is a product decision, and the right code follows from that answer. Flagged for discussion before implementation rather than assumed.

---

## 2026-07-26 — Wave 2 closed out, Wave 3 half done (#26–#32)

Six findings shipped across three PRs, all merged with CI green. Epic #61 **23/59 → 30/59** — **exactly half the audit**. `main` tip `de7ad0e`, **644 tests / 1745 assertions**.

| PR | Findings | Merge |
|---|---|---|
| #72 | #26 [SEC-14], #27 [SEC-15], #28 [SEC-16] — config hardening | `5e5157e` |
| #73 | #29 [HIGH-1], #30 [HIGH-2] — listing query performance | `9beca3f` |
| #74 | #31 [MED-1], #32 [MED-3] — chat index + bounded scans | `de7ad0e` |

**No `sev:high` findings remain anywhere in the audit.** Wave 2 is complete except #25; Wave 3 has #33–#38 left.

### The pattern worth naming: three of six findings had a recommendation that was wrong for this codebase

This is now consistent enough to treat as a working assumption rather than a coincidence. The audit is reliable about *what* is broken and unreliable about *how to fix it*, because it read each finding in isolation and could not see decisions recorded elsewhere in the repo. In every case the diagnosis held and the prescription did not.

**#26 — scope Sanctum token abilities.** Rejected the scoping half. There is no `tokenCan` or `abilities:` middleware anywhere in `app/` or `routes/`, so a narrowed ability would have been an unenforced string in a database column — it would look like a control and behave like a comment. The audit's own acceptance criteria agreed ("N/A for first-party flow"). What shipped is the genuinely useful half: a non-empty `token_prefix` default so a leaked token is recognisable to secret scanners, plus the wildcard made explicit and reasoned at the mint sites.

**#29 — hide `currency`/`country` behind `whenLoaded()`.** Rejected, and applying it would have shipped a regression. Both columns are `NOT NULL`, so these are *guaranteed* fields rather than optional embeds — and the finding enumerates 5 of the **11** `MarketActivityResource` construction sites. Under `whenLoaded()` the five single-item responses (`show`, `store`, `update`, `publish`, `archive`) would have silently dropped both fields, because nothing there eager-loads them. That trades a performance bug for a contract bug, where the failure mode changes from "slow" to "a documented field vanished and no test noticed". The N+1 was killed by adding the eager loads instead — including to `show()`, which the audit did not list.

**#32 — make notification listeners `ShouldQueue`.** Rejected; **this one is an open question for the user, not a closed decision.** It reverses the explicit Phase 10 decision recorded in devLog on 2026-05-24 and contradicts the prodLog promise "no queue worker required". Production runs `QUEUE_CONNECTION=database` and nothing in `app/` implements `ShouldQueue` — the application has never queued anything — so flipping the listeners would route every notification onto a queue with no documented worker and stop delivery **silently, with no error anywhere**. It is a deployment decision, not a performance fix.

The lesson for #33–#38 and Wave 4: read the finding, verify the diagnosis, then check whether the repo already decided something about the prescription before implementing it.

### What actually shipped

**#26/#27/#28 (PR #72).** `sanctum.token_prefix` defaults to `drymh_` in config rather than an env var — a hardening measure that depends on someone remembering a variable is one that will be missing in production. Backward compatible: Sanctum hashes the prefixed string into the stored digest and re-hashes whatever the client presents, so old tokens keep authenticating. CORS methods and headers bounded; origins moved entirely to `CORS_ALLOWED_ORIGINS` so developer origins cannot ship. For #28 the `APP_DEBUG` assertion the finding asks for **already existed** in `app:verify-production-safety`, so that command gained the two checks it was missing (placeholder Reverb secret, loopback/wildcard CORS origin) instead of a duplicate boot guard.

**#29/#30 (PR #73).** Measured N+1 before the fix: adding 6 listings added 10–12 queries to each of the five list endpoints; a 100-row page cost ~200 avoidable round-trips. Fixed by eager loads at six sites. New `(country_id, status, created_at)` index for the geo-fenced browse, with column order documented in the migration because it is load-bearing.

**#31/#32 (PR #74).** `conversation_participants` had only `unique(conversation_id, user_id)`, and a btree is only searchable from its leading column — so that index served `ensureParticipant()` but could not enumerate one user's rows, and the inbox scanned a table growing with *total platform* conversations rather than the user's own. Added `(user_id, conversation_id)` + `conversations.updated_at`. Both scheduled scans moved to `chunkById(200)`, and `VisitNoShow` moved out of the `lockForUpdate` transaction so the visit row is not held while a notification is written.

`chunkById` rather than `chunk` is load-bearing in `processOverdue`: rows transition out of `SCHEDULED` as they are penalised, so offset pagination would skip them — page 2 of a set that just lost its first 200 rows is not the rows you wanted.

### On PostgreSQL, a foreign key is not an index

Two findings (#30, #31) had the same root cause: `foreignId()->constrained()` creates the constraint and nothing else, unlike MySQL/InnoDB where the engine indexes FK columns automatically. Any future FK that appears in a `WHERE` needs an explicit index. Worth a deliberate schema sweep rather than waiting for the next audit to find the third instance.

### Testing notes carried forward

- **Query-count tests assert the derivative, not the value.** Add rows; the count must not move. An absolute number breaks on every unrelated eager-load edit while proving nothing about scaling.
- **Act as `$user->fresh()` in every measured request.** Reusing one User instance memoizes `roles`/`profile` on the first request, so the second issues two fewer queries — three tests initially reported *fewer* queries with *more* rows because the comparison was measuring model warm-up. A fresh instance also mirrors production, where every request rehydrates the user.
- **`SET LOCAL enable_seqscan = off` before `EXPLAIN`** proves an index *can* serve a predicate and ordering. A bare "must not Seq Scan" assertion is meaningless on a near-empty test table, where the planner correctly prefers a sequential scan.
- **Assert the property, not the absence of a symbol.** Two CORS tests written as "the response must not contain `*`" passed against the unfixed config, because `php-cors` reflects the requested verb/header rather than emitting a star. Rewritten to assert that `TRACE` and `x-smuggled-header` are refused rather than reflected. Third instance of this trap in three sessions.
- **`Event::fake()` goes *after* factory setup.** Eloquent's own `creating`/`created` hooks ride the dispatcher it replaces, so faking first stops `HasUuid` firing and the insert dies on `null value in column "uuid"` — a database error that gives no hint an event fake caused it.
- `indexDefinitionsFor()` now lives in `tests/Pest.php`; the remaining Wave 3 index findings pin column order the same way.

### ⚠️ The pre-launch migration blocker has grown to three migrations

`2026_07_07` (Wave-1 constraints), `2026_07_26_153457` (market_activities search index) and `2026_07_26_160632` (conversation indexes) all build indexes with plain `CREATE INDEX` — no `CONCURRENTLY`, and in the Wave-1 case no pre-dedup pass either. Each takes an `ACCESS EXCLUSIVE` lock for the duration of the build.

Harmless on the current unlaunched database, which is why each was individually waved through. Collectively it is now a real pre-launch task, and it should be done as **one** piece of work rather than rediscovered a migration at a time.

### ▶️ Two decisions blocking further work

1. **#25 — the agent role.** Should agents be admin-approved, KYC-gated, or left self-service at launch? A product call; the right code follows from the answer, which is why it was never bundled with the other Wave 2 config items.
2. **Queue worker — does the deployment run one?** Unblocks the `ShouldQueue` half of #32. Worth noting the notification channel is `database` only, so the "synchronous notification I/O" the audit targets is a single cheap insert, not mail or SMS — the payoff is small and the silent-failure risk is not.

### ▶️ Resume point

**Wave 3 remaining:** #33 (~12 uncached admin aggregates), #34 (leading-wildcard `ILIKE` full scan on admin user search), #35/#36/#37 (reference-data, location-tree and map-query caching), #38 (`INFO-1` — intentional; document and close). **Wave 4** (#39–#60) is the largest and lowest-risk, and contains the #40/#41/#42 triple that is one escrow defect filed three times.

---

## 2026-07-26 (later) — Both blocking decisions answered, and #25 grew into an epic

The two questions above were taken up in order. Neither produced the answer the audit expected, and the first one turned out to be the seed of a much larger piece of work.

### #32 — the queue worker exists after all

**Answered: yes, the deployment runs a worker.** Mailtrap SMTP is configured for development; the production mail transport is still open and will be chosen on cost, deliverability into African inboxes, and bounce-webhook support.

That reverses the rejection recorded earlier today. Worth being precise about why, because the changelog now contains both the refusal and the reversal within hours of each other: **the finding never changed, its premise did.** When it was rejected, the only channel was `database` and no worker was running, so queueing meant deferring a cheap insert onto a queue nothing drained — silent non-delivery. Once a worker exists *and* mail is on the critical path, async delivery stops being an optimisation and becomes a reliability requirement.

### #25 — the answer was a redesign, not a yes/no

The initial analysis offered three options and recommended making the agent role a promotion granted after verification. **The user proposed something better**, and it superseded that recommendation wholesale:

> The agent role is granted at signup so they get a dashboard immediately and can prepare listings; **publishing** is the gated capability, cleared by admin approval and revocable independently.

Two advantages the original recommendation could not match. Onboarding no longer waits on a human review queue before an agent can do anything. And it can express *"verified agent, publishing frozen pending an investigation"* — the case that actually matters once a bad actor is already inside, whether they slipped through the checks or went bad later. Identity is a point-in-time judgment; permission to trade is an ongoing one, and they should not be the same field.

### Three things in the proposed design were already built, and would have been rebuilt

The design conversation was mostly a mapping exercise, because the proposal overlapped heavily with shipped subsystems:

| Proposed | Already exists | Verdict |
|---|---|---|
| `isVerified` boolean on the agent profile | Whole Phase 13 KYC subsystem: `identity_verifications`, private-disk uploads, admin review queue, rejection reasons, attempt caps, cooldowns, `verification_audit_logs` | **Rejected.** A boolean forks the source of truth and discards the partial unique index on `document_number_hash` — the anti-Sybil primitive that makes a ban durable. One national ID backs one approved account, forever; a boolean resets with every new email. |
| `ListingQuota` model + table | Phase 11: `features` + `plan_feature` JSONB, `FeatureGateService` with tier ordering, grants and grace | **Rejected.** Quotas *are* in the database already. The defect is that `FeatureGate::can()`/`limit()` have **zero call sites** — the paid tiers enforce nothing. A second table would leave the subscription the user actually paid for unconsulted. |
| ID images in the registration payload | Authenticated `POST /verifications` with `throttle:sensitive`, attempt cap, cooldown | **Rejected.** Registration is public; files there are an unauthenticated upload surface, and every one of those protections depends on knowing who is uploading. |
| `canPublish` flag | Nothing | **Accepted** — the best idea in the exchange, and now `profiles.publishing_enabled_at`. |
| Audit log of "all actions by all actors" | `admin_audit_logs` + `verification_audit_logs`, both append-only, admin-visible | **Scoped down** to a whitelisted security/money event set. Logging literally everything is a write on every request, unbounded growth, and the juiciest table in a breach. |

The consequence nobody had priced: **the design puts email on the critical path**, and the platform had never sent one (`MAIL_MAILER=log` in every env, no `app/Mail`, all notifications `database`-only). That is what forced the #32 answer from the product side rather than the audit side.

### PostHog and SUPERADMIN

> **Replaced on 2026-12-26:** no PostHog and no following of one person, by UUID or otherwise. Usage is counted as daily totals in our own database (#302, step 4). The paragraph on SUPERADMIN still stands.

Product analytics will be **PostHog**, kept strictly separate from the audit log — different purpose, retention, storage and audience. The audit log is forensic and stays in Postgres; analytics is behavioural, goes to a third party, and is keyed on **user UUID, never email or phone**, inheriting the PII discipline already established. Hosting region matters for data residency given the platform handles national ID documents in the CEMAC market; not yet chosen.

**SUPERADMIN** is a single account (the owner). Hired staff get ADMIN and work under it; SUPERADMIN does everything ADMIN does plus manages admin accounts, and is the sole audience for the audit log. Same `drim-home-fo-admin` frontend.

---

## 2026-07-26 (later still) — Epic #83 filed; slices 1–3 shipped

#25 was too small a container for the above, so the work was filed as **epic #83** with seven slices, and #25 cross-linked as superseded.

| Issue | Slice | Status |
|---|---|---|
| #76 | Queue worker + queued notifications (**also closed #32**) | ✅ merged `65fff29` |
| #77 | Email verification | ✅ merged `6959ba0` |
| #78 | Safe email change (pending-email pattern) | ✅ merged `7a0343d` |
| #79 | Agent registration + publishing gate (**closes #25**) | ✅ PR #87, CI green, **awaiting merge** |
| #80 | KYC extended: back-of-ID, rejection email, publishing grant | pending |
| #81 | Enforce `max_active_listings` via the existing gate | pending |
| #82 | SUPERADMIN + audit consolidation | pending |

**644 → 681 tests / 1745 → 1863 assertions.** Per-slice reasoning is in `plan/changelog/devLog.md`; deployment consequences in `prodLog.md`. The decisions that should not be re-litigated are recorded in the epic body on GitHub.

### The thread running through all three slices

Each one turned out to hinge on the same question: **where does a security property live so that it cannot be forgotten?**

- **#76** — `after_commit` went on the *queue connection*, not the notification class. (It also had to: `Illuminate\Bus\Queueable` already declares `$afterCommit`, and redeclaring it typed is a fatal trait-composition error.) A safety property every future job must remember is one that will eventually be missed.
- **#77/#78** — the verification and change links carry `sha1(email)` / `sha1(pending_email)`, re-derived from the row on use. **State changes revoke outstanding links automatically** — no token table, no revocation list, no expiry sweep. Cancelling a pending change is one column write that kills every link in flight.
- **#79** — the role became a *typed parameter* on `AuthService::register` rather than a key in the payload. The route decides, and a route cannot be forged. The clearance check then went in **two** places — `agent.approved` middleware at the route table *and* `MarketActivityPolicy::publish` — because #25's failure mode was precisely "a route group looked sufficient and was not".

### Invariants created

- **`role:agent` no longer implies vetted.** Every current and future agent capability that reaches renters must check the publishing right, not just the role.
- **Email verification ⊥ identity verification.** Changing an address must never reset KYC or revoke publishing — an agent must not lose their livelihood over a mailbox change.
- **A queue worker is now mandatory in every environment that serves users.** Without one, notifications and verification mail are never delivered, silently, and no account can be confirmed.

### Known gaps carried forward

1. **Social-only accounts cannot change their email** (`422 EMAIL_CHANGE_REQUIRES_PASSWORD`) — no password means nothing to re-authenticate against. Unblocked by a set-a-password flow for social accounts; **not yet filed.**
2. **Existing agent rows lose publishing on deploy** — `publishing_enabled_at` defaults to null with no backfill. Intentional, but it will look like a regression on the seeded test VPS.
3. ⚠️ **`FRONTEND_URL` is set to `https://drim-home.test`** (the API domain) in the local `.env`. Verification and email-change redirects land there. Must point at the Nuxt SPA before either flow works end to end.
4. The **three `CONCURRENTLY`-less index migrations** are now **five** — slices 2b and 3 each added a column, not an index, so the pre-launch blocker itself is unchanged, but re-check before the first deploy onto real data.

### ▶️ Open decision for slice 4 (#80)

**What happens to an agent's already-live listings when publishing is revoked?** Today `publish` is gated but `update` is not, because an unapproved agent only ever has drafts — so the question is moot. It stops being moot the moment #80 adds the revoke endpoint. Options: auto-archive, freeze edits, or leave live pending review. Product call, needed before #80 ships.

### ▶️ Resume point

**Next: slice 4 (#80)** — third document image (`document_back_path`), rejection email (the reason is already persisted, nothing notifies), auto-grant publishing on KYC approval via the existing `IdentityVerified` event, and admin revoke/restore with a reason through `AdminAuditService`. Worth building alongside it: upholding a report against an agent should offer "freeze publishing", which turns two half-features into one enforcement loop.

The **2026-07 audit backlog is unchanged** — Wave 3 still has #33–#38, Wave 4 still has #39–#60. Epic #83 was inserted ahead of it by the #25 decision, not instead of it.

---

## 2026-07-29 — A performance question that turned into a schema-wide finding

Slice 4 was specified and about to start when a review of the publishing take-down raised an objection: a bulk `UPDATE` moving 300–500 listings from ACTIVE to DRAFT "screams performance issues".

The specific worry was misplaced — 500 rows in one statement is single-digit milliseconds, and the bulk statement is the *fix* for the shape that actually hurts (a loop of 500 Eloquent saves: 500 round trips, 500 hydrations, 500 event dispatches, which is what audit #29 and #32 were about). But checking it properly found something else.

### `market_activities.user_id` had no index, and neither did 37 other FKs

`WHERE user_id = ?` could not be served by any index, so the take-down — and **`GET /my-listings`, on every agent dashboard load** — sequentially scanned the entire platform-wide listings table. Cost scaling with total platform listings rather than the agent's own.

A catalog sweep (`pg_constraint` left-joined against `pg_index`, checking `indkey[0]` because a btree is only searchable from its leading column) found **38 of 70 foreign keys unindexed**. Several were hot relationship loads: `messages.sender_id`, `visits.market_activity_id`, `conversations.market_activity_id`, `reviews.reviewer_id`.

**This was the third instance of the same trap**, after audit #30 and #31. The devLog note after #31 said a deliberate sweep would be cheaper than waiting for the next audit to find the third one — and the third one found itself, while sizing an unrelated feature.

### Filed as #89 + #90, both now merged

**18 indexed, 20 deliberately not.** Blanket-indexing all 38 would have been an over-correction — every index costs write throughput on each insert and update, plus storage and vacuum work. The skipped ones fall into three groups, each recorded with its reason: **bounded** reference tables where the planner prefers a sequential scan anyway, **attribution** columns (`reviewed_by`, `performed_by`) that are never predicates, and **unused** columns with no current query.

Worth recording the second reason an FK needs an index, because a query-usage audit alone misses it: **PostgreSQL scans the child table whenever a parent row is deleted or its key updated.** This project defaults to `restrictOnDelete()`, so that check runs on every parent delete — even for columns the application never filters on.

### Two standing rules came out of it

1. **Every new index migration is written `CREATE INDEX CONCURRENTLY` with `public $withinTransaction = false;`** (PostgreSQL forbids CONCURRENTLY inside a transaction; Laravel wraps PG migrations in one by default). Identical on an empty database, and it means the pre-launch rework list stays at its original three migrations instead of growing to twenty-one.
2. **The sweep query is now a test with an allowlist.** Any FK that is neither indexed nor allowlisted fails CI, and skipping one deliberately requires writing the reason down. A second assertion catches the reverse — an allowlist entry that has since gained an index is a stale justification, and stale justifications are how a list like that rots into something nobody trusts.

---

## 2026-07-29 — Slice 4 (#80) shipped in two parts. **Five of seven slices done.**

Split because the issue bundled two distinct concerns: how clearance is **granted**, and how it is **withdrawn**.

### Part A (PR #92) — the KYC path

Three changes that were all the same gap: **a decision produced a state change that nothing acted on.**

- **`document_back_path`.** A Cameroonian CNI carries different information on each face, so a reviewer seeing only the front cannot check the pair against each other. Required for a CNI, **prohibited** for a passport, which has no reverse — tying the rule to the document type keeps the review set complete without demanding an image that does not exist. The tests also caught that there was **no download route for it**, so the column would have existed with no way for a reviewer to see it.
- **`IdentityRejectedNotification`.** The reason had been persisted since Phase 13 and never delivered — the user saw a status flip with no explanation. The message adapts to whether the attempt budget is spent, so it stops inviting a resubmission the service would refuse.
- **`GrantPublishingOnIdentityVerified`.** Clearance now arrives automatically on approval, hung off the existing event rather than called from `approve()` — the convention grant issuance and the in-app notification already follow.

**The listener is scoped to the agent role, and that scoping is the whole safety of it.** Renters verify their identity too — it gates booking a visit — and at launch most verifications will be theirs. An unscoped version would have handed publishing rights to exactly the population #25 was built to withhold them from, while passing every test that only exercised agents.

### Part B (PR #93) — admin control

The take-down protocol as settled, plus the consequence that was missing from the ban path.

- Revoke **leaves live listings visible by default**; `take_down_listings` is the opt-in escalation for when leaving them up is what causes harm.
- Pulled listings go to **`DRAFT`**; `ARCHIVED` is reserved for suspension, which is terminal.
- **One `UPDATE … RETURNING uuid`** — SELECT-then-UPDATE leaves a window in which a listing is published between the read and the write, and the audit record would then be wrong about what it pulled. The metadata stores the **ids**, not just the count.
- **Visits are surfaced, never cancelled** — cancellation runs through the trust-score machinery and would penalise renters for a platform-initiated action.
- **Suspension archives live listings.** `reactivate()` does not reverse it and `restore()` does not republish: taking down is safety and automatic, putting back is a decision belonging to the agent.

**Added beyond the agreed protocol:** while publishing is revoked, ACTIVE listings become **read-only** (drafts stay editable). Otherwise an agent under investigation could rewrite the price, contact details or photos of a listing renters can still see, after a reviewer had looked at it — "leave the listings up while we review" only means something if what renters see stays what was reviewed.

### The pattern across both parts

Both halves landed on the same structural point from opposite directions. Part A's listener had to be **narrowed** so approval did not over-grant; part B's policy had to be **widened** from "do you own it" to "do you own it *and* are you still cleared". Each is a rule that was correct while an invariant held, and silently became wrong once that invariant could be violated — `active implies cleared` held only by accident of sequencing until revocation existed.

**Carry it into #81:** the quota check will make the same assumption about who can reach `publish`.

### ▶️ Resume point

**Next: slice 5 (#81)** — wire the existing `FeatureGateService` into the publish path so `max_active_listings` finally enforces something. `FeatureGate::can()`/`limit()` still have zero call sites, so the whole Phase 11 tier system currently means nothing. Decide the grace-period interaction (an expired plan in grace should probably keep existing listings live but block new publishes). Then **#82** — SUPERADMIN + audit consolidation.

Suite **644 → 706 tests / 1745 → 1929 assertions** across the epic. `main` = `2cc8f51`.

**Two threads noted but not filed:** a set-a-password flow for social accounts (they currently cannot change their email), and wiring upheld reports to offer "freeze publishing" — now cheap, since the mechanism exists.

---

## 2026-07-29 — Both threads filed, and one of them was much larger than recorded

Filed as **#95** and **#96**. Writing up the first meant checking the surrounding code, which turned up something nobody had noticed.

### ⚠️ There was no password reset flow at all (#95, shipped)

Verified: no password routes, no `Password::` broker usage anywhere in `app/`, no reset notification. The `password_reset_tokens` table existed only because Laravel's default migration creates it — scaffolding that was never wired.

**Anyone who forgot their password was permanently locked out.** No self-service path, and no admin remedy either: `UserModerationService` can suspend, reactivate and change roles, but cannot touch a password. The only fix was direct database access. At launch this would have been one of the highest-volume support requests with no answer.

The social-account thread folded into it as part 2, since both need the same machinery.

### Why this one deliberately breaks the pattern the epic had established

Slices 2, 2b and 4 all used signed URLs. **A reset link cannot.**

Those links are *idempotent* — confirming an already-confirmed address is harmless — so a signed URL that stays valid until it expires is acceptable, because replaying it does nothing. A reset link grants control of an account, and that same replayability is the vulnerability: a forwarded mail, a shared inbox, or browser history hands it to whoever reads it next. Laravel's broker stores a hashed token and **consumes it on use**, which is the property that actually matters here.

Four slices of "just do what #77 did" would have been the wrong instinct on the fifth. There is a test pinning the single-use property specifically.

The link also targets the SPA rather than the API — the earlier flows could complete themselves the moment the link opened; this one cannot, because the user still has to choose a new password.

### A correction to the issue's own text

#95 said to drop the `EMAIL_CHANGE_REQUIRES_PASSWORD` guard once this landed. **That would have reintroduced the vulnerability #78 closed.** Without a password there is still nothing to re-authenticate against, and an email change with no re-authentication is precisely the takeover the staged flow exists to prevent. The guard stays; what changed is that a way forward exists, so the message names it. A test walks the whole path — refused, set a password, change succeeds.

Other security details worth keeping: `forgot` answers identically whether or not the address has an account (and carries **no `exists` rule**, which would make validation itself an existence oracle); its own two-part limiter, per-email and per-IP, because neither budget alone sees both attack shapes and the per-email one caps how often a stranger can send mail to somebody else's inbox; a completed reset revokes every token and notifies the verified address.

---

## 2026-07-29 — Slice 5 (#81): the tier system finally enforces something

`FeatureGate::can()` and `::limit()` had **zero call sites** across `app/`. Phase 11's entire entitlement system — features, `plan_feature` JSONB values, tier resolution, grants, grace windows — was built, tested, and wired to nothing. Every paid tier enforced exactly nothing, and every agent had unlimited listings.

Checked in `ListingService::publish()` rather than the controller, so it holds for every route into publishing. Drafting stays unlimited: the quota is on what renters can see, not on what an agent may prepare.

### The free tier was unreachable, and that nearly shipped a bad outcome

`resolve()` returns `plan => null` once a plan lapses and its grace window closes, and `limit()` reports **0** for a null plan. Wiring it naively would have meant **an agent who never pays can publish nothing** — while `agent-free` sits in the database advertising five.

That is the same defect this slice exists to fix, one level up: seeded data that enforces nothing because nothing ever resolves to it.

So `ListingQuotaService` falls back to the tier-0 plan. **Applied locally rather than by changing `resolve()`**, because the Phase 11 soft-paywall contract (active → grace → null) is relied on elsewhere — `SubscriptionResource` uses it to distinguish "paid" from "granted" from "in grace". Widening it globally is a separate decision, and this way it is one line to reverse if non-paying agents should instead be hard-locked at zero. **Worth an explicit confirmation from the user.**

Grace needed no special-casing: during grace the agent keeps the lapsed plan's allowance; when grace closes they drop to free; listings already live stay live, and new publishes are blocked until they are back under the limit.

### CI caught a flake that passed locally

The first CI run failed on `property_types_name_unique`. `MarketActivityFactory` creates a `Property` per listing, each `Property` creates a `PropertyType`, and those names come from a small faker word pool with a unique index on it. A `count(50)` fixture collided.

The counts never needed to be large — every assertion only had to clear the free allowance of five. **Volume in a fixture is a cost with no assertion attached**: slower, and it recruits more of the factory graph into every test, where any unique constraint anywhere becomes a lottery. Sharing one property per group made them deterministic and faster. "Green locally" is weak evidence for anything randomised at volume.

### ▶️ Resume point

**Next and last: slice 6 (#82)** — SUPERADMIN role + audit consolidation. The largest remaining slice; plan to split it the way #80 was split. Also open: **#96** (wire upheld reports to freeze publishing) and the paused 2026-07 audit backlog (Wave 3 #33–#38, Wave 4 #39–#60).

Suite **644 → 723 tests / 1745 → 1974 assertions** across the epic. `main` = `1b5cf98`; **#98 (slice 5) is open and CI-green, awaiting merge**.

---

## 2026-07-30 — Slice 6 (#82) and the close of epic #83

Split like #80, into the role and the trail.

### Part A — the role, the hierarchy, and the guards

Target model: a single owner; hired staff hold ADMIN and work under them.

**The hierarchy lives in `User::hasRole()`.** `EnsureRole` delegates to it and every policy calls it, so one change covers all 11 admin route groups and every gate with no route edits. Granting the owner both roles was rejected — strip the admin role from that account and their access silently disappears.

Adding the hierarchy immediately created a second problem the same change had to solve. The last-administrator guard asks "does this target hold admin?", and once SuperAdmin *satisfies* admin the owner starts counting toward the real administrator set — which would let the last genuine admin be stripped while the guard reported two. Hence `hasExactRole()`. **A hierarchy is only safe once you can also ask the un-inherited question**, and the bug is silent if you only have one verb.

**The escalation is eliminated, not guarded.** The role is neither grantable nor revocable through the API, whatever an admin sends. The only door is `php artisan superadmin:designate`, which needs shell access — a different credential class from an admin login. The owner is also not an administrable target: no suspension, no role-stripping.

Nothing in the schema can enforce a single owner (a unique constraint on a pivot row for one *specific* role is not expressible), so the command upholds it — warning rather than refusing, because a deliberate handover has to stay possible.

### Part B — the trail behind the role, and opened to any actor

Separation of duties: the log records what administrators do, so administrators are not its audience. The owner's own actions are recorded too, because a trail with a hole where the most privileged account sits is not evidence.

It also stopped being admin-only. The questions asked during an incident are mostly about *accounts* — "when did this address change, and to what" is the first one, and nothing recorded it. Four account-security events now write rows with the account holder as actor.

**The most useful row is `account.email_changed`, and why is worth keeping.** The pending-email flow (#78) already made a takeover *visible* in real time through the warning mail. But if the owner missed that mail there was no way afterwards to establish what happened — the old address was simply overwritten. A `from`/`to` pair in an append-only table turns "my account was stolen" from an assertion into something verifiable and reversible. **Detection and forensics are different capabilities**, and the epic had only built the first.

`admin_id` → `actor_id`, nullable (scheduled sweeps and rate-limiter trips have no human); `admin_audit_logs` → `audit_logs`; `AdminAuditService` → `AuditService`, `AdminActionType` → `AuditAction`, `AdminAuditLog` → `AuditLog`. Mechanical churn across nine files, taken deliberately: a class called `AdminAuditService` recording user-initiated password resets is the kind of misleading name that costs the next reader an hour.

Still deliberately **not** a log of everything — that would put a write on every request, grow without bound, and produce the most sensitive table in the system. `AuditAction` is the boundary.

**Process note:** `sed` mangled PHP namespace backslashes three separate times during the renames, each caught by tests. Use Edit for identifier renames in PHP; `sed` is the wrong tool when the text contains backslashes.

---

## 2026-07-30 — ✅ Epic #83 complete

Seven slices, plus two pieces of work that surfaced while building them.

| Slice | Shipped |
|---|---|
| #76 | Queued notifications — **closed audit #32** |
| #77 · #78 | Email verification; safe email change |
| #79 | Agent registration + publishing gate — **closed audit #25**, the finding the epic grew from |
| #80 | KYC extended + admin revoke/restore + take-down protocol |
| #81 | Listing quota enforced |
| #82 | SUPERADMIN + audit consolidation |

**Surfaced along the way:** #89/#90 (38 of 70 FKs unindexed) and #95 (**no password reset flow existed at all**).

**644 → 740 tests / 1745 → 2010 assertions.** Eleven PRs, all CI-verified, each with prodLog notes.

### Invariants this epic created

- **`role:agent` does not imply vetted** — every agent capability reaching renters must check publishing rights, not the role
- **Email verification ⊥ identity verification** — an address change must never reset KYC or revoke publishing
- **A queue worker is mandatory** in any environment serving users
- **Every new index migration is written `CONCURRENTLY`**
- **A seeder must not write a column an admin can edit** — one owner per field

### The recurring shape

Five times the durable fix turned out to be a **test**, not code: the reflection test pinning `ShouldQueue` (#76), the policy backstopping the middleware (#79), the FK allowlist (#90), the renter-scoped grant assertion (#80), and the last-admin guard (#82). Each converts a rule someone must *remember* into one the build *enforces* — which matters most for this bug class, where failure is silent and shows up as slowness or absence rather than an error.

### ▶️ Resume point

**Next: #101 → #102.** #101 drops the free allowance to 2 and adds the expiry sweep (which also closes #51 and likely #49); #102 freezes published listings and is what makes grandfathered over-limit agents converge instead of persisting. Then **#96**, the campaign/notification-type seeder clobbering (still unfiled), and the paused 2026-07 audit backlog — 28 findings, of which #33 and #34 are the two with real user impact.

`main` = `6a4aa1e`.

---

## 2026-07-30 — Seeder clobbering filed (#105)

The last unfiled item from the epic's fallout. Two seeders overwrite columns that admins can edit through the API, so **running `db:seed` silently reverts operator configuration** — no error, no log line.

**`PromotionalCampaignSeeder` is the business-affecting one.** It does `updateOrCreate(['slug' => …], $campaign)` — the entire row, including `is_active`, `starts_at`, `ends_at` and `config`, which are exactly the four fields `PATCH /admin/campaigns/{campaign}` edits. The launch promo is started by flipping `is_active`. **So any deploy that seeds switches a running promo back off**, and the failure would be diagnosed weeks later as "conversions dropped", with nothing in the logs pointing at a deploy.

`NotificationTypeSeeder` is the same shape, milder: a muted notification type is silently re-enabled.

The issue carries the audit of all twelve seeders so nobody repeats it, including the explicit warning **not** to generalise the fix. For the eight reference-data seeders `updateOrCreate` *is* the shipping mechanism for corrections — a typo'd country name, a new column on currencies — and making them create-only would mean every future reference-data fix needs a hand-written migration. `PlatformSettingSeeder` already gets the split right and says so in its docblock; nobody carried that reasoning to its two siblings, which is why the rule is worth stating once rather than left as a per-seeder judgement call.

---

## 2026-07-30 — ✅ The frontend repos are finally under version control

Standing risk since **25 May**, and the only one on the board whose failure mode was *losing work that exists nowhere else*.

| Repo | Commits | Remote |
|---|---|---|
| `drim-home-fo` | `3c0fed2` Nuxt scaffold → `14c7d96` wireframe kit | `kiri1101/drim-home-fo` (**private**) |
| `drim-home-fo-admin` | `989e0a2` scaffold | `kiri1101/drim-home-fo-admin` (**private**) |

Both `master` → `main` to match the backend; both `main` tracking `origin/main`, local and remote in sync. Visibility confirmed against the GitHub API rather than trusting the `--private` flag — a brand and an unvalidated design phase accidentally public is worth ten seconds to rule out.

`.gitignore` verified in both **before** staging: `node_modules`, `.nuxt`, `.output`, `.env*` all excluded, no secrets in either tree. That is why the first commits were 22 and 10 files rather than tens of thousands.

The client app was split into two commits so vendor scaffold and authored design work stay distinguishable. The wireframe commit records why they live in `design/` rather than `app/` (the Nuxt build never sees them), why they are grayscale (layout decisions made on structure, not on how a palette feels), and that `layouts/` holds four **rejected** alternatives kept as the record of what was considered.

**What this did and did not fix:** a local commit retires the likely failure — a bad `rm`, an editor mishap — because the work becomes recoverable from the object store. It does nothing about disk failure or a lost machine. The push is what closed that half, and it is the half that loses everything.

### ▶️ Three concrete frontend requirements the wireframe set does not yet cover

The backend moved a long way while the frontend sat still, and some of it lands on these apps:

1. **`FRONTEND_URL` in the backend `.env` is `https://drim-home.test`** — the API domain, not the SPA. Email verification, email change and password reset all redirect there. It must point at the Nuxt app before any of those flows work end to end.
2. **Three pages are now required by shipped backend flows:** `/auth/email-verified` and `/auth/email-changed` (each reads a `?status=` param), and `/auth/reset-password` (collects a new password from a `token` + `email` query pair).
3. The admin app has **at least one superadmin-only section** — the audit log is invisible to ordinary admins, so the navigation cannot assume a single admin persona.

None of this blocks anything today, since integration waits for design validation. But at 6/25 screens there is room to fold them into the wireframe set rather than bolt them on later.

`main` = `ec33fcd`.

---

## 2026-08-27 → 2026-08-28 — the backlog clear-out, and the design sequence changing

Fifteen PRs merged, eight issues closed. Suite **740 → 873 tests / 2010 → 2280 assertions**. `main` = `d41c790`, no open PRs.

Closed: **#96** (report enforcement) · **#101** (admin-editable allowances + quota sweep) · **#51** (subscription lifecycle) · **#114** (media pipeline) · **#113** (take-down removes photos) · **#115** (Web Push + registry-driven channels) · plus publish gates, the payment provider abstraction, and the flow diagrams.

### The design sequence gained a stage

The user's rule, given mid-session: *"Before building wireframes we have to produce UML and BPMN diagrams for various user flows. Only after these have been validated shall we proceed with building the artefact for client app UI/UX."*

So it is now **flows → UML/BPMN → validate → lo-fi wireframes → mockups → design system → validate → integration**. Nine Mermaid diagrams live in `plan/flows/` (merged, PR #108). Format chosen deliberately: Mermaid in-repo rather than true BPMN 2.0 `.bpmn` — versionable, diffable, editable directly, swimlanes via `subgraph`.

**They were extracted from shipped code, not designed.** The backend is feature-complete and encodes rules the UI must respect rather than invent, so the diagrams *discover* behaviour. The proof it was needed: three SPA pages required by already-shipped flows were missing, found by reading the backend rather than by designing screens.

Drawn **as-built, not as-desired**. Where the system was incomplete the diagram showed the dangling edge rather than inventing the missing half.

⚠️ **And they decayed within days.** Two of the gaps they surfaced (#96 enforcement, #51 status column) were closed the same week, so the set had to be reconciled twice. `plan/flows/README.md` now carries a "last reconciled against main" date. A diagram still describing a fixed defect teaches something untrue with the authority of a picture.

A related mistake: **#108 sat open waiting on a "validation" it never needed to merge.** It documented shipped behaviour and was CI-green throughout. Documentation should not be held behind a review gate that does not apply to it.

### Findings that only surfaced by running things

Several of the session's most useful results came from executing rather than reading:

- **PayUnit reports `transaction_status: SUCCESS` on a transaction nobody has paid** — amount null, gateway null, message "payment in progress". Their documented vocabulary gives no hint. Mapping SUCCESS to completed would hand a paid subscription to anyone who opens a checkout and walks away. Found on the first sandbox call.
- **The media pipeline was idempotent for files and destructive for data.** Wiring the queued job surfaced it: under the sync test queue the upload processes itself, and a second pass read the already-stripped archival original and overwrote the extracted GPS with null. Changing the ladder and re-running — which the docs recommend — would have erased every coordinate silently. Isolation tests structurally cannot see a bug whose cause is *being run twice*.
- **`WebPush::flush()` returns a Generator, not an array.** A test double returning an array tripped the return type, and a broad `catch (Throwable)` swallowed it — so the symptom was a delete that silently never happened, and the evidence was in `laravel.log` rather than the test output.
- **`FRONTEND_URL` is read by six call sites and only one splits it on commas.** A multi-URL value passed the single check a human would run in a browser (CORS) while breaking the password-reset link, the OAuth callback URIs, and the payment open-redirect guard — whose parsed host became `host, https` and matched nothing, failing *closed* permanently.
- **`composer require` surfaced 12 pre-existing advisories**, one high (CVE-2026-69246, noncanonical host bypassing Guzzle's host checks — and Guzzle carries Socialite OAuth plus the payment client). Run `composer audit` after any dependency change.

### Decisions worth not relitigating

**Media.** GD, not Imagick — Imagick is installed in neither Laragon nor CI, so defaulting to it would produce a pipeline runnable in neither. Extract-then-strip for EXIF, read exactly once. Concealment is a **reference count, not a status copy** (a property can carry several listings, so hiding on "a listing left ACTIVE" would blind a live sibling). Wired as four explicit calls rather than an observer, because `ListingTakedownService` uses a raw bulk `UPDATE` and Eloquent events do not fire on those.

**Publish gates.** Signals computed asynchronously, enforced synchronously. The duplicate gate exists because the weighted feed sizes tiles by photo count — the design creates the incentive, the gate closes it. The blur floor is deliberately low: a false positive costs an agent their listing, a false negative costs one soft photo.

**Payments.** The callback is an untrusted *ping*; `verify()` over an authenticated channel is the only authority. That makes PayUnit's complete absence of webhook signing survivable. PayUnit ships **inactive** — enabling needs `is_active` flipped *and* the pivot repointed, two deliberate steps.

**Notifications.** `via()` now reads `NotificationType.default_channels`, so enabling push per type is an admin `PATCH`. The key property: **a subclass overriding `via()` never reaches the base**, so "has an explicit `via()`" and "is not configurable" became the same fact — enforced by method resolution rather than by anyone remembering.

### The seeder rule, proven three times

Two of the three clobbering seeders were fixed as **side effects**: `PlanSeeder` fell out of #101, `NotificationTypeSeeder` out of #121. Both became mandatory the moment their column gained an admin editor.

That is the rule working. A seeder writing a column nobody can edit is harmless; the bug becomes real when the editor arrives.

⚠️ **`PromotionalCampaignSeeder` remains, and is the worst of the three** — its admin editor already exists, so the bug is **live now rather than latent**, and `updateOrCreate` rewrites the entire row including `is_active`, `starts_at`, `ends_at` and `config`. A deploy that seeds switches off a running promo with no error and no log line.

### ▶️ Resume point

**Next: `PromotionalCampaignSeeder`** (the last piece of #105), then **#102** (freeze published listings against edits), then the paused 2026-07 audit backlog — Wave 3 #33–#38, Wave 4 #39–#60.

**Open on the user's side, none blocking backend work:**

- the **VAPID public key** needs handing to the frontend (keys generated and verified server-side)
- the **map placement** decision in the feed proposal — a four-way visual comparison is built and waiting
- **four as-built policies** from the flow diagrams, which only matter if one contradicts intent
- the **25-screen inventory re-baseline** — it predates the flows, and the visit flow alone needs ~7 screens absent from it
- **PayUnit's callback leg** cannot be exercised from a `.test` domain; it needs a tunnel or the test VPS

`main` = `d41c790`.


---

## 2026-08-28 → 2026-09-16: backlog closed, index rework, S3 adapter, wireframes round 2

**State:** `main` = `bb011ec`, **910 tests / 2364 assertions**, no open PRs. Frontend: 34-screen lo-fi wireframes published and **awaiting the user's review**.

This entry supersedes the resume point above. Everything listed there as "next" has merged.

### What merged

| PR | Closes | What |
|---|---|---|
| #123 | #105 | `PromotionalCampaignSeeder` became create-only, the last seeder that clobbered admin-edited rows |
| #124 | #102 | Live listings frozen against edits, the property included |
| #125 | #33, #34 | Admin dashboard cached 60 s and indexed; user search moved to one `pg_trgm` expression index |
| #126 | — | The three pre-launch index migrations now build `CONCURRENTLY`, and a test enforces it for every future migration |
| #127 | — | `league/flysystem-aws-s3-v3` installed; it had never been in the lock file |

### Decisions worth not relitigating

**#102, freeze.** The freeze covers the *property*, not just the listing: media hangs off `Property`, so locking only the listing would let a bait-and-switch walk straight through. Ownership is checked before the freeze, so a stranger gets a bare 403 rather than confirmation the listing exists. **Cost accepted:** a price change now costs a publish cycle. A "safe fields" whitelist was rejected because the next person to add a field wouldn't know it's a security boundary. Archiving returns `meta.republish_blocked` when republishing would exceed the plan, and **the frontend must show that warning**.

**#125, dashboard.** No cache invalidation on writes: every moderation queue has its own live endpoint. `generated_at` sits inside the cached payload so staleness is visible, and **the frontend must render it**. `concat_ws` can't be indexed (STABLE, not IMMUTABLE), so the search expression is spelled with `||` and `coalesce`. Query-plan tests need `SET LOCAL enable_seqscan = off`, because on small test tables a sequential scan really is cheapest.

**#126, indexes.** The "pre-launch blocker" label overstated the risk: a production database built from empty would never have hit the lock. What the rework actually bought:
- **Duplicate probes that abort and delete nothing.** Which duplicate grant to void is a business decision.
- **A defence against the invalid-index trap.** A failed concurrent build leaves an index the planner ignores but every write maintains, and it is still visible to `IF NOT EXISTS`, so a plain retry "succeeds" without building anything. Each migration drops an invalid namesake first, and `app:verify-production-safety` check 7 detects invalid indexes on any table.
- **A sweep test with a written allowlist.** It has two grounds: the index is added in the same `ALTER TABLE` as its column, or `$table->unique()` compiles to a constraint, which has no concurrent form.

**Local PostgreSQL is 15.17 and CI runs 16.** That drift flipped a plan assertion on an empty table, so plan tests now seed rows, run `ANALYZE`, and assert the paginated query the app actually sends.

**#127, S3 adapter.** `plan/media-pipeline.md` promised R2 as a driver swap, and the code keeps that promise (`MediaVisibilityService` uses fixed-key get/put/exists/delete, never a listing). The dependency didn't: without the adapter, the first upload to an `s3` disk would have thrown while every local test passed. `S3DiskTest` now guards it and CI lists `simplexml`. **No s3/r2 disk is configured**, because the backend choice is still open.

### Storage backend: MinIO proposed, recommended against (open)

The user proposed forking MinIO (`kiri1101/minio`) and self-hosting it as the S3 bucket. Findings:
- **Upstream `minio/minio` was archived on 25 Apr 2026.** It had been in maintenance mode since Dec 2025, is distributed as source only with no binaries, and development moved to the commercial AIStor.
- **Nothing the app needs requires changing the server's source.** Bucket policy, CORS and lifecycle rules are configuration, and a modified AGPL server reached over the network carries source obligations.
- **A single VPS gives worse durability and costs bandwidth**, while R2 serves downloads for free (the media doc's figure: about $45/month on S3 vs $0 at 500 GB).

**Recommendation:** R2 for production. If self-hosting ever becomes a hard requirement, use Garage or SeaweedFS, not an archived MinIO. Waiting on the user.

### Wireframes round 2

**https://claude.ai/artifact/K6mUmHbTtkxUwsnwvsjb7a**, source `drim-home-fo/design/wireframes/lofi-review.html` (`ebc5d63`, pushed). It supersedes the 6-of-25 kit, which stays on disk.

- **Re-baselined, not extended.** 34 screens were derived from `plan/flows/` plus `php artisan route:list`: 14 new, 16 reworked, 4 kept. The old inventory had 24 cards (the hub called it 25). Dropped: billing & receipts (no API), agent profile setup and agent first listing. The agent's visit requests and subscription screens were merged into role-aware screens.
- **Every Tailwind breakpoint is reviewable.** Breakpoints are container queries on a scaled frame, so each screen reflows at `<sm`…`2xl` inside one page.
- **Review state lives in the artifact's database**, not in chat: `reviews/<screenId>` and `decisions/<D1..D6>`. Read it before revising anything.
- **Three claims in the old wireframes were false.** Saved searches don't send alerts (`SavedSearchAlert` exists and nothing uses it). The "verified only" filter has no parameter and would do nothing, since every live listing already comes from an ID-approved agent. For the same reason, an "Unverified" badge can never appear.

**The six decisions** (each screen is drawn as if accepted):

- **D1, map placement:** masonry feed beside a sticky map at `xl`+, and a floating Map toggle below. This settles the Pinterest-vs-Variant-A tension without reopening the layout.
- **D2, backend defect:** `POST /visits/{id}/confirm` both accepts a request and records the agent's attendance, so the no-show sweep can never penalise an agent. A renter can confirm before the visit happens, and untimed visits never expire. **Proposed:** separate `accept` and `confirm`, with the time required. See the note added to `plan/flows/02-visit-booking.md`.
- **D3, missing API:**
  - **Build:** a public plans list; `has_password`, `pending_email` and publishing status on `/auth/me` (`publishing_enabled_at` is admin-only today); a public agent profile with live listings; mark rented/sold; avatar upload.
  - **Defer:** payment status and saved-search alerts.
  - **Drop:** the "verified only" filter.
- **D4, product:** only 1 of 16 seeded plan features (`max_active_listings`) is enforced anywhere. Agent Pro (5,000 FCFA) and Premium (10,000) are both unlimited, so Premium buys nothing extra, and renter paid tiers buy nothing at all. **Proposed:** pricing shows only enforced entitlements.
- **D5:** tile ladder 3–5 photos standard, 6–9 tall, 10+ with a photo strip; at least 3 photos to publish.
- **D6:** keep the four as-built policies (neither-confirms falls on the renter, the sweep drafts all listings, freezes are opt-in, agents are productive before approval).

**Don't start implementing any of these until the user validates.** D2 and D4 are open decisions, not approved work, so don't file issues for them either.

### Also reconciled

`plan/flows/lifecycles.md` still said the subscription status column never leaves `ACTIVE`, which #51 fixed. Flow 02 now flags its unreachable branch. `plan/flows/README.md` is marked reconciled on 2026-09-16.

### ▶️ Resume point

**Waiting on the user's wireframe review.** On return: read the artifact's `db` (`reviews/*`, `decisions/*`) and its comments, then revise the screens. Implementation waits for validation.

**Backend work that follows the decisions, once made:** D2 (visit accept/confirm split, plus a factory and test that model reachable states), D3 (the endpoints marked Build), D4 (pricing entitlements).

**Still open on the user's side:** storage backend (R2 recommended), the VAPID public key for the frontend, and PayUnit's callback leg (needs a tunnel or the test VPS).

**Paused audit backlog:** Wave 3 #35–#38, Wave 4 #39–#60. All `sev:low`/`sev:info`.

## 2026-09-19 — Wireframe review closed: 34/34 approved, D1–D6 accepted

**State:** backend `main` = `9abe29d`, unchanged. Frontend `drim-home-fo` = `72ee54f`. This entry supersedes the resume point above.

### The review

- **All 34 screens approved** (in the artifact's `reviews/*`). **All six decisions accepted** in chat and recorded in `decisions/*`.
- **22 comment threads, all resolved.** The edits they made (public nav moved to a centred second row with a ☰ panel below `md`, the review sheet reduced to one "Rate" step with a comment field, visit detail's actions moved beside the agent card plus an "About the property" block) were **synced back into the repo in `72ee54f`**. Comment replies edit the live artifact directly, so the repo copy drifts silently until it is synced back.
- **Date of birth on the profile: on hold.** The user raised it "for KYC or commercial purposes later". The ID document already carries it, and collecting sensitive PII with no defined purpose is hard to justify later. Revisit when a feature needs it, with its own consent wording.
- One known wording drift in the artifact: the review screen's API note dropped "optional comment ≤ 2,000 chars", which is still valid (`StoreReviewRequest.php:27`). Fix it at the next republish.

### Filed under epic #136 (`wireframes-r2` label)

| Issue | Decision | What |
|---|---|---|
| #129 | D2 | Split visit `accept` from attendance `confirm`; require `scheduled_at`. **sev:high.** Also found: a renter who confirms while `PENDING` makes the agent's acceptance complete the visit before it happens. Folds in #50. |
| #130 | D4 | Sell only enforced entitlements. Two traps: `PlanSeeder` forces `is_active => true` every run, and **all 8 promotional campaigns grant a Premium plan**, so hiding Premium alone strands trial users on an unlisted plan. |
| #131 | D5 | At least 3 photos to publish. Today `ListingMediaGate` returns early on zero photos. |
| #132 | D3 | Public `GET /plans` (depends on #130) |
| #133 | D3 | `has_password`, `pending_email`, publishing status on `/auth/me` |
| #134 | D3 | Public agent profile with live listings |
| #135 | D3 | Avatar upload on the media pipeline; stop accepting external avatar URLs (tracking-pixel risk) |
| #53 | D3 | Mark rented/sold: the existing issue, now labelled `wireframes-r2` |

Deferred with no issue: payment status for the return page, saved-search alerts. No backend work for D1, the D5 tile ladder, the dropped "verified only" filter, or D6.

### ▶️ Resume point

**Two tracks, in parallel:**
1. **Frontend: mockups** for `drim-home-fo`, built from the approved wireframes (workflow: wireframes → mockups → design system → user validation → integration).
2. **Backend: epic #136**, starting with #129 (D2). Then #130 → #132, #131, and the rest.

**Still open on the user's side:** storage backend (R2 recommended), the VAPID public key, and PayUnit's callback leg.

## 2026-09-19 (later) — Epic #136: four items merged, a production bug found and fixed

**State:** `main` = `07a137c` after six merged PRs, **944 tests / 2468 assertions**. This entry supersedes the resume point above. #133 is in progress on `feat/133-auth-me-account-state`.

### What merged, in order

| PR | Closes | What |
|---|---|---|
| #143 | #142 | **sev:high.** `platform_setting()` threw on every cache hit in production |
| #144 | #131 | At least 3 photos to publish |
| #137 | — | The wireframe-review context entry above |
| #138 | #129, #50 | Visit `accept` split from attendance `confirm`; `scheduled_at` required; unanswered requests expire |
| #139 | #130 | Only plans with an enforced entitlement are sold |
| #140 | #132 | Public `GET /plans` |

### Decisions worth not relitigating

**#129, visits.**
- `POST /visits/{id}/accept` (agent only) moves a visit `PENDING → SCHEDULED` and records nothing else. It's refused once `scheduled_at` has passed (`VISIT_TIME_PASSED`), because a late accept would create a past visit both sides could confirm at once.
- `confirm` is attendance only: `SCHEDULED` visits, and only after the visit time (`VISIT_NOT_STARTED`).
- `scheduled_at` is required at booking, enforced by the request, not the column: making the column required would have meant a migration.
- The nightly command also expires `PENDING` requests past their time **without a trust penalty** (#50). An unanswered request isn't a no-show; expiring it frees the renter's pending slot.
- `VisitFactory` now builds only states the API can produce, and the agent no-show branch is proven end to end through the API.

**#130, plans.**
- Agent Premium, Renter Explorer and Renter Premium are off sale (`is_active = false`, still seeded, existing grants keep resolving).
- Agent trial campaigns grant **Pro**; **all renter campaigns are off**.
- `PlanSeeder` writes `is_active` on **create only**, which closes the last #105-class seeder. A data migration applies the change to existing databases, because the seeders can no longer change an existing row and seeding is optional on deploy.

**#132, `GET /plans`.**
- `App\Enums\EnforcedFeature` is the single declaration of which features code reads, today only `max_active_listings`. `ListingQuotaService` takes its slug from it. **Implementing a feature means adding its case**, which is what puts it on the pricing page.
- `PublicPlanResource` returns enforced `entitlements` only (always a JSON object) and no description, because the client translates its own copy.
- Not cached, because an admin's allowance edit must show immediately.

**#131, photos.**
- `LISTING_TOO_FEW_PHOTOS` carries `meta: {required, current}`. `BusinessRuleException` gained an optional `meta` argument that is omitted when empty.
- It counts every image on the listing and its property, processed or not; video doesn't count.
- It's checked before the `media.gates.enabled` switch, because it's a product rule.
- The admin setting `media.min_photos_to_publish` makes it tunable (default 3).
- Tests about other concerns use `MarketActivityFactory::withPhotos()`. The photo-quality and takedown tests switch the rule off, because their one-photo fixtures are deliberate.

**#142, the settings cache.**
- `PlatformSettingService` cached **Eloquent models**. On the `database` store (production and the local `.env`), with `serializable_classes => false`, every read after the first threw a `TypeError`. That broke booking, the pending cap, the visit sweep, the grace window and verification.
- The cache now holds `key => [value, type]`, and the **key is versioned** (`platform_settings.v2`). The old entry was cached forever, so a stale payload would otherwise be read again after every deploy.
- A sweep found no other object payloads in the cache. **Any new cached payload needs a test on the `database` store** (the `AdminMetricsTest` pattern), because the suite's `array` store never serializes.

### Contract changes the frontend must follow

- The agent's **Accept** button calls `/visits/{id}/accept`. **Confirm** is refused before the visit time. Bookings must send `scheduled_at`.
- Pricing comes from `GET /plans`, not seed data. Renters see no paid tier and no trial wording.
- The listing editor reads `meta` on `LISTING_TOO_FEW_PHOTOS` to say how many photos to add.
- ⚠️ `GET /subscriptions/current` still lists every seeded feature (#141). Read entitlements from `GET /plans` until #141 lands.

### How the merges were done

Every PR prepended to `devLog.md` and `prodLog.md`. Each branch after the first two had `main` merged in, the changelog conflict resolved with the branch's entry on top, and the full suite re-run on the combined tree. It was pushed and merged only after CI passed **on the merge commit's SHA**, checked with `gh run list`; `gh pr checks` can briefly show the previous head. Stacked PRs (#139 → #140, #143 → #144) targeted `main` so CI would run.

### ▶️ Resume point

**Backend, epic #136:** #133 (`/auth/me` account state, in progress), then #134 public agent profile, #135 avatar upload, #53 mark rented/sold, and #141 `/subscriptions/current` entitlements.

**Frontend:** mockups for `drim-home-fo` from the approved wireframes, not started.

**Still open on the user's side:** storage backend (R2 recommended), the VAPID public key, and PayUnit's callback leg.


---

## 2026-10-05 → 2026-10-12 — Phase B: the client app's first three pages, on captured fixtures

**State:** backend `main` = `e241758`; client (`drim-home-fo`) `main` = `c0eb7dc`. Both have CI green. This entry supersedes the resume point above.

### What Phase B is

The six approved mockup screens, built as a real Nuxt app: home, rent search, sale search, the filter sheet, the empty state and the listing page. The app reads **captured API responses** ("fixtures"), not a live backend. That keeps the look review independent of deployment and makes every page reproducible.

It was built in stages:
1. **Stage 1 (backend):** make the API able to serve what the screens need.
2. **Stage 2 (client):** capture those responses as committed fixtures.
3. **Stage 3 (client):** build the pages on them.

### What merged

| PR | Repo | What |
|---|---|---|
| #184 | drim-home | **Stage 1.** Reference seeders that work, trust score on listing payloads, a lean tile payload, deterministic pagination, the dev-only `demo:seed` (5,000 listings), map pins that carry a usable cover image |
| #7 | drim-home-fo | Spec amendment: criterion 4 separates the page query from the count query |
| #194 | drim-home | **Capture prerequisites.** An upper price or bedroom bound sent alone is accepted (#185); reference rows get a uuid5 of their natural key, so a fresh seed reproduces every fixture key (#193); demo titles, descriptions and alt texts are French (#189) |
| #39 | drim-home-fo | **Stages 2 and 3.** 293 fixtures, three server-rendered routes, a French error page, an enforced Content Security Policy, gates on every page, the docs |

### Decisions worth not relitigating

Item-level rulings live with the code they govern. For the backend they are in epic #151 ("Decided — not filed"); for the client, in epic `drim-home-fo#1` (same heading). The ones that shape later work:

**Fixtures are deterministic, and that is load-bearing.**
- `ReferenceUuid::pinned()` gives each reference row a uuid5 of its natural key. Only rows a seeder *creates* are affected; existing ids are never rewritten.
- `demo:seed` is deterministic. A full re-seed reproduced every fixture byte for byte (`npm run fixtures:check`: "Fixtures match a fresh capture (293 files)").
- **To reset the dev database, use `migrate:fresh --seed` then `demo:seed`.** Never use a hand-picked `TRUNCATE`: `profiles.avatar_media_id` is the only foreign key into `media`, so `TRUNCATE media … CASCADE` once wiped every profile.

**The client talks only to its own server routes.**
- Pages fetch `/api/*` on the Nuxt server. In Phase B those routes read `fixtures/`. At integration only the route bodies change; no component learns where data comes from.
- `shared/utils/search-query.ts` is the single search model. The page URL, the server-route query and the fixture key are all derived from it.

**PrimeVue is 4.5.5, pinned exactly, used unstyled.**
- 5.x is commercially licensed and is npm's `latest`. A licence test fails the build if any Prime package stops being MIT.
- It is used for one thing only: the headless `Dialog` behind the filter sheet and the photo viewer. Every pixel comes from our tokens.

**The map.**
- MapLibre GL 6 with the OpenFreeMap "positron" style for Phase B. **The launch tile source is still undecided** (`drim-home-fo#3`).
- The map loads only when it is shown: at 1280 px and wider, or after "Carte" is pressed. A phone that never opens it downloads neither the library nor the pins.
- MapLibre's worker has to be handed to the bundler explicitly (`?url` + `setWorkerUrl`). A missing worker does **not** stop the pins from drawing, so a test checks that the worker actually runs.

**Security on the client.**
- The Content Security Policy is enforced, with a fresh nonce per request and `'strict-dynamic'`.
- Three `nuxt-security` defaults are switched off on purpose, each with its reason in `nuxt.config.ts`:
  - the CORS handler, because it allowed every origin;
  - the input filter, because it rejects any text it would rewrite, such as "Loyer < 100 000";
  - console stripping, because the console is the only diagnostic channel until error tracking exists.

**How tests are judged.**
- A test counts only if its fixture sits where correct and broken code disagree. Each one was proven by breaking the code it protects and watching it fail. Several tests written from the plan could not fail and were replaced.
- Browser tests cannot reach the real tile server. A Playwright fixture answers the map style locally and refuses every other request to the map origin.

### What the demo does not show (expected, not bugs)

- Only some filter combinations were captured. Any other combination shows a notice.
- 345 of the 500 rent map pins point at listings with no captured detail page. They open "Cette annonce n’est pas dans la démonstration".
- Property type names are in English, from backend reference data (#166).
- Photos are placeholders. The demo catalogue has no real images.

### Contract notes for the integration stage

- **Trust on listings:** `user.trust.score` arrives as a decimal string, like every decimal in this API. It is `null` for an unscored agent, and the client then shows no score.
- **Map pins:** `/listings/map` takes fewer filters than the feed. It takes no location, because the viewport bounds it, and no `max_bedrooms` (#164). Pins carry a `MediaResource`-shaped `image`.
- **Coordinates:** they are `long` on listing locations but `lng` on the tree and the map (#188).
- **Location tree:** leaf nodes omit `children` (#199). The client treats it as optional.
- **Page size:** `per_page` is capped at **50** (`SearchListingRequest`), not 100.
- **Before the client proxies to Laravel, read `drim-home-fo#28`.** It lists what changes:
  - the image origin must be added to the policy, or every photo is blocked;
  - request headers must be forwarded;
  - failure status codes must be decided;
  - the alternative-count fan-out needs a cap or a single endpoint.

### How the work was done

Each stage was planned as a numbered task list, and each task was built by one implementer and reviewed against its brief. Fix rounds ran until the review approved; a whole-branch review and one fix wave closed each branch. Every finding that was not fixed in place became a GitHub issue at once: backend #152–#199 under epic #151, client `drim-home-fo#2`–`#38` under epic `drim-home-fo#1`.

### ▶️ Resume point

**The user's look review of the running client app is the open gate** (spec success criterion 6). To run it: `npm run dev` in `drim-home-fo`. The 58 review screenshots are regenerated with `REVIEW_SCREENS=1 npm run test:browser -- gates`.

**Next stage: integration.** Replace the fixture-reading route bodies with calls to Laravel, starting from `drim-home-fo#28`. The screens after these six need authentication: `/connexion`, `/inscription`, `/tarifs`, visit requests, messages.

**Before any deploy,** read #178 (unprocessed originals with GPS data on a web-facing disk) and #182 (moving derivatives to R2 silently stops processing).

**Still open on the user's side:** the launch map tile source (`drim-home-fo#3`), the storage backend, the VAPID public key, and PayUnit's callback leg.

---

## 2026-10-16 → 2026-10-17 — Phase C1: the client on live data

**State (2026-10-18): merged**, in order: #203 (`767a3cd`), #206 (`aecb4a7`), `drim-home-fo#55` (`b2a0a86`), then this entry (#207). Each went through a fresh whole-branch review and its fix pass, with CI green. fo#55's last CI run tested the client against this repo's merged `main`, through the workflow's fallback checkout (its first real use). This entry supersedes the resume point above.

### What Phase C1 is

The client app leaves its captured fixtures and talks to this API through its Nuxt server. That needed three things here: knowing who the visitor is behind the Nuxt server, rate limits that work when many people share one IP, and real demo photos.

Spec: `drim-home-fo/docs/superpowers/specs/2026-10-16-client-app-phase-c1-live-data-design.md`. Plan: `drim-home-fo/docs/superpowers/plans/2026-10-16-client-app-phase-c1-live-data.md`. The rulings made while executing it are listed at the end of this entry; the local execution ledger they came from was deleted after the final review.

### What is in the PRs

| PR | Repo | What |
|---|---|---|
| #203 | drim-home | **Visitor and cache.** `X-Forwarded-For` believed only from `TRUSTED_PROXIES`; guests limited per device (`X-Device-Id`) under a 1,000/min per-IP ceiling; a `public` limiter (120/min) on every public read; Redis as cache and limiter store; the catalogue cached under version keys bumped after commit. Includes the #205 fix. |
| #206 | drim-home | **Demo photos.** 82 openly licensed photos (Openverse, each credited in `database/seeders/demo-photos/CREDITS.md`), shared by every demo media row through `media.pool_key`; `demo:photos` builds their variants with the production pipeline; no demo avatars. Stacked on #203. |
| drim-home-fo#55 | drim-home-fo | **The client.** Six server routes through `laravel()`, visitor forwarding, gateway statuses, the bounded empty state, fixtures retired, browser tests on a live snapshot, CI against a seeded Laravel. Closes fo#28 and fo#50 to #53. |

### Decisions worth not relitigating

**`laravel()` is the only way the client reaches this API** (`drim-home-fo/server/utils/laravel.ts`). Every call forwards the visitor: IP, a `__Host-drym_did` device id, User-Agent and Accept-Language.

**The visitor crosses in-process calls by header, with a per-process key.** Nitro gives an internal fetch none of the request's context, so the Nuxt middleware writes the visitor into the request's own headers. This API believes `X-Device-Id` only from a trusted proxy, and only as a UUID.

**Catalogue payloads must stay viewer-independent.** They are cached for everyone under one key per canonical search. Anything per viewer (a favourite heart, "already requested a visit") must come from a separate request, never from the cached listing payload.

**Rate-limit headers report the closest budget.** Laravel 13 keeps the `X-RateLimit-*` headers of whichever limit has the fewest attempts left; the order of the limits is irrelevant.

**Demo photos are a shared pool, guarded both ways.** Concealing a pooled row flips its flag and never moves the shared files; `app:verify-production-safety` fails on any pooled row. A test pins that deleting a pooled row never deletes the pool: the fix for #202 must keep it. The pick for a slot depends on type, caption, listing seed and position only, so the seed stays deterministic.

**No demo avatars.** A stock portrait would present a real person's face as a fictional agent. Agent cards show initials.

### Traps this phase hit

- **The test suite inherited a developer's `.env`** (#205). The client's browser tests need the dev rate limits raised to 100,000, and `phpunit.xml` did not pin them, so `RateLimitTest` saw 100,000 instead of 60. `phpunit.xml` now pins all four. Any env-driven value a developer may override needs a pin there too.
- **Composer boots the app.** Its post-autoload-dump hook runs `package:discover`, before any `.env` exists in CI; the app then boots as production and the pepper guard refuses it. This repo's CI sets `APP_ENV=testing`; the client CI writes the backend's `.env` before installing.
- **Laragon on Nginx kills its PHP workers.** Windows `php-cgi` exits after `PHP_FCGI_MAX_REQUESTS` (default 500) and Laragon starts no new one, so the client's test runs drained all eight workers into 502s. The fix is the user environment variable `PHP_FCGI_MAX_REQUESTS=0` and a **full** Laragon restart (tray → Exit): a services restart keeps the old environment.
- **Openverse's thumbnail proxy fails on every Wikimedia image** (424). The first contact sheet showed those tiles blank; the second used locally made thumbnails.
- **Out-of-order answers** (`drim-home-fo#53`). Against the live API, the filter sheet once labelled its button with an earlier selection's count. The fixtures' instant answers had hidden it.
- **A cache that exists for speed must never break a write.** The final review found that a Redis error during a catalogue bump skipped a suspension's photo takedown (#113) and its audit row. `CatalogueCache::bump()` now reports and carries on.
- **Library defaults that bit:** Nitro's cached handlers key on the whole URL and, with `swr`, never expire, so a query-string variant is a new permanent entry; h3's `getRequestIP` takes the leftmost `X-Forwarded-For`, which the visitor writes. Both are fixed in fo#55.
- **"not fixed: #56" closes #56.** GitHub reads a closing keyword followed by a colon whatever precedes it. Check `closingIssuesReferences` after every PR-body edit.

### Local environment (as of 2026-10-17)

- Redis 8.10.2 runs in WSL2 (Ubuntu) on `127.0.0.1:6379`; Laragon's own Redis 5 is switched off. A hidden logon task, "WSL Redis keep-alive", keeps the distro running. CI and production are aligned on Redis 8.
- PHP 8.4 with phpredis 6.3.0; Laragon serves through Nginx 1.30.6 with 8 PHP workers.
- PostgreSQL 15.17 locally, 16 in CI.
- A stale Windows service, `postgresql-x64-16`, points at a deleted directory and fails at every boot. It is harmless; `sc delete postgresql-x64-16` from an elevated prompt removes it.

### Issues filed during the phase

- Backend: #201 (Redis eviction vs the rate limiter: settled in #217, below), #202 (deleting a photo leaves its derivatives served), #204 (parallel tests share Redis database 15 and its version keys; reproduced under `--parallel`, CI is sequential), #205 (fixed in #203).
- Backend, from the final review: #208 (demo photo `view-03` was a Nazi-murder memorial: replaced in #206 by the user's pick, a Douala window view, and a credits test now rejects such titles), #209 (version-key seeding not atomic), #210 (stale docs), #211 (pin the catalogue TTLs in `phpunit.xml`), #212 (test gaps), #213 (`SearchIndexTest` order-dependent), #214 (check 8's message), #215 (cache stampede at scale), #216 (the per-task review minors, grouped).
- Client: fo#50 to fo#53 (fixed in fo#55), fo#54 (the menu layout gate sometimes measures the drawer mid-slide; predates C1), fo#56 to fo#62 (final review), fo#63 (the per-task review minors, grouped).

### Final review

A fresh reviewer per repository read the whole branch (2026-10-17); both said "with fixes" and found nothing critical. Fixed, each with a test that failed first: in #203, the fail-soft bump; in #206, Industrial galleries that alternated two photos; in fo#55, the reference-cache key, the forwarded IP, the filter sheet's count while counting, a test that photos actually load (and the `img-src` gate anchored again), and the CI deploy key dropped after checkout. Everything else is in the issues above.

### #201 settled before the auth screens (2026-10-18, PR #217)

**Decision (the user's): the rate limiter gets its own Redis instance, one that never evicts.** The auth screens add more throttled routes, so this was settled before them rather than left to the deployment phase.

- **The problem.** Eviction applies per Redis *instance*, never per database. Production must cap the cache's instance with an eviction policy, or catalogue entries fill it. Counters kept beside the cache would then be evicted under pressure, and anyone flooding the cache with distinct searches could reset their own limits.
- **What was built.** `cache.limiter` (`CACHE_LIMITER_STORE`, default `limiter`) is the store Laravel's `RateLimiter` uses. It has its own Redis connection, `REDIS_LIMITER_*`, which defaults to the main server in database 2, so local development and CI need nothing new. Production runs a second Redis per VPS (port 6380, `maxmemory-policy noeviction`, a password), and the cache's instance gets `maxmemory` with `allkeys-lru`. The recipe is in the prodLog entry of 2026-10-18.
- **Enforced at deploy.** `app:verify-production-safety` check 9 fails if the limiter uses the default store, shares the cache's instance (host and port, or URL), or its instance evicts. It warns if it cannot read the policy (`CONFIG GET` can be disabled on managed Redis) and if the cache's instance has no memory cap. On a one-instance dev machine it fails by design: it guards production.
- **Rejected:**
  - *counters in PostgreSQL:* a write on every throttled request, on the main database;
  - *one instance set never to evict:* a full cache would then refuse writes, and the site would go down with it;
  - *evicting only keys that expire:* the limiter's counters expire too, so they would still go.
- **For tests:** `phpunit.xml` keeps the counters in the array store (`CACHE_LIMITER_STORE=array`), flushed between tests as before; `REDIS_LIMITER_DB=13` keeps any Redis use off a developer's data.

### Rulings made while executing the plan

Each departs from the plan's letter or settles what it left open. The cost if wrong is noted where it is not nil.

- **R1** Feature branches in place, no git worktrees: Laragon serves the main checkout and a worktree needs its own `vendor/` and host.
- **R2** B1 and B2 ran before B0's phpredis install, which waited for the user's consent.
- **R3** C2 declares the whole client `runtimeConfig` (`apiBase`, `apiTimeoutMs`, `trustProxy`), or its typecheck fails.
- **R4** B4's fence test uses `Sanctum::actingAs()`: public routes read the sanctum guard (#134).
- **R5** Regression guards that pass before their task stay, each with the mutation that turns it red.
- **R6** Pushes and PRs by the executor only; merges never.
- **R7** #206 stacks on #203 and targets `main` (cost: its diff shows #203's commits until #203 merges).
- **R8** The client branch starts from `docs/phase-c1-spec`, so the spec and plan land with the client PR.
- **R9** Client work and its CI ran against the open backend branches.
- **R10** Task briefs were cut by heading (the tooling parses numeric headings only).
- **R11** B8 uses Openverse: Pexels paused new API keys (the user's decision).
- **R12** Commit trailers name the model that wrote each commit.
- **R13** The `X-RateLimit-*` headers follow the limit with the fewest attempts left (Laravel 13), whatever the order.
- **R14** Three query-count tests keep the catalogue cache off: they measure the uncached build.
- **R15** C1 and C2 ran while B8 waited on the user's contact-sheet reply.
- **R16** Two C4 review minors were raised to a fix round: a non-discriminating test and a French plural.
- **R17** Openverse's thumbnails fail on every Wikimedia image, so round 2 used local thumbnails.
- **R18** Round 2 searched districts and cities for houses, screened by eye and by metadata (cost: fewer candidates shown).
- **R19** The pool was built from the user's keep list, in pick order; a failed download aborts rather than substitutes.
- **R20** A photo still over 170 KB at the lowest quality is shrunk, from the original (cost: six photos are 922 to 1,440 px).
- **R21** The determinism test compares `pool_key` too.
- **R22** No test covered a source narrower than every rung, so one was added; the plan's mutation claim was wrong.
- **R23** `demo:photos` ran on the real disk before the dev reseed; 312 files is the exact ladder (the plan said about 410).
- **R24** Changelog entries carry the date the work landed.
- **R25** The stale-build guard (fo#51) lives in C6's Playwright global setup.
- **R26** The e2e timeout fix (fo#50) was verified by measurement: a cold backend cannot be reproduced on demand (cost: CI flakes, and the value rises again).
- **R27** C5's third mutation is masked by `toRouteQuery()`; each layer was proven on its own, and both together through the browser.
- **R28** Playwright 1.64 runs global setup before it loads the specs, so the snapshot can be read at import.
- **R29** All five `'Bonanjo · 6'` literals were replaced (the plan counted three).
- **R30** Stale fixture docblocks rewritten; the `toApiQuery` docblock states only what is true.
- **R31** The backend branch `feat/c1-live-data`, at #206's head, exists only so the client CI pairs with it (cost: delete it after #206 merges).
- **R32** The client PR was opened as a draft so CI would run: the workflow triggers on PRs only.
- **R33** `backend/` is gitignored in the client, so Tailwind's source scan skips the CI checkout.
- **R34** The client docs carry what execution taught (`PHP_FCGI_MAX_REQUESTS`, the stale-answer pattern, the stale-build guard, `\\s` in template literals).
- **R35** The client CI writes the backend's `.env` before Composer installs it (the plan had the order reversed).
- **R36** The prodLog states the reverse-proxy contract: append to `X-Forwarded-For`, never pass a visitor's `X-Device-Id`.

### ▶️ Resume point

Phase C1 is merged. The closing keywords did their job: #205, #208, fo#28 and fo#50–#53 are closed. The backend branch `feat/c1-live-data` is deleted, so the client CI now pairs with this repo's `main` unless a same-named branch exists.

1. **Before any deploy,** provision the rate limiter's own Redis instance (#201, settled 2026-10-18: steps in the prodLog entry, enforced by `app:verify-production-safety` check 9), and read #178 and #182 (still open from Phase B).
2. **Next:** the screens that need authentication (`/connexion`, `/inscription`, `/tarifs`, visit requests, messages), on the same `laravel()` path.
3. **Open follow-ups from this phase:** backend #202, #204, #209 to #216; client fo#54, fo#56 to fo#63.

## 2026-10-19 — Ideas from an agent's video; Phase C2 (accounts) designed and planned

### A walk-through video as the source of a listing (epic #221)

**The user's idea,** inspired by isoglow.dev: agents already film walk-through videos (TikTok). From one video, DrymHome drafts **both** the listing and an isometric figure of the layout, and links the two: tap a room and the video jumps there; play the video and the room lights up. The user wants both halves, to stay ahead as AI raises the bar for every competitor.

**Rules agreed in conversation:**
- **The video stays the source of truth.** The figure is an approximate plan, never a measured one.
- **The agent confirms every drafted point** before anything is published.
- **Contact stays in-app:** phone numbers burned into a video are masked. Location metadata is stripped, as for photos.

**A throwaway spike proved it on a real clip** (a chambre moderne in Ndogbong; the file is `plan/assets/tiktok_clip.m4v`, third-party, never committed). The layout is recoverable from one continuous take, floor tiles work as a ruler, and the caption overlay drafts most of the listing. The user caught two spatial mistakes, and the lessons for the real renderer are recorded on #221:
- **A mirror:** screen Y grows downwards, so the depth axis must be negated, or every view is a mirror image no rotation can undo.
- **A camera angle:** the default 3D view must start from the doorway, as the video does, with a dollhouse cutaway.

**Why it waits:** it needs accounts (C2) and the agent listing flow first.

**The iso-glow skill** (isoglow.dev, MIT) is installed globally at the user's request, from an archive reviewed for prompt injection. The review found none. Local overrides at the top of its `SKILL.md` restore browser verification and make its promotional footer opt-in. Never refresh it with the site's `curl | tar` one-liner.

### Domain facts learned (user, 2026-10-19)

- **A chambre moderne is not a studio.** It's a room in a building, with its own toilet and a kitchen space; a studio is a self-contained flat. The platform has one `Room` type, so it can't tell a chambre moderne from a chambre simple (#220, recommendation: split the type).
- **Agents mostly work alone under an agency name they create, and sometimes in groups that form an agency.** The platform only has free-text `agency_name`, so nothing links agents in one group (#222). **Decided:** real agencies wait until after C2 and the agent listing flow.
- **Agents describe their areas as neighbourhoods,** not arrondissements. **Decided:** they pick from the list search uses, with "Mon quartier n’est pas dans la liste" as a proposal fallback. The list has only 13 Douala neighbourhoods today; Ndogbong, Bonamoussadi and Logbessou are missing (#167, widened).
- **Agents have email addresses,** so email-and-password sign-up works for them.

### Phase C2, accounts

**Spec and plan:** `drim-home-fo/docs/superpowers/specs/2026-10-19-client-app-phase-c2-accounts-design.md` (approved 2026-10-19, amended while planning) and `drim-home-fo/docs/superpowers/plans/2026-10-19-client-app-phase-c2-accounts.md`, in drim-home-fo PR #65.

**The order:**
1. Mockups, approved by the user.
2. Backend account hardening: #225, #224, #223.
3. Backend neighbourhoods: #167, with the list reviewed by the user.
4. The client.

**Key decisions, and why:**
- **The token lives only in a sealed `HttpOnly` cookie on the Nuxt server** (h3's `useSession`, no new dependency). A script can't steal what it can't read.
- **Session writes happen only in requests the browser sends.** This sidesteps C1's lesson that context set in internal calls doesn't survive.
- **The country is asked in the sign-up form, pre-filled with Cameroun.** The backend never lets it change afterwards, because it fences which listings an account sees. A guess from the connection could never be corrected.
- **A bad referral code costs the referral, not the sign-up.**
- **French comes from Laravel** (`APP_LOCALE=fr`), so per-field errors need no translation table in the client.

**Gaps found and filed:**
- #223: the account emails and API messages are English.
- #224: sign-up and sign-in limits were per IP, so strangers on a shared mobile IP block each other.
- **#225:** addresses are case-sensitive on PostgreSQL, so a phone's automatic capital locks a user out, and one inbox can hold two accounts.
- #226: there's no admin way to add a neighbourhood.
- fo#64: messages and `/tarifs` have no part in Phase C.

### ▶️ Resume point

This entry supersedes the resume point above.

1. **Next:** carry out the C2 plan, starting with Task M1 (the mockups). The execution approach is Native, my recommendation, which the user didn't contradict.
2. **The user's gates:** approve the mockups (M3), and review the neighbourhood list (N1).
3. **Before any deploy:** unchanged (#201's Redis instance, #178, #182).

## 2026-10-20 — Pre-launch hardening: slow queries and race conditions

The user raised both mid-C2: "we need to track slow queries in our backend" and "we need to handle race conditions", and set the stance: **hardening before launch, built with optimisation and scalability in mind from day 1.** The order they approved:
1. the sign-up race, fixed inside C2's backend PR;
2. slow-query tracking;
3. a full race inventory.

### What merged (main `afa1baf`, CI 1204 tests)

| PR | What | Closed |
|---|---|---|
| #228 | C2 account hardening, with the sign-up race | #223, #224, #225 |
| #232 | Slow-query tracking; lazy loading forbidden outside production | #229, #230 |
| #240 | The race inventory, and its four medium fixes | #233–#236 |
| #241 | Five low races; the scheduler's locks off the evicting cache | #237, #231 |
| #244 | Role double-click; stale trust score | #238 |
| #245 | A photo change during a publish | #243 |

I merged them on the user's "handle the merging". Each one after the first was merged with `main` first, then its touched areas were tested locally, and it merged only after CI passed on the combined commit. Epic **#239** is closed out except **#242**, which ships with the pricing page.

### Slow-query tracking: decisions worth not relitigating

- **A spike measured it first.** Lazy-loading protection, switched on across the whole suite, found two violations: one real N+1 (#230) and one test-only. So the protection was a switch, not a refactor.
- **Lazy loading throws everywhere except production, and is logged there**, once per model and relation per request or job. *Automatic eager loading was rejected:* it would fix N+1s silently and never log them, and production would behave differently from the tests.
- **The `slow-queries` log:**
  - one query over 250 ms;
  - one request, command or job whose queries add up past 1 s, logged once with the query count, because many quick queries point at an N+1 and a few long ones at an index;
  - every entry names its origin: job, route template, or command;
  - **query values are never written**, and PostgreSQL's own log gets `log_parameter_max_length = 0` for the same reason.
- **`QueryMonitor` is bound scoped.** The queue worker and Octane flush scoped instances per job or request, which is what gives each job its own budget.
- **Not used:**
  - `DB::whenQueryingForLongerThan`: it watches only the default connection and gives no count.
  - Pulse: a new dependency needs its own approval.
- **phpunit pins both thresholds high**, so the suite's migrations don't fill the log.

### The race inventory: how to read it

`plan/audit/race-condition-findings.md` covers every state-changing path: 71 write routes, 5 schedules, the media job and the queued notifications. It lists the gaps, and every protected path with what protects it, so nobody re-audits from scratch. Nothing reached High: money and identity are where a race would have been High, and payments were already correctly locked.

**Correction worth carrying:** `firstOrCreate` / `updateOrCreate` are race-safe here. In Laravel 13 they fall back to `createOrFirst`, which catches the unique violation in a savepoint. They're safe wherever a unique index matches the lookup attributes, which all eight call sites have.

**The user's decisions on #238's five minor items:**
1. Role double-click: fixed.
2. Stale trust score: fixed.
3. Double subscribe: **#242, to be fixed when the pricing page is built**, because it needs the client to send an `Idempotency-Key`. Recorded on fo#64.
4. Avatar orphan: won't fix; storage only.
5. Photo change during a publish: #243, fixed after #240 and #241.

### Invariants the fixes rely on

- **A guard in a locked transaction reads the locked row,** never the passed-in model. That one gap was behind #234 and #235.
- **Lock order is users, then properties.** Report and visit locks come before the trust-score lock. No path takes them the other way.
- **The rate limiter's store increments atomically** (Redis, #201). The login lockout counts with `RateLimiter::increment()` before the password check.
- **The scheduler's overlap locks live on the limiter's non-evicting instance** (`Schedule::useCache(config('cache.limiter'))`).
- **The worker's `--timeout` stays below `retry_after`** (60 s against 90 s), and the database queue dispatches after commit. `ProcessMediaUpload`'s idempotence assumes both.
- **A partial unique index hardcodes an enum value.** `identity_verifications_one_pending_per_user_unique` says `'pending'`, so renaming that case needs a migration.

### How race tests are written here

- **A stale model:** load it, change its row behind it, call the service.
- **A competing write from a `DB::listen` hook**, landing after the read the race exploits. **It must land outside the code's savepoint.** A `creating` hook lands inside it and is rolled back with the loser, which makes a correct fix look broken.
- **Lock order, pinned by the SQL sequence** (the `for update` comes first), with a mutation that removes the lock.
- **An atomic fix has no gap,** so its test runs the competitor in the gap when there is one, and after otherwise (the OAuth `Cache::add` and role `insertOrIgnore` tests).

### A standing rule from the user

**The official Laravel docs are the source of truth for implementation.** Check `search-docs` for every framework API, and prefer the documented one. This changed two choices in #232: `Queue::before`/`after` over raw event listeners, and `Route::current()` over the undocumented `RouteMatched`. Two departures are recorded in devLog:
- a failing job is caught with `Event::listen`, because the `Queue` facade documents no hook;
- the log channel uses `days`, which the installed `LogManager` reads, where the docs say `max_files`.

### Traps this work hit

- **`queue:work` inside the suite stops after one job with exit 12.** It shares the suite's process, which is past the worker's 128 MB default by then. The fix is `--memory=4096`.
- **The array cache store has no atomic `add`;** a test of one needs Redis. CI runs Redis 8.
- **Console events reach the event bus in tests only with `WithConsoleEvents`.**
- **PostgreSQL quotes `"aggregate"` in count queries.** A SQL pattern without the quotes made a lock-order test fail for the wrong reason, so it had to be proven separately.
- **Python's `write_text` writes CRLF on Windows.** Mutation scripts must restore files from bytes.
- **A slip:** a diagnostic `tinker` line created a user in the dev database. It was removed with its profile and role rows, and reported. Never put model-creating code in a diagnostic command.

### Before any deploy (on top of the above)

prodLog's 2026-10-20 entries carry the steps:
- PostgreSQL's slow-statement settings and `pg_stat_statements`;
- the duplicate probe before #241's index migration;
- **deploy #241 outside 02:00–09:00 UTC**, because the scheduler's locks change store;
- the probe before #228's email migration.

### ▶️ Resume point

This entry supersedes the resume point above.

1. **Next:** C2 continues. The user's gates: **approve the mockups (fo#66, M3)** and **review the neighbourhood list (N1)**. Then the client tasks C0–C10.
2. **The pricing page, whenever it's planned, includes #242** (fo#64).
3. **Before any deploy:** #201's Redis instance, #178, #182, and the steps above.

## 2026-12-24 and 25 — Docker, repository visibility, the API home page, and accounts (C2) merged

This entry supersedes the resume points above.

### Decisions by the user

- **Docker replaces Laragon and Herd.** Valkey replaces Redis, because of Redis's licence. The driver and variable names stay `redis`.
- **No comments in code.** Comments can carry a prompt injection or hide unwanted behaviour. Reasons go in `docs/`.
- **The backend and the client are public during development; the admin app stays private.** Decided on 25 December, because private repositories used up the CI allowance. All of them go private before production holds client data. Until then, nothing confidential goes in an issue, a pull request or a commit.
- **Launch in Cameroon only.** Other countries come later.
- **Payments:** CinetPay is dropped. MeSomb comes next, then DigitWace (#264). Flutterwave and Paystack stay, switched off, to be built later.
- **Early renewal keeps the days left** on the current subscription (#257).
- **The API home page** is approved and merged (#270). three.js is allowed only in `resources/home/`. Swagger stays closed in production (#269).
- **"One yes" covers** the commit, the push and the pull request of the branch discussed. Each merge needs its own.

### Merged into `drim-home`

- #265 Docker, #266 comments removed, #267 security updates (PHP 8.4.29 minimum), #270 home page, #271 escrow wording removed from the API docs.
- **#274 (closes #272): a device is its `X-Device-Id`, not its name.** Two "Chrome · Android" phones used to sign each other out, and an intruder with a similar browser raised no alert. It has one migration, to run before the new code takes traffic (prodLog).

- **#282 (closes #256): private chat channels accept API tokens.** The authorisation route is now `/api/v1/broadcasting/auth`.
- **#275 is settled:** an agent's name is locked while their identity check is under review and after approval. Changing the phone clears `phone_verified_at` (#280).

### The client, `drim-home-fo`

- **Accounts (C2) are merged** (drim-home-fo#76, `b36147c`): sign-up, sign-in, email confirmation, password reset and the account page.
- **Then** the npm security updates (drim-home-fo#81) and the sign-out fix (drim-home-fo#82). `main` is `ae9b5a8`.
- The as-built reasons are in the client's C2 spec, section 3.

### Traps this work hit

- **`PATCH` and unknown fields:** Laravel ignores them and answers 200, so a form can say "saved" when nothing changed. Compare a new client route with the form request before writing it.
- **A path must be checked after the browser's rules are applied:** `/.//evil.example` resolves to `//evil.example`.
- **Git Bash rewrites arguments that look like paths,** regular expressions included. A deliberate break that never applied looks like a passing test, so make the script fail when its text isn't found.
- **Client builds and server tests** need `NUXT_API_BASE` and `NUXT_MEDIA_ORIGIN` set to `http://localhost:8000`.

### ▶️ Resume point

1. **Next, proposed: the agent listing screens** in the client (identity check, property and photos, listing, my listings). The plan awaits the user's approval, and no code is written.
2. **Then, in an order to choose:** social sign-in (C3), saved listings (C4), visit requests (C5), messages and `/tarifs` (drim-home-fo#64).
3. **Messages need** a Nuxt route that forwards `/api/v1/broadcasting/auth`.
4. **The video-to-isometric feature (#221)** follows the listing screens, because agents need somewhere to upload the video.
5. **Later:** #255, #273, and payments (#264, which needs a MeSomb test application and DigitWace's documentation from the user).
6. **Before any deploy:** the earlier lists still apply, plus the migration of #274, and the repositories go private.
