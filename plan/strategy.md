# Find Your Apartment — Strategy

## Purpose
This file contains refined ideas that have been validated during the planning phase and are ready for implementation.

---

## Technical Architecture (confirmed 2026-04-03, reviewed 2026-04-04)

### Stack
- **Backend:** Laravel 13 + PHP 8.4 (API-only, Sanctum auth)
- **Frontend:** Nuxt PWA (consumes Laravel API)
- **Database:** PostgreSQL
- **Real-time:** Laravel Reverb (WebSocket chat)
- **Payments:** CinetPay official PHP SDK (MTN MoMo, Orange Money, Visa, MC)
- **Maps:** Leaflet + OpenStreetMap tiles, Nominatim geocoding (Google fallback)
- **New packages:** laravel/socialite, laravel/reverb, socialiteproviders/apple, intervention/image

---

### Global Conventions

#### 1. Strings over Enums
All database columns that represent status/type values use `string()` — never `enum()`.

- DB stores plain strings (`'draft'`, `'active'`, `'renter'`)
- PHP string-backed Enums define valid values + `label()` methods
- Models cast columns to their respective Enums via `casts()`
- Validation at application layer via Enum rules

**Why:** PostgreSQL enum types require migrations to add values. String columns need only a PHP Enum update — no migration, no downtime.

**Existing migrations to refactor:**
- `profiles.active_name`, `profiles.status`
- `locations.type`
- `market_activities.type`, `market_activities.status`
- `media.type`

#### 2. SoftDeletes — Applied Broadly
SoftDeletes on all tables **except** append-only system tables.

**SoftDeletes YES:** users, profiles, roles, role_user, properties, property_types, locations, amenities, amenity_categories, media, market_activities, identity_verifications, renter_situations, search_preferences, saved_listings, saved_search_alerts, wallets, visits, disputes, reports, reviews, trust_scores, conversations, conversation_participants, messages, notification_types, user_notification_preferences, subscription_plans, subscription_features, user_subscriptions

**SoftDeletes NO (append-only):** verification_audit_logs, wallet_transactions, payment_transactions, platform_settings, plan_feature pivot, amenity_property pivot, notifications (Laravel)

#### 3. Foreign Key Strategy
- **`restrictOnDelete()`** — default on all FKs. Prevents accidental hard-delete cascading. App-layer handles soft-delete cascading via Eloquent `deleting` event.
- **`nullOnDelete()`** — only on audit/log FKs: `performed_by`, `reviewed_by`, `resolved_by`, `appeal_resolved_by`, `deleted_by`, `sender_id` (messages). Child record survives independently.
- **`cascadeOnDelete()`** — only on pure pivot tables without SoftDeletes: `amenity_property`, `plan_feature`.
- **Every `_id` column must have an explicit FK constraint** — no exceptions.

#### 4. Performance Optimization
- **Composite indexes** on frequently queried column combinations
- **FK columns** auto-indexed via `foreignId()`
- **`deleted_at`** included in composite indexes where SoftDeletes is used
- **Eager loading** relationships in API resources to prevent N+1
- **Cursor pagination** for chat messages, offset pagination elsewhere
- **`select()`** on heavy queries — never `SELECT *` on joined tables

Key indexes per table:
| Table | Indexes |
|-------|---------|
| `market_activities` | `[status, type, available_from]`, `[property_id, status]` |
| `properties` | `[location_id, property_type_id, is_furnished]`, `bedrooms` |
| `visits` | `[status, escrow_deadline_at]`, `[renter_id, status]`, `[agent_id, status]`, `[scheduled_at]` |
| `messages` | `[conversation_id, created_at]` |
| `reviews` | `[agent_id, is_visible, created_at]` |
| `wallet_transactions` | `[wallet_id, created_at]`, `[wallet_id, type]` |
| `disputes` | `[status, created_at]`, `[visit_id]` |
| `reports` | `[reportable_type, reportable_id, status]` |
| `notifications` | `[notifiable_id, notifiable_type, read_at, created_at]` |
| `saved_listings` | `[user_id, created_at]` |
| `locations` | `[parent_id, type]`, `[name]` |
| `trust_scores` | `[score]` |
| `user_subscriptions` | `[user_id, status]`, `[ends_at, status]` |

#### 5. UUID for External API Exposure (confirmed 2026-04-04)
Every model table has a `uuid` column (auto-generated, unique, not null). Integer `id` remains the internal PK for FK joins.

- **External layer** (API resources, route model binding, form request validation) uses `uuid` exclusively — never expose integer IDs
- **Internal layer** (FK columns, DB queries, service logic) uses integer `id` — faster joins, smaller indexes
- `HasUuid` trait (`App\Models\Concerns\HasUuid`) auto-generates UUID on `creating` event and sets `getRouteKeyName()` to `uuid`
- Form requests validate with `exists:table,uuid` instead of `exists:table,id`
- Services resolve incoming UUIDs to internal IDs before DB operations
- API resources return `uuid` as the `id` field

#### 6. Social Auth Enum (confirmed 2026-04-04)
Social providers use `App\Enums\SocialProvider` enum (Google, Facebook, Apple). Controller methods accept `SocialProvider` via Laravel implicit enum binding. User model casts `social_provider` to the enum.

#### 7. API Resource Nesting Strategy (confirmed 2026-04-04)
- **Detail endpoints** (show): return fully nested related objects (e.g., PropertyResource with owner, propertyType, location, amenities, media)
- **Collection endpoints** (index/search): use `whenLoaded()` for conditional nesting — only includes relations that were eager-loaded
- **Never nest deeper than one level** — e.g., listing → property → location, but not listing → property → location → parent
- Related models return `{ id (uuid), name, ... }` objects instead of raw `_id` integers

#### 8. Translation Strategy (deferred to post-MVP, confirmed 2026-04-04)
Two separate translation concerns:

**UI Labels (implement from day one):**
- Laravel's built-in localization: `__()` helpers, `lang/` files
- French as default, English as secondary
- Low effort, zero DB overhead

**User-Generated Content (deferred):**
- **Recommended approach:** Spatie Laravel Translatable (`spatie/laravel-translatable`)
- Stores translations as JSON per column: `{"fr": "Appartement meublé", "en": "Furnished apartment"}`
- Transparent accessor: `$property->title` returns the current locale's value
- No schema changes when adding languages — just JSON key expansion
- Apply to: property titles, descriptions, amenity names, review text
- **When to implement:** when expanding beyond French-speaking Cameroon (Anglophone regions, other CEMAC countries)
- **Alternative considered:** separate `translations` table with polymorphic relation — more normalized but more complex queries, less suitable for this use case

#### 9. App-Layer Soft-Delete Cascading
When a model is soft-deleted, Eloquent `deleting` event soft-deletes related children:
```php
static::deleting(function (User $user) {
    if ($user->isForceDeleting()) return;
    $user->wallet()->delete();
    $user->visits()->delete();
    $user->reviews()->delete();
    // etc.
});
```

---

### Existing Schema Corrections

**`locations`** — add missing `name` string NOT NULL column
**`media`** — add `mime_type` string NULLABLE, `size` unsignedInteger NULLABLE, `alt_text` string NULLABLE
**`profiles`** — add `agency_name` string NULLABLE, `zone_coverage` jsonb NULLABLE, `years_experience` smallInteger NULLABLE, `bio` text NULLABLE, `avatar_url` string NULLABLE

---

### Database Schema (by domain)

#### Roles — Model + Pivot Table

**Decision:** Role model with `roles` table + `role_user` many-to-many pivot. Not enum column, not Spatie.

**`roles`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| name | string | unique: `renter`, `agent`, `admin` |
| label | string | display: `Renter`, `Agent`, `Admin` |
| description | string NULLABLE | |
| timestamps, softDeletes | | |

Seeded via `RoleSeeder`.

**`role_user` pivot**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| role_id | FK → roles (`restrictOnDelete`) | |
| timestamps, softDeletes | | |

Unique index: `[user_id, role_id]`

Relationships: `User belongsToMany Role`, `Role belongsToMany User`.
Helpers: `$user->hasRole('agent')`, `$user->assignRole('renter')`.
Middleware `EnsureRole` checks `$user->roles` for route gating.

#### Users — Social Auth

Add to `users` table:
| Column | Type | Notes |
|--------|------|-------|
| `phone_verified_at` | timestamp NULLABLE | |
| `social_provider` | string NULLABLE | `google`, `facebook`, `apple` |
| `social_provider_id` | string NULLABLE | |

- `password` becomes NULLABLE (social-only users)
- Unique index on `[social_provider, social_provider_id]`

#### Identity Verification

**`identity_verifications`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | indexed |
| document_type | string | cast to `DocumentType` enum: `cni`, `passport` |
| document_number_hash | string | SHA-256, unique index |
| document_path | string | encrypted disk |
| selfie_path | string | encrypted disk |
| status | string | cast to `VerificationStatus` enum: `pending`, `approved`, `rejected` |
| rejection_reason | text NULLABLE | |
| reviewed_by | FK → users NULLABLE (`nullOnDelete`) | admin |
| reviewed_at | timestamp NULLABLE | |
| attempt_number | unsignedTinyInteger DEFAULT 1 | |
| cooldown_until | timestamp NULLABLE | |
| timestamps, softDeletes | | |

**`verification_audit_logs`** (append-only, no SoftDeletes)
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| verification_id | FK → identity_verifications (`restrictOnDelete`) | |
| performed_by | FK → users NULLABLE (`nullOnDelete`) | who performed the action |
| action | string | cast to `VerificationAction` enum |
| notes | text NULLABLE | |
| ip_address | string(45) NULLABLE | |
| created_at | timestamp | no updated_at — append-only |

#### Onboarding

**`renter_situations`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | unique |
| situation | string | cast to `RenterSituation` enum |
| searching_for | string NULLABLE | |
| current_city | string NULLABLE | |
| current_neighborhood | string NULLABLE | |
| current_property_type | string NULLABLE | |
| current_rent | decimal(12,2) NULLABLE | |
| current_rent_currency | string(10) DEFAULT `XAF` | |
| extra_data | jsonb NULLABLE | optional fields |
| completed_at | timestamp NULLABLE | |
| timestamps, softDeletes | | |

**`search_preferences`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| property_type_id | FK → property_types NULLABLE (`nullOnDelete`) | |
| location_id | FK → locations NULLABLE (`nullOnDelete`) | |
| min_price | decimal(12,2) NULLABLE | |
| max_price | decimal(12,2) NULLABLE | |
| min_rooms | unsignedTinyInteger NULLABLE | |
| is_furnished | boolean NULLABLE | |
| urgency | string NULLABLE | cast to `SearchUrgency` enum |
| is_active | boolean DEFAULT true | |
| timestamps, softDeletes | | |

Index: `[user_id, is_active]`

#### Saved Listings & Alerts

**`saved_listings`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| market_activity_id | FK → market_activities (`restrictOnDelete`) | |
| timestamps, softDeletes | | |

Unique index: `[user_id, market_activity_id]`

**`saved_search_alerts`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| search_preference_id | FK → search_preferences (`restrictOnDelete`) | |
| last_notified_at | timestamp NULLABLE | |
| is_active | boolean DEFAULT true | |
| timestamps, softDeletes | | |

#### Wallet & Payments

**`wallets`** — created automatically on user registration
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | unique |
| balance | decimal(14,2) DEFAULT 0 | |
| currency | string(10) DEFAULT `XAF` | |
| is_frozen | boolean DEFAULT false | admin can freeze |
| timestamps, softDeletes | | |

**`wallet_transactions`** (append-only, no SoftDeletes)
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| wallet_id | FK → wallets (`restrictOnDelete`) | |
| type | string | cast to `WalletTransactionType` enum |
| amount | decimal(14,2) | positive always |
| balance_after | decimal(14,2) | snapshot |
| reference_type | string NULLABLE | morph |
| reference_id | unsignedBigInteger NULLABLE | morph |
| description | string NULLABLE | |
| metadata | jsonb NULLABLE | |
| timestamps | | |

Index: `[wallet_id, created_at]`, `[wallet_id, type]`

**`payment_transactions`** (append-only, no SoftDeletes)
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| wallet_id | FK → wallets (`restrictOnDelete`) | |
| gateway | string DEFAULT `cinetpay` | |
| gateway_transaction_id | string NULLABLE | unique |
| amount | decimal(14,2) | |
| currency | string(10) DEFAULT `XAF` | |
| payment_method | string NULLABLE | cast to `PaymentMethod` enum |
| status | string | cast to `PaymentStatus` enum |
| gateway_response | jsonb NULLABLE | |
| timestamps | | |

#### Visits & Escrow

**`visits`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| uuid | uuid | unique, public identifier |
| market_activity_id | FK → market_activities (`restrictOnDelete`) | |
| renter_id | FK → users (`restrictOnDelete`) | |
| agent_id | FK → users (`restrictOnDelete`) | |
| scheduled_at | timestamp | |
| visit_fee | decimal(12,2) | |
| currency | string(10) DEFAULT `XAF` | |
| status | string | cast to `VisitStatus` enum |
| escrow_status | string NULLABLE | cast to `EscrowStatus` enum |
| renter_confirmed_at | timestamp NULLABLE | |
| agent_confirmed_at | timestamp NULLABLE | |
| escrow_deadline_at | timestamp NULLABLE | scheduled_at + 48h (DB-configurable) |
| auto_released_at | timestamp NULLABLE | |
| renter_latitude | decimal(10,7) NULLABLE | GPS at visit time |
| renter_longitude | decimal(10,7) NULLABLE | |
| agent_latitude | decimal(10,7) NULLABLE | |
| agent_longitude | decimal(10,7) NULLABLE | |
| timestamps, softDeletes | | |

Indexes: `[status, escrow_deadline_at]`, `[renter_id, status]`, `[agent_id, status]`, `[scheduled_at]`

**Escrow state machine:**
```
pending_payment → paid (wallet hold)
paid → confirmed (party confirms) → completed (both/auto-release)
paid → disputed (renter disputes) → resolved
confirmed → disputed (renter disputes after agent confirmed)
paid/confirmed → expired (deadline, silence rules)
paid → cancelled (pre-visit cancel, refund)
```

**Silence = consent rules (48h deadline):**
- Both confirm → release immediately
- Agent confirms, renter silent at deadline → auto-release to agent
- Renter says "no visit", agent silent → refund to renter
- Both silent at deadline → refund to renter
- Renter disputes → dispute flow (escrow frozen until resolved)

`ProcessEscrowDeadlines` job runs every minute.

#### Disputes

**`disputes`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| uuid | uuid | unique |
| visit_id | FK → visits (`restrictOnDelete`) | |
| initiated_by | FK → users (`restrictOnDelete`) | |
| reason | string | cast to `DisputeReason` enum |
| description | text NULLABLE | |
| status | string | cast to `DisputeStatus` enum |
| resolution | string NULLABLE | cast to `DisputeResolution` enum |
| ai_recommendation | jsonb NULLABLE | |
| resolved_by | FK → users NULLABLE (`nullOnDelete`) | admin |
| resolved_at | timestamp NULLABLE | |
| appeal_by | FK → users NULLABLE (`nullOnDelete`) | |
| appeal_reason | text NULLABLE | |
| appeal_resolved_by | FK → users NULLABLE (`nullOnDelete`) | different admin |
| appeal_resolved_at | timestamp NULLABLE | |
| timestamps, softDeletes | | |

Indexes: `[status, created_at]`, `[visit_id]`

**Dispute flow:** open → AI triage → auto-resolve or escalate to admin → resolved → optional appeal → different admin reviews

#### Reports

**`reports`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| reporter_id | FK → users (`restrictOnDelete`) | |
| reportable_type | string | morph (MarketActivity, User) |
| reportable_id | unsignedBigInteger | |
| reason | string | cast to `ReportReason` enum |
| description | text NULLABLE | |
| status | string | cast to `ReportStatus` enum |
| reviewed_by | FK → users NULLABLE (`nullOnDelete`) | |
| resolution_notes | text NULLABLE | |
| timestamps, softDeletes | | |

Index: `[reportable_type, reportable_id, status]`

#### Reviews & Trust

**`reviews`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| visit_id | FK → visits (`restrictOnDelete`) | unique |
| reviewer_id | FK → users (`restrictOnDelete`) | renter |
| agent_id | FK → users (`restrictOnDelete`) | reviewed agent |
| listing_accuracy | unsignedTinyInteger | 1-5 |
| professionalism | unsignedTinyInteger | 1-5 |
| hidden_fees | unsignedTinyInteger | 1-5 (5 = no hidden fees) |
| overall_rating | decimal(3,2) | computed avg |
| comment | text NULLABLE | |
| is_visible | boolean DEFAULT true | admin can hide |
| timestamps, softDeletes | | |

Index: `[agent_id, is_visible, created_at]`

**`trust_scores`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | unique |
| score | decimal(5,2) DEFAULT 50.00 | 0-100 |
| total_reviews | unsignedInteger DEFAULT 0 | |
| avg_rating | decimal(3,2) NULLABLE | |
| disputes_won | unsignedInteger DEFAULT 0 | |
| disputes_lost | unsignedInteger DEFAULT 0 | |
| reports_against | unsignedInteger DEFAULT 0 | |
| last_computed_at | timestamp NULLABLE | |
| timestamps, softDeletes | | |

Index: `[score]`

Trust formula (weights in `platform_settings`):
```
score = 50 + (avg_rating - 3) * 10 + disputes_won * 2 - disputes_lost * 5 - reports_against * 3
clamped [0, 100]
```

Trust gates: <20 = escrow revoked, <40 = listings rank lower, >=70 = "Trusted" badge

#### Chat (Reverb)

**`conversations`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| uuid | uuid | unique |
| visit_id | FK → visits NULLABLE (`nullOnDelete`) | |
| market_activity_id | FK → market_activities NULLABLE (`nullOnDelete`) | |
| timestamps, softDeletes | | |

**`conversation_participants`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| conversation_id | FK → conversations (`restrictOnDelete`) | |
| user_id | FK → users (`restrictOnDelete`) | |
| last_read_at | timestamp NULLABLE | read receipts |
| timestamps, softDeletes | | |

Unique index: `[conversation_id, user_id]`

**`messages`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| uuid | uuid | unique |
| conversation_id | FK → conversations (`restrictOnDelete`) | |
| sender_id | FK → users NULLABLE (`nullOnDelete`) | NULL for system messages |
| type | string | cast to `MessageType` enum: `text`, `image`, `file`, `voice_note`, `system` |
| body | text NULLABLE | |
| file_path | string NULLABLE | |
| file_name | string NULLABLE | |
| file_size | unsignedInteger NULLABLE | bytes |
| mime_type | string NULLABLE | |
| edited_at | timestamp NULLABLE | |
| deleted_at | timestamp NULLABLE | SoftDelete — hidden in UI, retained server-side |
| deleted_by | FK → users NULLABLE (`nullOnDelete`) | |
| timestamps | | |

Index: `[conversation_id, created_at]` (cursor pagination)

**WebSocket channels:**
- `private-conversation.{uuid}` — MessageSent, MessageEdited, MessageDeleted, TypingStarted, TypingStopped
- `private-user.{id}` — NotificationReceived, WalletUpdated

Typing indicators broadcast-only — not persisted.

#### Notifications (DB-driven)

> **Superseded for Phase 10 launch (confirmed 2026-05-24).** The original DB-driven config design below (a `notification_types` registry + `user_notification_preferences` + a generic `DrimNotification` class that reads config at dispatch) is **deferred to Phase 12**. Phase 10 ships the simpler, code-per-type approach: Laravel's built-in `notifications` table + one concrete `Notification` class per event + one auto-discovered listener per event (mirroring `app/Listeners/Grants/`), in-app (`database`) channel only, one notification row per event. Rationale: faster to launch, each notification's payload shape is explicit and directly testable, and nothing is locked in — Phase 12 layers the `notification_types` registry + preferences on top, at which point the per-event classes gain a config lookup rather than being thrown away. Trade-off accepted: until Phase 12, adding a new notification type needs a code change (new class + listener) rather than a DB insert. This mirrors how Phase 11 evolved away from its own original strategy.md spec.
>
> Phase 10 wires listeners against events already dispatched without listeners: `SubscriptionExpiring` (11.5), `DisputeResolved` (9.2), `ReportResolved` (9.3), and the grant events `IdentityVerified`/`ProfileCompleted`/`ReviewSubmitted` (11.3, co-existing with their grant listeners). Plus two new events introduced in Phase 10: `LoginFromNewDevice` (deferred D1 item) and `VisitNoShow`.

##### Original design (deferred to Phase 12)

**`notification_types`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| key | string | unique: `visit.booked`, `dispute.opened` |
| name | string | human-readable |
| description | text NULLABLE | |
| category | string | cast to `NotificationCategory` enum: `critical`, `important`, `informational` |
| default_channels | jsonb | e.g. `["in_app", "email", "push"]` |
| is_active | boolean DEFAULT true | |
| payload_template | jsonb NULLABLE | |
| timestamps, softDeletes | | |

**`user_notification_preferences`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| notification_type_id | FK → notification_types (`restrictOnDelete`) | |
| channels | jsonb | user override |
| is_muted | boolean DEFAULT false | |
| timestamps, softDeletes | | |

Unique index: `[user_id, notification_type_id]`

**Laravel `notifications` table** (append-only, no SoftDeletes) — extended with `notification_type_id` FK NULLABLE (`nullOnDelete`) and `channel` string.

Index: `[notifiable_id, notifiable_type, read_at, created_at]`

Generic `DrimNotification` class reads DB config at dispatch. Adding new notification = insert row, no code change.

#### Subscriptions (DB-driven)

**`subscription_plans`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| slug | string | unique: `free`, `pro`, `premium` |
| name | string | |
| description | text NULLABLE | |
| target_role | string | cast to `UserRole` enum |
| price | decimal(12,2) DEFAULT 0 | |
| currency | string(10) DEFAULT `XAF` | |
| billing_period | string | cast to `BillingPeriod` enum |
| is_active | boolean DEFAULT true | |
| sort_order | unsignedTinyInteger DEFAULT 0 | |
| timestamps, softDeletes | | |

**`subscription_features`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| key | string | unique: `max_active_listings`, `lead_management`, etc. |
| name | string | |
| description | text NULLABLE | |
| value_type | string | cast to `FeatureValueType` enum: `boolean`, `integer`, `unlimited` |
| timestamps, softDeletes | | |

**`plan_feature` pivot** (no SoftDeletes, `cascadeOnDelete()`)
| Column | Type | Notes |
|--------|------|-------|
| subscription_plan_id | FK → subscription_plans | |
| subscription_feature_id | FK → subscription_features | |
| value | string | interpreted per value_type: `"true"`, `"5"`, `"unlimited"` |

Primary key: `[subscription_plan_id, subscription_feature_id]`

**`user_subscriptions`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| user_id | FK → users (`restrictOnDelete`) | |
| subscription_plan_id | FK → subscription_plans (`restrictOnDelete`) | |
| status | string | cast to `SubscriptionStatus` enum |
| starts_at | timestamp | |
| ends_at | timestamp NULLABLE | |
| cancelled_at | timestamp NULLABLE | |
| timestamps, softDeletes | | |

Index: `[user_id, status]`, `[ends_at, status]`

Feature gating: `FeatureGateService->can($user, 'feature_key')` resolves plan → pivot → value.

#### Platform Config

**`platform_settings`** (no SoftDeletes — admin-managed config)
| Column | Type | Notes |
|--------|------|-------|
| id | bigIncrements | PK |
| key | string | unique |
| value | text | |
| value_type | string | cast to `SettingValueType` enum |
| description | text NULLABLE | |
| timestamps | | |

Seeded keys: `escrow_deadline_hours` (48), `visit_fee_commission_pct` (10), `max_verification_attempts` (3), `verification_cooldown_hours` (24), trust score weights and thresholds, `email_max_per_day` (4), `max_voice_note_size_mb` (5).

Accessed via cached helper: `platform_setting('escrow_deadline_hours')`.

---

### File Storage

| Content | Disk | Path Pattern | Access |
|---------|------|-------------|--------|
| Listing photos | `public` | `listings/{property_id}/{file}` | Public URL |
| Verification docs | `local` (encrypted) | `verifications/{user_id}/{file}` | Admin only, streamed via controller |
| Chat media + voice | `local` | `chat/{conversation_uuid}/{file}` | Participants only, signed URLs |
| Avatars | `public` | `avatars/{user_id}/{file}` | Public URL |

---

### API Structure

All endpoints: `/api/v1/`, Sanctum token auth, organized by domain.

Domains: Auth, Onboarding, Verification, Listings, Agents/Users, Saved Listings, Map, Wallet, Visits/Escrow, Disputes, Reviews, Reports, Chat, Notifications, Subscriptions, Admin, Reference Data.

Full endpoint list in session plan file `C:/Users/jtuku/.claude/plans/glowing-skipping-frog.md` section C.

---

### Module Boundaries

```
app/
  Enums/              All string-backed enums
  Http/
    Controllers/Api/V1/  Thin controllers grouped by domain
    Middleware/           EnsureRole, EnsurePhoneVerified, EnsureIdVerified, EnsureAgentVerified
    Requests/            FormRequest per endpoint
    Resources/V1/        API resources per model
  Models/               Eloquent models + Role model
  Services/             All business logic (Auth, Escrow, Wallet, Chat, Trust, etc.)
  Jobs/                 Async work (escrow deadlines, trust recompute, search matching, subscription expiry)
  Events/ + Listeners/  Decouple side effects
  Notifications/        Generic DrimNotification + channel formatters
  Policies/             Authorization per resource
  Broadcasting/         Channel auth (ConversationChannel, UserChannel)
```

**Separation:** Controllers = thin (validate → authorize → delegate → return). Services = all business logic. Jobs = async. Events/Listeners = side effects.

---

### Implementation Sequence

| Phase | Domain | Depends On |
|-------|--------|-----------|
| 1 | Auth + Roles + Social Login | — |
| 2 | Onboarding (situation, preferences) | Auth |
| 3 | Listings + Search + Media | Auth, roles |
| 4 | Map (Leaflet pins, geocoding) | Listings |
| 5 | Wallet + CinetPay | Auth |
| 6 | Visits + Escrow | Listings, wallet |
| 7 | Chat (Reverb) | Auth, visits |
| 8 | Reviews + Trust scores | Visits |
| 9 | Disputes + Reports | Visits, escrow |
| 10 | Notifications (DB-driven) | Cross-cutting, after core flows |
| 11 | Subscriptions + Feature gating | Auth |
| 12 | Admin dashboard | All domains |
| 13 | Identity verification | Can parallel with 3-5 |
