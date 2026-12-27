# Notes: database/migrations

## `database/migrations/2026_04_04_015827_alter_media_type_enum_to_string.php`

**`up()`**

Convert media.type from PostgreSQL enum to varchar string.

## `database/migrations/2026_04_04_015846_add_missing_columns_to_locations.php`

**`up()`**

Add missing name column to locations table.

## `database/migrations/2026_04_04_015847_add_missing_columns_to_media.php`

**`up()`**

Add mime_type, size, and alt_text columns to media table.

## `database/migrations/2026_04_04_015847_add_missing_columns_to_profiles.php`

**`up()`**

Add agency/agent-related columns to profiles table.

## `database/migrations/2026_04_04_015848_add_social_auth_columns_to_users.php`

**`up()`**

Add social auth columns and make password nullable on users table.

**`DB::statement('ALTER TABLE users ALTER COLUMN password DROP NOT NULL');`**

Make password nullable for social-only users

## `database/migrations/2026_04_04_015849_create_roles_table.php`

**`up()`**

Create the roles table.

## `database/migrations/2026_04_04_015850_create_role_user_table.php`

**`up()`**

Create the role_user pivot table.

## `database/migrations/2026_04_04_015851_create_wallets_table.php`

**`up()`**

Create the wallets table.

## `database/migrations/2026_04_04_160151_alter_fk_strategy_on_properties_and_market_activities.php`

**`extends`**

Change FK strategy from cascadeOnDelete to restrictOnDelete
on properties and market_activities tables per project conventions.

## `database/migrations/2026_04_04_212511_add_uuid_to_all_tables.php`

**`DB::table($table)->whereNull('uuid')->eachById(function ($row) use ($table) {`**

Generate UUIDs for existing rows

## `database/migrations/2026_04_05_021338_create_wallet_transactions_table.php`

**`up()`**

Append-only wallet transaction ledger — no SoftDeletes.

## `database/migrations/2026_04_05_021339_create_payment_transactions_table.php`

**`up()`**

Append-only payment transaction log — no SoftDeletes.

## `database/migrations/2026_04_27_100000_add_currency_id_to_wallets.php`

**`DB::statement(`**

Defensive backfill — no-op on a fresh DB. Required so the follow-up
migration can flip currency_id to NOT NULL safely.

## `database/migrations/2026_04_27_100001_migrate_wallets_to_per_currency_unique.php`

**`Schema::table('wallets', function (Blueprint $table) {`**

Drop the legacy single-wallet-per-user constraint.

**`DB::statement('ALTER TABLE wallets ALTER COLUMN currency_id SET NOT NULL');`**

Flip currency_id to NOT NULL now that backfill ran in the previous migration.

## `database/migrations/2026_04_27_100002_add_country_currency_visit_fee_to_market_activities.php`

**`DB::statement(`**

Defensive backfill — no-op on a fresh DB. Required so we can flip
these columns to NOT NULL.

## `database/migrations/2026_04_27_100003_add_country_id_to_profiles.php`

**`DB::statement(`**

Defensive backfill — no-op on a fresh DB.

## `database/migrations/2026_04_27_100004_add_currency_id_to_payment_transactions.php`

**`DB::statement(`**

Defensive backfill — no-op on a fresh DB.

## `database/migrations/2026_04_27_100005_add_currency_id_to_visits.php`

**`DB::statement(`**

Defensive backfill — no-op on a fresh DB.

## `database/migrations/2026_05_14_155520_add_purpose_and_visit_id_to_payment_transactions.php`

**`up()`**

Phase 5.6 — gateway-funded booking.

`purpose` distinguishes a plain wallet top-up from a payment that's
routed through the wallet specifically to fund a visit booking. The
webhook handler uses this to decide whether to merely credit the
wallet (topup) or also debit to escrow and flip a Visit (visit_booking).

`visit_id` is the link that lets the webhook find the awaiting_payment
Visit to settle. Nullable because plain top-ups have no associated visit.

## `database/migrations/2026_05_15_120547_drop_escrow_columns_and_currency_from_visits.php`

**`up()`**

Phase 14 — Pure SaaS pivot. The platform no longer touches transactional
money so the escrow state machine and currency_id (used only for escrow
accounting) come off the visits table. `visit_fee` stays as informational
metadata.

## `database/migrations/2026_05_15_120548_drop_payment_transactions_table.php`

**`up()`**

Phase 14 — Pure SaaS pivot. The old top-up / visit-booking payment flow
is retired. Phase 11 will introduce a fresh `payment_transactions` schema
shaped for subscription charges, so we drop the table cleanly here.

**`down()`**

Reverse to the cumulative pre-drop schema (all migrations from
2026_04_05_021339 through 2026_05_14_155520 collapsed).

## `database/migrations/2026_05_15_120549_drop_wallet_transactions_table.php`

**`up()`**

Phase 14 — Pure SaaS pivot. Wallets are retired; the append-only
transaction ledger goes with them.

## `database/migrations/2026_05_15_120550_drop_wallets_table.php`

**`up()`**

Phase 14 — Pure SaaS pivot. The platform no longer holds user balances.
Drop the wallets table now that no FK references remain (payment_transactions
and wallet_transactions were dropped in the preceding migrations).

**`down()`**

Recreate the post-Phase-5.5 wallet schema: per-currency uniqueness on
(user_id, currency_id), NOT NULL currency_id FK.

## `database/migrations/2026_05_15_120551_drop_currency_visit_fee_bounds_table.php`

**`up()`**

Phase 14 — Pure SaaS pivot. visit_fee is now informational (settled
off-platform between renter and agent), so admin-tunable platform bounds
are no longer enforced.

## `database/migrations/2026_05_16_165614_create_user_grants_table.php`

**`$table->foreignId('inviter_id')->nullable()->constrained('users')->nullOnDelete();`**

Referral mechanism uses two roles. For the invitee's grant, `inviter_id` points
to whose code was used. For the inviter's reward grant, `referred_user_id` points
to the newly-signed-up user that earned them the reward. Both columns are null
for non-referral grants.

## `database/migrations/2026_05_16_172401_add_referral_code_to_profiles.php`

**`$table->string('referral_code', 12)->nullable()->unique();`**

Short, URL-safe, non-PII referral code. UUIDs would work but feel
bulky in a shareable URL.

**`Profile::query()->whereNull('referral_code')->cursor()->each(function (Profile $profile):…`**

Backfill any existing profiles with a generated code so the NOT NULL
flip below succeeds.

**`generateCode()`**

Mirror of Profile::generateReferralCode() — duplicated here so the
migration doesn't depend on app code that may evolve.

## `database/migrations/2026_05_16_225206_create_payment_transactions_table.php`

**`up()`**

Phase 11.5 — Greenfield payment_transactions table shaped for
subscription charges (the pre-pivot table was dropped in Phase 14).

Differences from the historical schema:
  - No `wallet_id` (no wallet exists anymore).
  - No `visit_id` (visits no longer transact money).
  - `plan_id` instead — every subscription_charge points at the plan
    it pays for; nullable so future purposes can leave it null.
  - `purpose` is a string-backed PHP enum, currently
    `subscription_charge` only; future values slot in here.

## `database/migrations/2026_05_16_235742_add_no_show_count_to_trust_scores_table.php`

**`up()`**

Phase 9.1 — no-show penalty mechanic. Adds a per-user no-show counter
to trust_scores so the recompute pipeline can fold it in alongside
disputes_won/disputes_lost/reports_against. Incremented by
`visits:process-confirmations` when a SCHEDULED visit ages past
scheduled_at + grace_hours without both parties confirming.

## `database/migrations/2026_05_17_001951_create_visit_dispute_resolutions_table.php`

**`up()`**

Phase 9.2 — Audit table for admin dispute resolutions. One row per
resolved dispute, enforced by the unique constraint on `visit_id`.
Append-only: a single resolution is final, no edits or re-decisions.

## `database/migrations/2026_05_17_003742_create_reports_table.php`

**`up()`**

Phase 9.3 — User-submitted reports. Polymorphic on the reportable
target so a single table backs reports against users (scam agents,
abusive renters) and reports against listings (fake / duplicate /
misleading). The unique tuple (reporter_id, reportable_*) prevents a
single user from spamming reports on the same target.

## `database/migrations/2026_05_24_190942_create_notifications_table.php`

**`$table->index(['notifiable_id', 'notifiable_type', 'read_at', 'created_at']);`**

Supports the list endpoint: a user's notifications, unread-first,
newest-first, with an optional unread-only filter.

## `database/migrations/2026_05_24_214312_create_admin_audit_logs_table.php`

**`up()`**

Phase 12.1 — append-only audit trail for mutating admin actions
(suspend/reactivate, role changes, manual grants, campaign + setting
edits). One row per action, never edited or deleted. `action` is a slug
string (frontend maps copy, same convention as notification types).
`target` is a nullable morph so a single table covers actions against
users, campaigns, notification types, settings, etc.

## `database/migrations/2026_05_24_234634_create_notification_types_table.php`

**`up()`**

Phase 12.5 — registry of the notification types the app can emit. `key`
matches each Notification's databaseType() slug; the listener gate and
the admin/user preference UIs all key off it. Admins can disable a type
globally via `is_active`.

## `database/migrations/2026_05_24_234634_create_user_notification_preferences_table.php`

**`up()`**

Phase 12.5 — per-user overrides for notification delivery. A row exists
only when a user has expressed a preference (mute or channel override);
absence means "use the type's defaults". Unique on (user, type).

## `database/migrations/2026_05_25_002102_create_platform_settings_table.php`

**`up()`**

Phase 12.6 — slim DB-backed override store for a handful of admin-tunable
operational values. `key` mirrors the config dot-path (e.g.
`subscription.grace_days`) so the platform_setting() helper can fall back
to config($key) when no override is set. `value` is text + `value_type`
drives casting; a null `value` means "use the config default". This is a
config table, not domain data — no SoftDeletes (append-only convention).

## `database/migrations/2026_05_25_031630_add_profile_completed_at_to_profiles.php`

**`up()`**

Marks the moment a profile first crossed the completion threshold
(bio + avatar_url + business_phone). Nullable so existing/incomplete
profiles read as "not yet completed". Persisting the timestamp makes the
ProfileCompleted event fire exactly once — re-saving a complete profile
never re-triggers the grant/notification listeners.

## `database/migrations/2026_07_07_120000_add_wave1_concurrency_constraints.php`

**`extends`**

Wave 1 of the 2026-07 backend audit remediation — DB-level backstops for the
check-then-act idempotency/concurrency guards that previously lived only in
PHP. Each index turns a racy "SELECT … if none → INSERT" into an invariant
the database enforces, so concurrent duplicate deliveries can no longer stack
rows (grants #10/#11, KYC #12, booking #15, media primary #17, conversation
#18). PostgreSQL partial indexes let us scope each rule to exactly the rows it
governs — soft-deleted rows and role-specific referral columns are excluded.

⚠️ Reworked before the first deploy onto populated data. This originally used
plain `CREATE UNIQUE INDEX`, which holds an ACCESS EXCLUSIVE lock on each
table for the whole build — blocking every read and write to five tables —
and had no pre-check, so one pre-existing duplicate row would abort it partway.

Three things make the concurrent version safe rather than merely non-blocking:

1. **Every probe runs before any index is built.** A concurrent unique build
   validates existing rows at the end of its second pass, so a violation
   surfaces *after* minutes of work — and since this migration cannot run in a
   transaction, the indexes built before it are already committed. Failing up
   front is the difference between "nothing happened, here is what to fix" and
   a half-migrated schema.
2. **An invalid namesake is dropped before each build.** A failed concurrent
   build leaves its index in place marked `indisvalid = false`: ignored by the
   planner, still maintained on every write, and — the part that bites — still
   visible to `IF NOT EXISTS`, so a plain retry succeeds without building
   anything.
3. **The probes deliberately delete nothing.** Which duplicate grant to void,
   or which of two live visits to cancel, is a business decision with a person
   on the other end of it, not something a schema migration should make
   silently at 03:00.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

**`private array $indexes = [`**

- Var: index name => CREATE statement

**`'user_grants_user_campaign_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS use…`**

#10 (QUAL-2) — one grant per (user, campaign) for the campaign-driven
mechanisms. Referral grants legitimately repeat (user_id, campaign_id)
for an inviter and are covered by the two indexes below; manual grants
carry a null campaign_id and are intentionally stackable.

**`'user_grants_referral_invitee_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS …`**

#11 (MED-2) — an invitee may redeem at most one referral code in their
lifetime. The invitee's grant is the one carrying inviter_id.

**`'user_grants_referral_inviter_pair_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EX…`**

#11 (MED-2) — each (inviter, invitee) pair earns the inviter exactly one
reward. The inviter's grant is the one carrying referred_user_id.

**`'identity_verifications_approved_document_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF…`**

#12 (QUAL-4) — one identity → one verified account. A document number
hash may back at most one APPROVED verification.

**`'visits_renter_listing_active_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS …`**

#15 (QUAL-3) — a renter may hold at most one non-terminal visit per
listing (mirrors VisitService::assertBookable's duplicate guard).

**`'media_one_primary_per_parent_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS …`**

#17 (QUAL-7) — at most one primary media item per parent (media has no
soft deletes).

**`'conversations_visit_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS conversat…`**

#18 (QUAL-16) — one conversation per visit (listing conversations have a
null visit_id and remain deduplicated at the service layer).

**`private array $duplicateProbes = [`**

One probe per unique index, each mirroring that index's WHERE clause
exactly. A probe broader or narrower than the index it guards is worse
than none: it either reports a problem that will not happen, or clears a
build that is going to fail.

Every grouped column is NOT NULL except `conversations.visit_id`, whose
predicate already excludes NULL. That matters — PostgreSQL allows repeated
NULLs in a unique index, so grouping a nullable column would report
duplicates the index itself would have accepted.

- Var: index name => [what it enforces, probe]

**`guardAgainstExistingDuplicates()`**

Run every probe, and abort before building anything if any of them hits.

The message is the point: whoever this wakes needs to know which invariant
broke and which rows broke it, not that "a migration failed". Capped at
ten keys per invariant so a systemic problem does not print a wall of text.

**`dropInvalidNamesake()`**

A failed `CREATE INDEX CONCURRENTLY` leaves the index behind marked
invalid: never used by the planner, still maintained on every write, and
still visible to `IF NOT EXISTS` — so a retry quietly succeeds without
building anything. Clearing that corpse is what makes this migration safe
to simply run again.

## `database/migrations/2026_07_26_153457_add_search_index_to_market_activities.php`

**`extends`**

Audit HIGH-2 (#30) — composite index for the geo-fenced listing browse.

Every guest and non-admin browse runs
  WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC
On PostgreSQL `foreignId()->constrained()` creates the foreign key but not
an index (unlike MySQL/InnoDB), so `country_id` was unindexed and none of
the existing indexes served this path: single-column `status` is barely
selective (most rows are active), and the `(property_id, status, type)`
composite leads with the wrong column.

Column order is load-bearing. `country_id` leads because it is the only
equality predicate present on every request; `status` follows as the second
equality; `created_at` trails so the default ordering is satisfied by the
index itself rather than a sort node. Reordering these stops the index
serving the query.

`created_at` is indexed ASC even though the query sorts DESC — a btree scans
backwards at no cost, so a separate DESC index would be redundant.

⚠️ Reworked before the first deploy onto populated data: `Schema::table()
->index()` emits a plain `CREATE INDEX`, which holds an ACCESS EXCLUSIVE lock
on `market_activities` for the whole build. That table carries every listing
on the platform and this index exists to serve the *public browse*, so the
build would have taken the site down for exactly as long as it ran.

Written as raw SQL because the schema builder has no `CONCURRENTLY`. The index
name is the one the builder generated, so environments that already ran the
original are unaffected and `tests/Feature/Performance/SearchIndexTest.php`
still matches.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

**`dropInvalidNamesake()`**

A failed concurrent build leaves the index behind marked invalid: ignored
by the planner, still maintained on every write, and still visible to
`IF NOT EXISTS` — so a retry quietly succeeds without building anything.

## `database/migrations/2026_07_26_160632_add_participant_lookup_indexes_to_conversations.php`

**`extends`**

Audit MED-1 (#31) — index the chat inbox lookup.

`ChatService::listConversations` asks for every conversation a given user
takes part in, which compiles to an EXISTS subquery filtering
`conversation_participants` by `user_id`. The only index on that table was
`unique(conversation_id, user_id)`, and a btree can only be searched from
its leading column: that index serves `ensureParticipant()` (which knows
both ids) but cannot enumerate one user's rows. The lookup therefore scanned
the whole participants table, which grows with *total platform*
conversations rather than with the user's own.

Same root cause as HIGH-2 (#30): on PostgreSQL a foreign key does not create
an index, unlike MySQL/InnoDB.

`(user_id, conversation_id)` rather than `(user_id)` alone so the index also
covers the join back to conversations without a heap fetch.

`conversations.updated_at` backs the inbox ordering — the list pages with
`latest('updated_at')`, which without an index is a sort over every
conversation row on every request.

⚠️ Reworked before the first deploy onto populated data: `Schema::table()
->index()` emits a plain `CREATE INDEX`, holding an ACCESS EXCLUSIVE lock on
each table for the whole build. Chat is the one surface where a stall is
immediately visible — a renter and an agent are mid-conversation — and
`conversations.updated_at` is written on every message sent, so the lock
blocks writes that are actively arriving rather than idle rows.

Written as raw SQL because the schema builder has no `CONCURRENTLY`. Both
index names are the ones the builder generated, so environments that already
ran the original are unaffected and
`tests/Feature/Performance/ChatIndexTest.php` still matches.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

**`private array $indexes = [`**

- Var: index name => table and column list

**`dropInvalidNamesake()`**

A failed concurrent build leaves the index behind marked invalid: ignored
by the planner, still maintained on every write, and still visible to
`IF NOT EXISTS` — so a retry quietly succeeds without building anything.

## `database/migrations/2026_07_26_202841_add_pending_email_to_users_table.php`

**`up()`**

Staging column for an email-address change.

The address the user asked for lives here until they prove control of it;
`users.email` is not touched before then. Writing the new address straight
to `email` would move the account's login identity on request alone, so
anyone holding a session could take the account over and the real owner
would be locked out with no way to discover why.

Deliberately NOT unique: two people may request the same address, and only
the first to confirm should get it. The unique constraint on `users.email`
is the real arbiter, enforced at confirmation time.

## `database/migrations/2026_07_26_204741_add_publishing_enabled_at_to_profiles_table.php`

**`up()`**

When this agent was cleared to put listings in front of renters.

Null means they cannot publish — the column is default-deny, so a brand new
agent account can build inventory but reach nobody until an admin approves
their identity. Audit #25 [SEC-13] existed because the `agent` role was
self-declared at registration and nothing stood between that and a live
listing.

A timestamp rather than a boolean: it records *when* the clearance was
given, which a flag cannot, and matches how this schema already models
state (`profile_completed_at`, `reviewed_at`, `cooldown_until`). The reason
for any later revocation lives in `admin_audit_logs`, which already stores
one and is already append-only.

Not mass-assignable — it gates a capability, so it follows the same rule as
`profiles.status` and `country_id` (audit SEC-11).

## `database/migrations/2026_07_29_145102_add_missing_foreign_key_indexes.php`

**`extends`**

Indexes for foreign keys that need them (issue #90).

On PostgreSQL a foreign key creates a constraint and nothing else — unlike
MySQL/InnoDB, where the engine indexes FK columns automatically. This schema
was built on that assumption throughout, and it had already produced three
findings one at a time (audit #30, #31, and #89) before a catalog sweep showed
**38 of 70 foreign keys had no index leading with the FK column**. A btree is
only searchable from its leading column, so an index that merely *contains* the
column does not count.

Two independent reasons an FK needs an index, and the second is easy to miss:

1. It appears in a query predicate, or backs a relation that gets loaded.
2. PostgreSQL scans the child table whenever a *parent* row is deleted or its
   key updated. This project defaults to `restrictOnDelete()`, so that check
   runs on every parent delete — even for columns the application never
   filters on.

**Not all 38 are indexed here, deliberately.** Each index costs write
throughput on every insert and update of its table, plus storage and vacuum
work. The 20 skipped are listed in `tests/Feature/Schema/ForeignKeyIndexTest.php`
with a reason each, and that test fails if a new unindexed FK appears — so the
next one cannot land silently, and skipping one requires writing down why.

Built CONCURRENTLY, outside a transaction. Harmless on today's empty database,
but it means none of these join the pre-launch rework list that the three
earlier index migrations are on. **Standing rule: every new index migration is
written this way.**

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and Laravel
wraps PostgreSQL migrations in one by default.

**`private array $indexes = [`**

Indexed because the column is queried, or backs a pivot lookup that
`whereHas` drives. Each entry: [index name, table, column list].

**`['market_activities_user_id_status_index', 'market_activities', 'user_id, status'],`**

Agent dashboard (GET /my-listings) and the slice-4 publishing take-down
both filter user_id; the trailing status narrows to ACTIVE. Issue #89.

**`['properties_location_id_index', 'properties', 'location_id'],`**

Listing search filters both through whereHas('property', …).

**`['amenity_property_amenity_id_index', 'amenity_property', 'amenity_id'],`**

Amenity filtering on listing search joins the pivot from the amenity side.

**`['visits_market_activity_id_index', 'visits', 'market_activity_id'],`**

Listing-scoped lookups. Each of these tables grows without bound.

**`['messages_sender_id_index', 'messages', 'sender_id'],`**

Chat and reviews, read by author.

**`['role_user_role_id_index', 'role_user', 'role_id'],`**

whereHas('roles', name = …) — used by the admin user filter and the
last-administrator guard. The pivot grows with the user table, so
resolving a role to its members was a scan of every role assignment.

**`['verification_audit_logs_verification_id_index', 'verification_audit_logs', 'verificatio…`**

Append-only audit trail read per verification.

**`['saved_search_alerts_user_id_index', 'saved_search_alerts', 'user_id'],`**

Saved-search alerts, read from both sides.

**`['user_notification_preferences_notification_type_id_index', 'user_notification_preferenc…`**

Admin notification-type config touches every user's preference row.

**`['user_subscriptions_plan_id_index', 'user_subscriptions', 'plan_id'],`**

Plan-scoped reporting and the referral grant lookups.

## `database/migrations/2026_07_29_151243_add_document_back_path_to_identity_verifications.php`

**`up()`**

The reverse of the ID document.

A Cameroonian CNI carries different information on each face, so a reviewer
looking only at the front cannot check the pair against each other. The
review set becomes front, back, and the existing selfie holding the document.

Nullable for two reasons: passports are a single page and have no reverse,
and any verification submitted before this column existed has no back image
to backfill. Which document types actually require it is enforced in
{@see SubmitVerificationRequest}, where the
rule can follow the document type rather than the storage layer having to.

## `database/migrations/2026_07_30_130310_generalise_admin_audit_logs_to_any_actor.php`

**`extends`**

The audit trail stops being admin-only.

It was built in Phase 12.2 to record what administrators do. The forensic
questions that actually get asked in an incident are not all about admins —
"when did this account's email change, and to what" is the first thing anyone
looks for in a suspected takeover, and until now nothing recorded it.

Two renames, both semantic rather than cosmetic:

- `admin_id` → `actor_id`, and **nullable**. Some security-relevant events have
  no human behind them (a scheduled sweep, a rate-limiter trip), and a column
  named for a role that half its rows will not hold is a lie the next reader
  has to discover.
- `admin_audit_logs` → `audit_logs`, for the same reason one level up.

Raw statements rather than `renameColumn()` + `change()`: this is a rename plus
a nullability change on a column carrying a foreign key, and spelling out the
three DDL steps is clearer than trusting the schema differ to produce them.
Index and constraint names keep their old prefixes, which is cosmetic — they
are not referenced anywhere.

**`$unrepresentable = DB::table('audit_logs')->whereNull('actor_id')->count();`**

Rows written by a non-admin actor, or with no actor at all, cannot exist
under the old shape — the reverse is lossy by nature, so refuse rather
than silently discard them.

## `database/migrations/2026_08_27_160011_add_processing_columns_to_media_table.php`

**`extends`**

Media processing state, and the GPS rescued from EXIF before it is destroyed.

`url` keeps its meaning for video and for anything not yet processed. For a
processed image it becomes the derivative *base key* — the variants themselves
are addressed by convention (`m/{uuid}/{width}.{ext}`) rather than stored, so
adding a width to the ladder needs no schema change and no backfill.

**Runs outside a transaction.** `CREATE INDEX CONCURRENTLY` cannot run inside
one, and the epic #83 invariant is that every new index migration uses it —
a plain CREATE INDEX takes an ACCESS EXCLUSIVE lock for the whole build, which
on a populated `media` table blocks every listing read. The cost of running
outside a transaction is that a failure part-way leaves the earlier steps
applied, which is why each step below is individually re-runnable.

**`$table->string('original_path')->nullable()->after('height');`**

Where the archival original lives on the private disk. Nullable
because rows created before this migration have their only copy
on the public disk, and because video is not processed.

**`$table->decimal('exif_lat', 10, 7)->nullable()->after('original_path');`**

GPS lifted out of EXIF at upload, before the metadata is stripped
(#114). Extracted rather than merely deleted: the coordinates are
a useful review signal, and they are only dangerous while they
remain attached to a downloadable file.

7 decimal places is ~1cm at the equator — far beyond what a phone
GPS resolves, and well within what the format can carry.

**`DB::statement(`**

Partial: the reprocess sweep asks exactly this question, and the
answer set shrinks toward empty as the backlog clears. Indexing the
whole column would grow forever to serve a query matching less and
less.

## `database/migrations/2026_08_28_093213_add_concealed_at_to_media_table.php`

**`extends`**

When a media file was pulled off the public disk because nothing visible
pointed at it any more (#113).

A column rather than a filesystem check: the API has to answer "what can this
client fetch" on every listing render, and asking object storage once per
image per request is not a question worth paying for.

Runs outside a transaction for CREATE INDEX CONCURRENTLY, per the epic #83
invariant.

**`DB::statement(`**

Partial, and the small side is the one worth indexing: concealed media
is the exception, and the restore sweep and any "what did we take down"
audit query both look for exactly these rows.

## `database/migrations/2026_08_28_101657_add_quality_signals_to_media_table.php`

**`extends`**

Per-image quality signals, computed once in the pipeline and enforced later
at publish time.

Split deliberately: computing a hash or a sharpness score needs a decode, and
decoding is the work #114 moved off the request. Publish then reads two
columns instead of opening ten files.

Runs outside a transaction for CREATE INDEX CONCURRENTLY (epic #83 invariant).

**`$table->char('perceptual_hash', 16)->nullable()->after('height');`**

64-bit difference hash, stored as 16 hex characters.

Not a cryptographic digest: two photos of the same room differ by a
few bits, which is the whole point — an exact-match column could not
catch a re-upload that was recompressed or resized on the way in.
Comparison is Hamming distance, so this is never queried for
equality and needs no index.

**`$table->float('sharpness')->nullable()->after('perceptual_hash');`**

Variance of the Laplacian on a downscaled greyscale copy. Higher is
sharper. Unitless and content-dependent, so it is stored rather than
thresholded here — the threshold is config, and the raw number stays
available for tuning it against real uploads.

**`DB::statement(`**

Duplicate detection compares an incoming hash against the other photos
on the same property, so the lookup is by parent, not by hash.

## `database/migrations/2026_08_28_110858_create_push_subscriptions_table.php`

**`extends`**

Browser push endpoints, one row per installed app per device (#115).

Runs outside a transaction for CREATE INDEX CONCURRENTLY (epic #83 invariant).

**`$table->text('endpoint');`**

The push service URL the browser hands us. `text` rather than a
bounded string: the spec sets no limit, and FCM has lengthened
these before — truncating one silently breaks delivery to that
device with no error anywhere.

**`$table->string('public_key');`**

ECDH public key and auth secret from the browser's subscription.
Together with our VAPID key they encrypt the payload (RFC 8291) —
the push service itself never sees the plaintext.

**`$table->string('user_agent', 512)->nullable();`**

Which device this is, so a user revoking access can tell them apart.
Nullable: the header is not guaranteed, and a missing one is not a
reason to refuse a subscription.

**`DB::statement(`**

An endpoint identifies one browser subscription globally, so it can
belong to exactly one row. Enforced in the database rather than only in
the service, because the failure it prevents — a shared device
delivering one person's notifications to another — is the kind that
must not depend on a code path being taken.

Hashed: a btree entry is capped near 2704 bytes and these are
unbounded, so indexing the raw column would work until the day a push
service issued a long endpoint and inserts started failing.

## `database/migrations/2026_09_02_135839_add_admin_metrics_indexes.php`

**`extends`**

Indexes for the two admin-dashboard aggregates that had no usable index (#33).

The dashboard is now cached for a minute, so these do not have to make a
*hot* query fast — they exist so the once-a-minute rebuild does not degrade
into a pair of sequential scans of the two tables that grow fastest.

`users.created_at` had no index at all: `0001_01_01_000000_create_users_table`
indexes `(email, phone)` and nothing else. Two dashboard widgets filter on it
(`new_last_7_days`, `new_last_30_days`) — and so does every page of the admin
user directory, which orders by `latest()`. One index, three call sites.

`user_subscriptions` had `(user_id, status)` and `(ends_at)`. A btree is only
searchable from its leading column, so neither serves
`WHERE status = 'active' AND ends_at > now()` — the first because `status`
trails `user_id`, the second because it cannot narrow on status at all. The
composite leads with the equality predicate and closes with the range one,
which is the order a btree can actually walk.

Built CONCURRENTLY per the standing rule from #90.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

## `database/migrations/2026_09_02_135840_add_trigram_search_index_to_users.php`

**`extends`**

Trigram index behind the admin user search (#34).

The search runs `ILIKE '%term%'`. A leading wildcard defeats a btree entirely,
so `users` — the fastest-growing table — was sequentially scanned on every
admin keystroke. `pg_trgm` fixes that: a GIN index over the string's trigrams
can answer an infix match.

**One expression index, not four column indexes.** Indexing `first_name`,
`last_name`, `email` and `phone` separately would also work (Postgres would
BitmapOr the four scans), but GIN maintenance is not cheap and `users` is
written on every signup and profile edit. Concatenating collapses that to one
index and one scan — and as a side effect makes `"jane doe"` match a row whose
first and last names are stored separately, which is what an admin actually
types. The `' '` separator is what stops a term matching across a field
boundary.

⚠️ Two constraints that make the obvious spelling wrong:

1. **`concat_ws` cannot be used here.** It is STABLE, not IMMUTABLE
   (`pg_proc.provolatile = 's'`), because it depends on type-output functions,
   and PostgreSQL only indexes immutable expressions. `||` (`textcat`) is
   immutable, so the concatenation is spelled by hand.
2. **`phone` is nullable and `NULL || 'x'` is `NULL`**, which would collapse
   the whole expression to NULL and silently exclude every phoneless user from
   every search. Hence `coalesce(phone, '')`. The other three columns are NOT
   NULL, so they need no wrapping.

⚠️ An expression index is only consulted when the query is written against the
*same* expression. The literal below is duplicated in {@see User::SEARCH_EXPRESSION}
— a migration is a historical record and must not read a constant that can be
edited later. `tests/Feature/Admin/AdminUserSearchIndexTest.php` EXPLAINs the
real query and fails if the two ever drift apart.

Built CONCURRENTLY per the standing rule from #90.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

**`DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');`**

pg_trgm is a trusted extension on PostgreSQL 13+, so the database
owner can install it without superuser rights.

**`}`**

The extension is deliberately left installed: it is shared, cheap to
keep, and dropping it would cascade into anything else that adopts it.

## `database/migrations/2026_09_19_180631_sell_only_enforced_plans.php`

**`extends`**

Sell only plans whose entitlements the code enforces (#130, decision D4).

Of the seeded plan features only `max_active_listings` is read anywhere.
Agent Premium therefore buys nothing Pro doesn't, and Renter Explorer and
Renter Premium buy nothing at all. This takes those three off sale, and
because every promotional campaign granted a Premium plan, it also:

- points the agent campaigns at Agent Pro, the same effective entitlement,
  so a trial never hands out a plan the pricing page doesn't sell;
- switches the renter campaigns off, since a renter trial unlocks nothing.

**Why a migration and not the seeders.** Both seeders now write `is_active`
on create only (#105's rule: a seeder must not write what an operator
controls), so they can set it for a fresh install but can't change an
existing one. And running a seeder is an optional deploy step, which a
change like this can't depend on.

**What it leaves alone:** grants and subscriptions already issued against
the hidden plans keep resolving until they expire, and every other campaign
column (an operator's `config`, dates, and the agent campaigns' on/off
switch). A missing row is skipped, so the migration is a no-op on a fresh
database where the seeders haven't run yet.

**`private const HIDDEN_PLANS = ['agent-premium', 'renter-explorer', 'renter-premium'];`**

Plans with no enforced entitlement beyond a cheaper plan's.

**`down()`**

Puts the three plans back on sale and the agent campaigns back on
Premium: both were seeder-forced before, so their prior state is known.
The renter campaigns stay off, because their on/off switch belonged to an
operator and what it was before can't be recovered.

## `database/migrations/2026_09_19_224151_move_profile_avatar_to_media.php`

**`extends`**

The avatar becomes uploaded media instead of a URL someone else hosts (#135).

`profiles.avatar_url` accepted any URL and every profile viewer's browser
fetched it: a tracking pixel that logs who looks at which agent, or an image
that changes after it was moderated. Replacing it with a reference to a row
in `media` puts the avatar on our own disk, through the pipeline that strips
EXIF and builds derivatives.

`nullOnDelete`, so deleting the media row (an avatar replaced, or a takedown)
leaves the profile without an avatar rather than pointing at nothing.

Pre-launch, so the old external values are simply dropped with the column —
nothing worth migrating, and re-uploading is the only honest way to bring an
image onto our disk.

**`$table->foreignId('avatar_media_id')->nullable()->after('bio')->constrained('media')->nul…`**

The index rides along in the same ALTER as the column it covers,
which is why this migration is allowlisted in the CONCURRENTLY
sweep: on a table that has no such column yet, there is nothing to
lock out of.

**`$table->index('avatar_media_id');`**

PostgreSQL does not index a foreign key for you, and the
nullOnDelete cascade scans this column every time a media row is
deleted — which is every avatar replacement and every takedown.

## `database/migrations/2026_10_06_134052_phase_b_feed_indexes.php`

**`extends`**

Phase B feed indexes.

`available_from` is one of three values SearchListingRequest accepts for
`sort_by` and had no index, so sorting by it sorted the whole filtered set.
The index is `(available_from, id)` rather than `(available_from)` because the
feed breaks ties on `id` in the sort's own direction: `available_from` is a
DATE, so many listings share a value, and without a tiebreaker OFFSET
pagination repeats or skips them. The composite serves that whole ORDER BY in
either direction (a btree scans backwards for free), and it is exactly the key
a later move to keyset pagination needs.

`media` carried two identical indexes on (mediable_type, mediable_id) —
`media_mediable_lookup_index` and `media_mediable_type_mediable_id_index`.
A duplicate costs a write on every media insert and serves no read the other
does not already serve. The survivor is the `morphs()` default,
`media_mediable_type_mediable_id_index`.

**`public $withinTransaction = false;`**

CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction block, and
Laravel wraps PostgreSQL migrations in one by default.

**`up()`**

Build the (available_from, id) index and drop the duplicate media index.

**`DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::AVAILABLE_FROM_INDEX);`**

A failed concurrent build leaves an index marked indisvalid = false:
ignored by the planner, still maintained on write, and still visible
to IF NOT EXISTS — so a plain retry would succeed without building.

**`down()`**

Restore the duplicate media index and drop the (available_from, id) index.

**`DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::DUPLICATE_MEDIA_INDEX);`**

Same invalid-namesake trap as up(), in the other direction.

## `database/migrations/2026_10_16_034145_add_pool_key_to_media_table.php`

**`up()`**

Demo data only (Phase C1): rows that share one set of stock-photo files
under demo/{pool_key}/ instead of owning their own derivatives. About
37,500 demo rows point at 80 photos; real files per row would mean
roughly 225,000 files.

Never set in production: `app:verify-production-safety` fails if any row
carries one. No index, because nothing queries by it. A nullable column
without a default is a metadata-only change on PostgreSQL, so it takes
no table rewrite and no long lock.

## `database/migrations/2026_10_20_000001_lowercase_user_emails.php`

**`extends`**

#225: addresses are matched in one form only, trimmed and lowercased, and
this brings the rows already stored to that form.

Two rows that differ only by case would collide on users_email_unique once
lowercased. Merging two accounts is a human decision (which one keeps the
listings, the visits, the trust score?), so the migration changes nothing
and names them instead. No index is created, so CONCURRENTLY doesn't apply.

**`down()`**

Lowercasing can't be undone, and nothing needs undoing: the stored form
is the one every lookup now uses.

## `database/migrations/2026_10_20_032010_add_one_pending_verification_per_user_index.php`

**`extends`**

One pending identity verification per user (#237).

`VerificationService::submit` refuses a second submission while one is under
review, but checks first and inserts later, so two submissions in flight
together both passed and both landed in the admin queue. One pending row at a
time also bounds the attempt count: a new attempt can only exist once the
last one is decided.

Built like the wave-1 indexes (`2026_07_07_120000`): CONCURRENTLY, so the
table stays writable during the build; probed first, so an existing duplicate
stops the migration before anything is built; and an invalid index left by a
failed build is dropped, so a retry actually builds.

⚠️ 'pending' is VerificationStatus::PENDING's value, hardcoded in SQL.
Renaming that case needs a migration that rebuilds this index.

**`public $withinTransaction = false;`**

CREATE INDEX CONCURRENTLY cannot run inside a transaction block.

## `database/migrations/2026_10_21_000001_add_aliases_to_locations_table.php`

**`extends`**

Other names a location goes by (#167): spellings people type ("Ndobong" for
Ndogbong) and names a place had before the review renamed it ("Makepe").
Search and the agents' neighbourhood picker match on them as well as on the
name.

Nullable, and null means "never set": the seeder fills only a null value, so
an alias list an admin edits later is never overwritten. No index, because
nothing filters on it in SQL: the picker matches against the cached tree.

## `database/migrations/2026_10_21_000002_apply_reviewed_douala_neighbourhoods.php`

**`extends`**

Applies the user's review of the Douala list (#167) to a database that was
seeded before it, once.

Such a database holds the 13 neighbourhoods the seeder used to write. The
review renamed two and moved nine:
- **Makepe is now "Makepe Missoke"**, at the point the user placed.
- **Ndokotti is now "Ndokoti"**, at OpenStreetMap's position. The user found
  "Ndokotti" was the same place, misspelled and misplaced.

Both are renamed **in place**, keeping their rows, ids and uuids. Every
property and saved search that points at them still does, so nothing is
re-pointed or retired, and the old names stay as aliases, so typing them
still finds the place.

Done here rather than in LocationSeeder: the seeder only ever creates, so it
can't overwrite a location an admin edits once that exists (#226). The
values are frozen in this file, not read from the CSV, so the migration does
the same thing whatever the list later becomes.

A fresh database has no Douala yet, and this does nothing: the seeder then
writes the reviewed list directly.

**`private const RENAMED = [`**

- Var: old name => after the review

**`private const MOVED = [`**

- Var: name => [lat, long] after the review

**`private const BEFORE = [`**

- Var: name => [lat, long] before the review, for down()

**`refreshCatalogue()`**

Query-builder writes fire no model events, so the cached location tree
is emptied here, as the bulk paths elsewhere do.

## `database/migrations/2026_10_21_000003_add_zone_proposals_to_profiles_table.php`

**`extends`**

Areas an agent works in that the Douala list doesn't have yet (#167).

`zone_coverage` now holds references to the reviewed list, so a place it
lacks needs somewhere to go: here, as the agent typed it, for an admin to
add to the list (#226). Nullable jsonb, no index: nothing filters on it.

## `database/migrations/2026_10_21_000004_convert_zone_coverage_to_references.php`

**`extends`**

Turns the names agents typed into references to the reviewed list (#167).

Until now `zone_coverage` held free text. Each name is matched against the
Douala neighbourhoods' names and aliases, ignoring case and accents, so
"ndobong" finds Ndogbong and "Makepe" finds Makepe Missoke (the review
renamed it and kept the old name as an alias). Names that match nothing are
kept, word for word, in `zone_proposals`, for an admin to add (#226).

**Needs the full list seeded first.** Converting against the old 13 would
turn most agents' areas into proposals for good, so the migration stops when
a profile has names to convert but the list holds 13 neighbourhoods or
fewer. Deploy order: migrate, `db:seed --class=LocationSeeder`, migrate
again (prodLog).

A value that is already a uuid is left alone, so running it twice changes
nothing.

**`down()`**

Back to names: each reference becomes its neighbourhood's name, and the
proposals rejoin the list they came from.

## `database/migrations/2026_12_24_222608_add_device_id_to_personal_access_tokens_table.php`

Nullable, because older tokens and direct API clients have no device id. No
index: a lookup always names the user, and one user has few tokens.

## `database/migrations/2026_12_25_110000_split_room_property_type.php`

Existing rooms become "Chambre simple", whose meaning is the old description
of "Room". An agent changes a listing to "Chambre moderne" by hand: nothing in
the data tells them apart. On an empty database it does nothing, and the
seeder creates both types.

## `database/migrations/2026_12_25_120000_create_two_factor_credentials_table.php`

`two_factor_confirmed_at` sits on the token, so each session needs its own code.

## `database/migrations/2026_12_25_130000_add_files_pending_since_to_media_table.php`

Set while a photo's files still have to follow its listing (#303). The partial
index holds only waiting photos, so the hourly sweep never scans the table.

## `database/migrations/2026_12_26_090000_add_kept_and_published_dates_to_market_activities.php`

`published_at` is the last publication, `kept_at` the agent's choice to keep the
listing when the plan ends. Both stay empty for existing listings. The ranking then
uses the creation date.

## `database/migrations/2026_12_26_090100_create_plan_ends_table.php`

One row per agent and per day the listings come down: which reminder was sent, and
how many listings stayed or went to draft.

## `database/migrations/2026_12_26_100000_add_promotion_columns.php`

`stopped_at` tells a stopped promotion from one that reached its end. `disabled_at` is the
day an automatic offer was switched off. `plan_ends.campaign_id` lets a finished promotion
say how many listings came down.

## `database/migrations/2026_12_26_100200_add_announced_at_to_user_grants.php`

When the start email of a promotion was handled. Only promotions use it.

## `database/migrations/2026_12_26_150000_create_agreements_table.php`

The index on `(user_id, document, id)` serves the only question asked: the newest line of one person for each document.

The trigger refuses every update and every direct delete. A delete that comes from the account's foreign key runs inside another trigger (`pg_trigger_depth() > 1`), so removing an account still removes its lines.

## `database/migrations/2026_12_27_100000_let_identity_photos_be_erased.php`

The paths can be empty once the photos are erased. `photos_due_at` marks photos that must go
before their normal period, because the person took back their agreement. Going back writes an
empty text in the paths that were erased: the photos themselves can't come back.

## `database/migrations/2026_12_27_100100_drop_photo_positions_from_media.php`

Nothing read these two columns. Dropping them also erases the positions already stored, which
was approved with #322. Going back brings the columns back empty.

## `database/migrations/2026_12_27_100200_delete_listings_of_deleted_properties.php`

Properties deleted before #285 left their drafts behind, and a property with a listing is never
erased. The drafts get today's date, so they stay the full period. Going back changes nothing.
