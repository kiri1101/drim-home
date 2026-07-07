# Security Audit — drim-home backend

<!-- AUDIT-STATUS: IN_PROGRESS -->

_Audit target: `D:\laragon\www\drim-home` — Laravel 13, PHP 8.4, Sanctum 4 (token auth), Socialite, Reverb, PostgreSQL._
_Attacker models: anon (unauthenticated), user (authenticated renter), agent (role:agent), admin (role:admin)._

## Scope and method
Read-only source review of the full attack surface:
- routes/api.php (~105 routes) + bootstrap/app.php middleware aliases + routes/channels.php.
- The 3 custom middleware (EnsureRole, EnsureActiveAccount, EnsureIdVerified).
- Auth (email/password + Socialite OAuth + PKCE state service), all 7 Policies, Form Requests, API Resources.
- Services for every domain (Auth, Chat, Listing/Media, Visit, Review, Report, Verification, Payment, Subscription, Profile, Admin).
- Config: sanctum.php, cors.php, verification.php, .env.example; AppServiceProvider (rate limiters, doc gating).
- Injection sweep (whereRaw/DB::raw/selectRaw/orderByRaw), mass-assignment sweep (all/fill), dangerous-function sweep (eval/exec/unserialize).
- Supply chain: composer audit (24 advisories across 12 packages), installed versions from composer.lock, wildcard constraints in composer.json.

composer audit summary: 24 advisories / 12 packages — 1 critical (dedoc/scramble RCE), several high (laravel/framework, symfony/http-kernel, symfony/mime, phpseclib), the rest medium/low (guzzle, symfony/routing, http-foundation, mailer, yaml, polyfill-intl-idn).

Overall: the application-layer authorization model is strong — UUID route keys, owner/party-scoped policies, participant checks in chat, server-set ownership fields, PII kept out of cross-user resources, signed one-shot OAuth state, webhook signature + server-side re-verification. The material risk is concentrated in out-of-date dependencies plus a few low-severity hardening gaps.

---

## Findings (most severe first)

### [SEC-1] Critical-rated RCE in dedoc/scramble (installed 0.13.17)
**Severity:** High (advisory severity Critical; downgraded for reachability, see below)
**Location:** composer.json:20 ("dedoc/scramble": "*"), installed dedoc/scramble v0.13.17 (composer.lock). Advisory CVE-2026-44262 / GHSA-4rm2-28vj-fj39 (affected >=0.13.2,<0.13.22).
**Description:** Scramble evaluates user-controlled input contained in validation rules while generating OpenAPI docs, allowing remote code execution. Installed 0.13.17 is inside the vulnerable range.
**Impact:** If the Scramble docs generation endpoint is reachable by an attacker (local dev, and the test/staging VPS where AppServiceProvider::configureApiDocs exposes docs to authenticated admins), a crafted request can achieve RCE on the app server. Mitigating factors that lower real-world severity: (a) dedoc/scramble is require-dev, so composer install --no-dev omits it from production; (b) AppServiceProvider calls Scramble::ignoreDefaultRoutes in production; (c) non-local access is gated to role:admin. Residual exposure: dev machines and any non-production environment where docs are enabled.
**Recommendation:** Upgrade Scramble to >=0.13.22 and pin an explicit caret constraint (^0.13.22) instead of *. Confirm --no-dev is used for every production deploy and that no non-prod environment exposes doc generation to untrusted users.
**Acceptance criteria:** composer audit no longer lists dedoc/scramble; composer.json has a bounded constraint; a deploy check asserts scramble is absent from the production vendor tree.

### [SEC-2] Outdated laravel/framework (13.3.0) — CRLF injection + signed-URL path confusion
**Severity:** High
**Location:** composer.json:12 ("laravel/framework": "^13.0"), installed laravel/framework v13.3.0 (composer.lock). Advisories GHSA-5vg9-5847-vvmq / CVE-2026-48019 (CRLF injection in the default email validation rule, High, affected >=13.0.0,<=13.9.0) and GHSA-crmm-hgp2-wgrp (Temporary Signed URL Path Confusion, Medium, affected >=13.0.0,<13.12.0).
**Description:** The pinned framework build predates two security releases. The email rule is used directly in RegisterRequest, LoginRequest, and SocialCallbackRequest, so the CRLF-injection code path is exercised on unauthenticated endpoints.
**Impact:** CRLF injection via the email rule can enable header injection where the validated value is later used in a header/URL context; signed-URL path confusion can let crafted paths pass signature checks. Reachable pre-auth through the register/login validators.
**Recommendation:** composer update laravel/framework to >=13.12.0 (latest 13.x). Re-run composer audit and the test suite.
**Acceptance criteria:** Installed framework >=13.12.0; both advisories clear in composer audit.

### [SEC-3] Outdated symfony/http-kernel (8.0.8) — HTTP method-filter bypass
**Severity:** High (low reachability in this app)
**Location:** transitive dep, installed symfony/http-kernel v8.0.8 (composer.lock). Advisory CVE-2026-45075 (affected >=8.0.0,<8.0.12).
**Description:** A HEAD request can bypass a methods GET filter in the Symfony IsGranted / IsSignatureValid / IsCsrfTokenValid attributes.
**Impact:** In apps relying on those attributes for authorization, a HEAD request slips past the guard. This codebase authorizes via Laravel middleware/policies rather than Symfony attributes, so direct exploitation is not evident, but the vulnerable component is installed and pulled into the request lifecycle.
**Recommendation:** composer update to pull symfony/http-kernel >=8.0.12. Keep Symfony components on the latest patch line.
**Acceptance criteria:** symfony/http-kernel >=8.0.12; advisory clears.

### [SEC-4] Outdated Symfony Mime/Mailer — CRLF / SMTP / header injection
**Severity:** High (low reachability, no user-controlled mail path observed)
**Location:** transitive deps, installed symfony/mime and symfony/mailer (8.0.x line, composer.lock). Advisories CVE-2026-45067 (CRLF/SMTP command injection via Mime Address, High), CVE-2026-45070 (header injection via mime parameter names, Medium), CVE-2026-45068 (argument injection in SendmailTransport, Medium). Affected ranges include >=8.0.0,<8.0.12.
**Description:** Multiple email-layer injection flaws in the installed Symfony Mime/Mailer components.
**Impact:** Exploitable only where the app constructs email addresses/headers from user input and sends mail. The reviewed code uses database-channel notifications and no user-controlled Mailer send path was found, so current reachability is low; risk rises the moment an email feature (password reset, notification email) is added.
**Recommendation:** composer update Symfony components to >=8.0.12 / latest patch. Add the upgrade before shipping any outbound-email feature.
**Acceptance criteria:** Symfony mime/mailer >=8.0.12; advisories clear.

### [SEC-5] Outdated phpseclib — OID decode DoS + AIA SSRF
**Severity:** High (reachability depends on Apple OAuth / cert paths)
**Location:** transitive dep, installed phpseclib/phpseclib (3.0.x line, composer.lock). Advisories CVE-2026-44167 (OID amplification DoS in ASN1 decodeOID, High), AIA X.509 SSRF (Medium), CVE-2026-40194 (variable-time HMAC compare, Low).
**Description:** phpseclib is used for RSA/JWT and X.509 handling (e.g. Apple Sign-In client-secret JWT signing, AWS SDK). The installed line is vulnerable to a decode-time DoS and to certificate-validation-driven outbound requests (SSRF).
**Impact:** If Apple OAuth or any cert-parsing path processes attacker-influenced data, a crafted OID can cause CPU/memory exhaustion (DoS), and AIA fetching can be steered to attacker URLs (SSRF).
**Recommendation:** composer update phpseclib/phpseclib to >=3.0.54.
**Acceptance criteria:** phpseclib >=3.0.54; advisories clear.

### [SEC-6] Outdated guzzlehttp/guzzle (7.10.0) + guzzlehttp/psr7 (2.9.0) — CRLF / host confusion / proxy downgrade
**Severity:** Medium
**Location:** transitive deps, installed guzzlehttp/guzzle 7.10.0, guzzlehttp/psr7 2.9.0 (composer.lock). Advisories CVE-2026-55767, CVE-2026-55568 (guzzle, <7.12.1); CVE-2026-55766, CVE-2026-49214, CVE-2026-48998 (psr7, <2.12.1 / <2.10.2).
**Description:** The HTTP client stack is behind on security patches: dot-only cookie-domain matching, silent HTTPS-to-cleartext proxy downgrade, CRLF injection in start-line/URI, and host confusion via authority reinterpretation.
**Impact:** Guzzle backs the Laravel HTTP client, which this app uses for outbound CinetPay charge/verify (PaymentService), Socialite token exchange, and MaxMind. CRLF/host-confusion issues can matter when any part of an outbound URL/header is influenced by data (gateway responses, provider metadata). Proxy-downgrade matters in proxied deployments.
**Recommendation:** composer update to guzzle >=7.12.1 and psr7 >=2.12.1.
**Acceptance criteria:** Both packages at patched versions; advisories clear.

### [SEC-7] Outdated Symfony routing / http-foundation / yaml / polyfill-intl-idn
**Severity:** Medium (routing/http-foundation) to Low (yaml/idn)
**Location:** transitive deps (composer.lock). Advisories CVE-2026-48784 + CVE-2026-45065 (symfony/routing UrlGenerator off-route / off-site host injection, Medium); CVE-2026-48736 (symfony/http-foundation IpUtils IPv6 SSRF-filter bypass, Medium); CVE-2026-46644 (polyfill-intl-idn, Low); CVE-2026-45304/45305/45133 (symfony/yaml billion-laughs / ReDoS / stack-exhaustion, Low).
**Description:** Assorted medium/low Symfony component flaws. The routing UrlGenerator issues (off-site host injection, dot-segment normalization) are most relevant since route() is used throughout (e.g. notify_url generation in PaymentService).
**Impact:** Potential open-redirect / URL-collapse if generated URLs incorporate untrusted segments; DoS via crafted YAML if YAML parsing ever touches untrusted input (not currently observed).
**Recommendation:** A single composer update on the Symfony 8.0.x line pulls the patched releases for all of these. Do it as one batched dependency-refresh PR covering SEC-2 through SEC-7.
**Acceptance criteria:** composer audit returns zero advisories (or only accepted, documented exceptions).

### [SEC-8] Wildcard version constraints (laravel/reverb, dedoc/scramble)
**Severity:** Medium
**Location:** composer.json:13 ("laravel/reverb": "*"), composer.json:20 ("dedoc/scramble": "*").
**Description:** Two dependencies are pinned to * , accepting any published version with no upper bound. This is a supply-chain / reproducibility hazard: a future release (including a malicious or breaking one) is silently eligible, and (as SEC-1 shows) there is no floor keeping the tree ahead of a known-vulnerable version.
**Impact:** composer update can pull an arbitrary/compromised major version. Combined with the scramble RCE, * is exactly the constraint that lets a bad version land unnoticed. It also defeats the pin-away-from-a-vuln safety that bounded constraints provide.
**Recommendation:** Replace both with bounded caret constraints (e.g. laravel/reverb ^1.10, dedoc/scramble ^0.13.22). Commit composer.lock and rely on it for reproducible installs.
**Acceptance criteria:** No * constraints remain in composer.json; both resolve to explicit, patched floors.

### [SEC-9] Login user-enumeration via response timing
**Severity:** Low
**Location:** app/Services/Auth/AuthService.php:105 (if (! $user || ! Hash::check($password, $user->password ?? ''))).
**Description:** When the email does not exist, $user is null and PHP short-circuits the ||, so the expensive Hash::check (bcrypt/argon) is never executed. Existing-email attempts run the hash; non-existing-email attempts return almost immediately. The JSON message is identical for both, but the timing difference is measurable.
**Impact:** An attacker can distinguish registered vs unregistered emails by response latency, enabling account enumeration to seed targeted phishing / credential-stuffing. anon reachable.
**Recommendation:** Always perform a constant-work hash comparison against a dummy hash when the user is missing, so both branches spend comparable time. Note that register (unique:users,email) and referral (exists:profiles,referral_code) also leak existence via 422; decide whether that is acceptable for those flows.
**Acceptance criteria:** Login response timing for existing vs non-existing emails is statistically indistinguishable; a regression test asserts a dummy-hash comparison runs on the not-found path.

### [SEC-10] Typing indicator broadcast without participation check
**Severity:** Low
**Location:** app/Http/Controllers/Api/V1/Chat/ConversationController.php:75-87 (typing()); contrast with showConversation / markAsRead / listMessages / sendMessage which all call ChatService::ensureParticipant.
**Description:** typing() fires TypingStarted / TypingStopped for the route-bound conversation without verifying the caller is a participant. Every other conversation action enforces participation via ChatService.
**Impact:** Any authenticated user who knows or guesses a conversation UUID can inject typing events. Broadcast delivery is still gated by routes/channels.php (only real participants receive), so this is limited to spoofing a "user is typing" indicator to genuine participants (nuisance / social-engineering) and confirming a conversation UUID exists (route-model binding already 404s on unknown UUIDs). No message content is exposed. user reachable.
**Recommendation:** Call ChatService::ensureParticipant($conversation, $user) (or add a policy) at the top of typing() before dispatching the events.
**Acceptance criteria:** A non-participant POST to /conversations/{uuid}/typing returns 403; a negative test covers it.

### [SEC-11] Profile fillable includes moderation status (latent mass-assignment)
**Severity:** Low
**Location:** app/Models/Profile.php:44-59 (status listed in the Fillable set); consumed by app/Services/Profile/ProfileService.php:26 ($profile->fill($data)).
**Description:** status (the ProfileStatus enum that drives suspension via EnsureActiveAccount / User::isSuspended) is mass-assignable. Today it is shielded only because UpdateProfileRequest omits status from its rules, so $request->validated() never carries it into fill(). There is no model-level guard (no $guarded, status not excluded).
**Impact:** Not currently exploitable via the profile endpoint. But it is a latent privilege / moderation-bypass: any future code path that fills the Profile with less-strictly-filtered data (->update($request->all()), a bulk importer, an admin form reusing the model) would let a user set their own status to ACTIVE and self-lift a suspension, or otherwise tamper with moderation state. user reachable if such a path is ever introduced.
**Recommendation:** Remove status (and reconsider country_id) from the mass-assignable set and mutate them only through explicit service methods (as UserModerationService already does). Do not rely solely on the form-request whitelist for a security-critical column.
**Acceptance criteria:** status is not mass-assignable; a test asserts Profile create/fill ignores a status key from request-shaped input.

### [SEC-12] Login/registration brute-force protection is coarse (per-IP only, no account lockout)
**Severity:** Low
**Location:** routes/api.php:52 (Route::prefix('auth')->middleware('throttle:10,1')), covering register/login/social; limiters defined in app/Providers/AppServiceProvider.php:64-68.
**Description:** The auth group allows 10 requests/minute, keyed by IP. There is no per-account failed-login counter and no lockout/backoff. Password reset does not exist as a route (so no gap there), but login/register share one IP bucket.
**Impact:** 10/min/IP (about 600/hr) permits slow credential stuffing, and distributed/botnet sources bypass the per-IP cap entirely since there is no per-account throttle. anon reachable.
**Recommendation:** Add a tighter, per-(email+IP) limiter on login (composite key + Auth::attempt lockout), lower the login cap, and consider exponential backoff or CAPTCHA after N failures. Keep register on a separate limiter to avoid coupling.
**Acceptance criteria:** Repeated failed logins for one account are throttled independently of IP; a feature test asserts lockout after the configured threshold.

### [SEC-13] Self-service agent role at registration with no identity gate on listing publish
**Severity:** Low — needs verification (may be an intentional business decision)
**Location:** app/Http/Requests/Auth/RegisterRequest.php:39 (role accepts Renter or Agent); app/Services/Auth/AuthService.php:59 (assignRole); publish path routes/api.php:113 (POST /listings/{listing}/publish under role:agent only, no verified.id); app/Services/Listing/ListingService.php:52-57.
**Description:** Any anonymous user can register directly as agent (no admin approval, no KYC) and then create and publish listings to ACTIVE. Reviews and visit-booking require verified.id, but listing creation/publishing does not. So an unverified self-declared agent can put live listings in front of renters.
**Impact:** Enables listing fraud/spam (fake properties) from unverified accounts, undermining marketplace trust. Not a memory-safety / authz bug, an abuse/trust surface. Whether acceptable depends on product intent (KYC may be deliberately deferred to the visit stage).
**Recommendation:** Confirm intended policy. If agents should be vetted, gate POST /listings and/or publish behind verified.id (or an admin-approval flag), or restrict self-service registration to Renter and promote to Agent after verification.
**Acceptance criteria:** Product decision recorded; if gating is chosen, an unverified agent receives 403 on publish and a test covers it.

### [SEC-14] Sanctum tokens minted with wildcard abilities
**Severity:** Info / hardening
**Location:** app/Services/Auth/AuthService.php:151 and app/Services/Auth/SocialAuthService.php:197 (createToken with no abilities argument, so wildcard star abilities).
**Description:** Every issued token carries full wildcard abilities. There is no differentiation (read-only vs write, or step-up scope for sensitive actions).
**Impact:** A leaked token grants the entire account capability set. Acceptable for a first-party SPA, but there is no scope-limiting for special cases (e.g. a long-lived integration token).
**Recommendation:** If/when non-first-party or restricted tokens are introduced, assign explicit abilities and check with tokenCan. Consider SANCTUM_TOKEN_PREFIX to enable secret-scanning of leaked tokens.
**Acceptance criteria:** N/A for first-party flow; tracked as hardening.

### [SEC-15] CORS wildcard headers/methods with credentials
**Severity:** Info / hardening
**Location:** config/cors.php:20,31,37 (allowed_methods wildcard, allowed_headers wildcard, supports_credentials true).
**Description:** Credentials are allowed and headers/methods are wildcarded. Crucially, allowed_origins is an explicit allow-list (localhost + FRONTEND_URL) with no wildcard and no broad allowed_origins_patterns, so the dangerous credentials-plus-reflected-any-origin combination does not occur.
**Impact:** Low, origin is bounded. The main flow is Bearer-token (not cookie), so the credentialed-CORS surface is small. Wildcard headers/methods are a mild over-permission.
**Recommendation:** Tighten allowed_methods to the verbs actually used and allowed_headers to the set the SPA sends. Ensure production FRONTEND_URL is set and no localhost origins ship to prod.
**Acceptance criteria:** Production CORS lists only the real frontend origins and a bounded header/method set.

### [SEC-16] APP_DEBUG=true in committed .env.example
**Severity:** Info
**Location:** .env.example (APP_ENV=local, APP_DEBUG=true; REVERB_APP_KEY=drim-home-key / REVERB_APP_SECRET=drim-home-secret as example defaults). The real .env is present on disk but NOT git-tracked (verified via git ls-files), so no live secret is committed.
**Description:** The example env ships debug on. If copied verbatim to a server, APP_DEBUG=true would leak stack traces / config in error responses, and the placeholder Reverb key/secret would be weak if not overridden.
**Impact:** Only if the example is deployed without hardening. AppServiceProvider already fails fast on missing verification pepper / MaxMind key in non-local, which reduces blind-copy risk, but it does not assert APP_DEBUG=false.
**Recommendation:** Keep .env.example as-is for local, but add a deploy checklist / runtime assertion that production has APP_DEBUG=false and a non-default REVERB_APP_SECRET. Consider failing boot when APP_ENV=production and APP_DEBUG=true.
**Acceptance criteria:** Production APP_DEBUG=false enforced/documented; Reverb secret non-default in every non-local env.

---
## Verified healthy (checked and found sound)
- AuthZ / IDOR (core): UUID route keys via HasUuid (internal ints never exposed). Every mutating resource authorizes ownership/party: PropertyPolicy, MarketActivityPolicy, MediaPolicy (resolves morph to owning property), MessagePolicy (sender-only), VisitPolicy (party / renter-only), ReviewPolicy (visible-or-involved-or-admin). Nested resources scoped in services: ChatService::ensureParticipant, VisitService party checks, SavedListingController uses the request user savedListings relation, NotificationController::read uses user notifications findOrFail, SessionController::destroy uses request user tokens find id (no cross-user token deletion).
- Registration privilege escalation: blocked. RegisterRequest restricts role to Renter or Agent via Rule::in; assignRole uses firstOrFail on the Role table. No admin self-grant at signup.
- Mass assignment: listing/visit/property/message ownership fields are set server-side; ListingService::store forces status=DRAFT and derives user_id from the relation; VisitService::book sets renter_id/agent_id from auth plus listing. No update-with-request-all on models with sensitive columns (only exception noted in SEC-11).
- File uploads: property media (StoreMediaRequest) enforces mimes plus mimetypes double-check, 50MB cap, max 10, no SVG; chat files (SendMessageRequest) enforce per-type mimetypes plus 10MB cap; ID verification (SubmitVerificationRequest) restricts to jpg/png/pdf, 5MB, stored on the private local disk. Filenames are framework-generated (hashed), no path traversal; downloads use Storage::download (attachment) from private disks, gated by admin/participant checks.
- Injection: all selectRaw / havingRaw / DB::raw uses are constant strings or parameter-bound placeholders; listing search sort is whitelisted (in_array sortBy allowedSorts strict); filter/UUID values resolved through Eloquent bindings. No string-interpolated SQL. No eval/exec/system/unserialize/extract.
- Webhook (CinetPay): PaymentWebhookController::verifySignature computes HMAC-SHA256 over the raw body and compares with hash_equals BEFORE any processing; PaymentService::handleWebhook is idempotent on completed status, re-verifies the transaction server-to-server via the payment/check endpoint, cross-checks the amount (bccomp) before completing, and does the state change inside a lockForUpdate transaction. No trust in webhook-supplied amounts.
- OAuth / SSRF / open redirect: OAuthStateService issues HMAC-signed (APP_KEY), TTL-bound, one-shot (cache-nonce) state carrying a PKCE verifier; consume validates signature (hash_equals), version, expiry, and replay. Social email-collision policy rejects account takeover. PaymentService::resolveReturnUrl validates the return URL host against app.frontend_url (open-redirect defense). All outbound HTTP targets (CinetPay base URL, provider endpoints, notify_url via route) are config/app-derived, not user-controlled.
- PII discipline: PublicUserResource (cross-user embed) omits email/phone/verification timestamps; full-PII UserResource used only on self endpoints; AdminUserResource (PII) is admin-only; VisitResource uses the public shape for both parties (agent view adds trust signals, not contact PII). Verification document numbers are HMAC-peppered (VerificationService::hashDocumentNumber) with a boot-time assertion that the pepper is set in non-local.
- Middleware chain: authenticated group is auth:sanctum plus active plus throttle:api; role:agent / role:admin layer correctly; verified.id gates reviews/visit-booking; EnsureActiveAccount locks out suspended users on every authenticated request; suspension also revokes all tokens (UserModerationService::suspend). All 11 admin route groups carry role:admin.
- Admin safety guards: UserModerationService blocks self-suspension, self-demotion, and removing the last administrator.
- Broadcast auth: routes/channels.php restricts the user channel to id match and the conversation channel to active participants.
- Rate limiting: sensitive (5/min) on verification submit plus report submit; webhook (60/min) on the CinetPay callback; api (60/min) baseline. Sanctum token expiry set (30-day default, configurable).
- Secrets: no hardcoded credentials in code; .env is not git-tracked; config reads secrets from env (services.cinetpay, verification.hash_pepper, geoip.license_key).

## Notes for the consolidation / issue tracker
- SEC-2 through SEC-7 are best remediated as one batched dependency-refresh PR (composer update on framework plus symfony line plus guzzle/psr7 plus phpseclib), then re-run composer audit to confirm zero advisories. SEC-1 (scramble) and SEC-8 (wildcards) require composer.json constraint edits, not just an update.
- SEC-13 needs a product decision before it is actioned (may be intentional).

<!-- AUDIT-STATUS: COMPLETE -->
