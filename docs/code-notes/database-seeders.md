# Notes: database/seeders

## `database/seeders/AmenitySeeder.php`

**`AmenitySeeder`**

Amenities as the client screens name them, in French, grouped under the
categories AmenityCategorySeeder creates.

`firstOrCreate` rather than `updateOrCreate`: `is_active` is admin-editable,
and a seeder that rewrites it would switch an admin's decision back on at the
next deploy — the defect filed as #105.

`name` is the identity key: renaming a seeded amenity in the admin makes the
next deploy recreate the original alongside it. Accepted limitation of
name-keyed seeding.

## `database/seeders/CountrySeeder.php`

**`$countries = [`**

6 CEMAC countries — all on XAF, all active at launch.

**`$model->currencies()->syncWithoutDetaching([`**

Pivot: link to XAF, mark default.

## `database/seeders/DatabaseSeeder.php`

**`run()`**

WithoutModelEvents intentionally NOT used: the HasUuid trait relies on
the model `creating` event to populate the uuid column, which is NOT NULL.
Disabling events here would cause every Model::updateOrCreate(...) seeder
call to fail with a not-null violation on uuid.

**`run()`**

Seed the application's database.

## `database/seeders/DemoContentSeeder.php`

**`DemoContentSeeder`**

Demo catalogue for local development and for capturing Nuxt fixtures.

Three properties matter as much as the content:

- **Production-shaped.** Fixtures captured from this data type the frontend,
  so every row must look like one production would hold. Photos are
  *processed* images: `url` is the relative upload path, which
  {@see MediaPipeline} deletes after processing, so `variants` is the only
  servable image and a frontend built on `url` would break in production.
  Agents are verified, cleared to publish and entitled to unlimited listings,
  as a real agent with this many live listings would be. A minority of
  listings carry a video, a cover that is not the first upload, no
  availability date, and agents with no trust score yet — the shapes a
  frontend must render and that tidy demo data would otherwise never show.
- **Deterministic.** Fixtures are committed and must stay diffable, so a
  payload *shape* change is visible in review. Random uuids, faker output and
  "now" would rewrite every line on every reseed and bury the signal. Uuids
  and faker are pinned; Carbon's clock is frozen. Faker resolves relative
  dates such as 'now' through strtotime(), which ignores Carbon's frozen
  clock, so any date-like column must be set explicitly from Carbon rather
  than left to a factory's faker call.
- **Skewed.** Listings cluster in a few popular neighbourhoods, as a real
  catalogue does. Selectivity drives PostgreSQL's plan choice, so uniformly
  distributed data would validate a plan production never runs.

Determinism is keyed per entity rather than per run. Every agent and every
listing owns a fixed block of uuids and its own faker seed, so a re-run that
finds an agent already present, or a run at a different `--count`, leaves the
surviving rows byte-identical instead of shifting everything after them.

An agent found from a previous run is reused **untouched**: verification,
publishing clearance, entitlement, profile details and trust score are
written when the agent is created and never again, because each of them is
something an admin can change (the #105 rule). The one thing a reused agent
must have is a profile; one without is refused rather than repaired (see
{@see self::assertReusableAgents()}).

Because the output is deterministic, it cannot be layered over an existing
demo catalogue: the pinned uuids would collide. A second run refuses up front
and asks for a fresh database; the whole run is one transaction so a failure
leaves nothing behind.

**`private const HOT_PATTERN = [0, 1, 0, 2, 0, 3];`**

Which of the four hot neighbourhoods each of the first six slots in every
block of ten listings lands in (60% of listings; the remaining four slots
spread over the other neighbourhoods). Interleaved rather than contiguous
so location is not correlated with recency.

**`private const AGENT_PLAN_SLUG = 'agent-pro';`**

The plan every demo agent is granted. Each agent holds count/25 live
listings — 200 at the default size — against the free plan's two, so
without it `listings:enforce-quota` would return the whole demo feed to
draft wherever the scheduler runs.

**`private const AGENTS_WITHOUT_TRUST = [6, 13, 22];`**

Agents seeded without a TrustScore row, so fixtures carry `trust: null`:
the real state of an agent nobody has reviewed yet.

**`private const TYPE_NOUNS = [`**

French nouns for the seeded property types. Titles are written in French
whatever language the reference data is in (#166).

**`private const TITLE_PATTERNS = [`**

"What, and where" — the shape agents actually write. No elision traps: always "à".

**`private const FIXED_BEDROOMS = [`**

Property types whose bedroom count is a fixed fact rather than a variable.
Non-residential types have none; a studio's one room is not a bedroom.

**`private const FROZEN_NOW = '2026-10-05 12:00:00';`**

Fixed instant so `created_at` and relative dates do not drift between runs.

**`private const UUID_BLOCK = 1000;`**

Uuids reserved per agent or listing; comfortably above the ~15 a listing consumes.

**`setCount()`**

Set how many listings to create.

**`run()`**

Seed the demo catalogue.

Every refusal happens before the first write, so a refused run leaves the
database exactly as it found it.

- Throws: in production, when a demo catalogue already
                         exists, when a reused agent has no profile, or
                         when reference data is missing

**`fake()->seed();`**

Faker's previous seed is unreadable, so hand back an unseeded generator.

**`assertReusableAgents()`**

Refuse to reuse a demo agent that has lost its profile.

Reused agents are never modified, so one without a profile would stay
that way: no agency or avatar on the agent card, and — because
`publishing_enabled_at` lives on the profile — a 404 from every public
agent route. That is how the dev database once held 25 demo agents and
zero profiles. `profiles.avatar_media_id` references `media`, so a
`TRUNCATE media … CASCADE` (a natural way to clear demo listings) empties
`profiles` too while leaving the users behind.

**`ensureReferenceData()`**

The demo data hangs off roles, property types, the location tree and the
agent plan, none of which a test or a fresh database is guaranteed to have.

Checks that refuse come before the seeders that write, so a refusal leaves
nothing behind.

**`seedCatalogue()`**

Create the agents and the listings.

**`$isSale = intdiv($i, 7) % 7 === $i % 7;`**

Property type rotates on `$i % 7`, so any sale rule that is a
function of `$i % 7` alone (`$i % 7 === 0`) puts every sale on one
type. Comparing the type slot with the *block* number
`intdiv($i, 7) % 7` instead gives each type exactly one sale in
seven of its own listings, and the period (49) shares no factor
with the agent (25) or hot-slot (10) cycles.

**`seedAgents()`**

Agents are looked up by a fixed email so a re-run reuses them instead of
colliding on their pinned uuids. A reused agent is returned as found.

**`createAgent()`**

A new agent in the state a real, active agent is in: identity approved,
cleared to publish, and on a plan that covers their live listings.

The verification is created directly rather than through
`UserFactory::identityVerified()`, whose `approved()` state creates a
reviewer User for every agent; `reviewed_by` is nullable, so the demo
leaves it empty instead of minting 25 phantom admins.

**`describeProfile()`**

Agency and bio on overlapping subsets (every fourth agent is
independent, every third has no bio), so the agent card meets each
combination it has to lay out.

No avatar photos (Phase C1). A stock portrait would present a real
person's face as a fictional agent, and the old avatar rows had no
files. The card shows initials.

**`trustScoreFor()`**

Mostly fractional scores, as the recompute produces, with every fourth
agent on a whole number.

**`seedPropertyMedia()`**

A listing's photos, in the shape production holds once the queue has
processed them.

`order` follows upload position, while the cover moves around (see
{@see self::coverPosition()}). One listing in eight leads with a video,
which MediaService accepts and never processes, so it has no dimensions
and no variants.

**`$photo = $isVideo ? null : DemoPhotoPool::pick($propertyType->name, $caption, $i, $positi…`**

Real stock photos, shared through the pool (Phase C1); their own dimensions decide portrait or landscape.

**`coverPosition()`**

Which upload is the cover.

Varied per listing so the cover is usually NOT the first upload, as when
an agent picks one. If it always were, the cover would also be the lowest
id and `order` 0, and any ordering bug that only shows when cover and
upload order disagree would be invisible in the demo data — which is
exactly how a cover-ordering bug once hid. Half the listings that lead
with a video keep it as the cover, as MediaService leaves it when nobody
changes it; the rest move the cover onto a photo.

**`titleFor()`**

A French title: what the property is, and where.

**`descriptionFor()`**

Three distinct sentences from the bank that fits the type. On the
twelve-sentence bank, offsets 0, 4 and 8 can never collide.

**`captionFor()`**

Alt text by upload position. Land and business premises get a neutral
caption — "Cuisine" on a plot of land would be nonsense.

**`roomsFor()`**

Bedrooms (and, for land, every room) where the property type fixes them;
otherwise the factory's values stand.

**`amenitiesFor()`**

Zero to five amenities, starting at a different one each listing, so every
amenity is used and an amenity filter has something to find.

**`availableFrom()`**

Mostly a future date; one listing in nine has none and one in nine a date
already past — both of which the client shows as available now.

**`pin()`**

Gives the entity about to be built its own uuid block and faker seed.

Faker's `unique()` remembers every value it has handed out in this
process, and a remembered value makes it draw again — which shifts every
later draw. Factories call it (UserFactory's email and phone, the
verification's document number), so without the reset an agent created a
second time in one process comes out different from the first. Clearing
it here keeps each entity a function of its own seed alone.

## `database/seeders/LocationSeeder.php`

**`LocationSeeder`**

Seeds the Cameroon -> Douala -> neighbourhood tree.

Douala's neighbourhoods come from `data/douala-neighbourhoods.csv`, the list
the user reviewed row by row (#167): OpenStreetMap's quarters merged with the
platform's original 13, corrected by hand. Names and positions © OpenStreetMap
contributors, ODbL.

Goes through the model (not the query builder) so HasUuid fills the NOT NULL
uuid column, and uses `withTrashed()->firstOrCreate` so it is safe to run on
every deploy. `withTrashed` is the part that carries the behaviour: without
it a location an admin soft-deleted is invisible to the lookup, so the next
deploy would create a fresh copy and silently undo the deletion (#105).

It only ever creates. An existing row keeps its position and, once set, its
aliases: those belong to whoever edits locations, and the review's own
changes to existing rows went in through a one-time migration instead
(`apply_reviewed_douala_neighbourhoods`).

`name` (within a parent) is the identity key: renaming a seeded location in
the admin makes the next deploy recreate the original alongside it. Accepted
limitation of name-keyed seeding.

**`public const PINNED_AS = [`**

Neighbourhoods the review renamed, pinned under their old names so a
fresh database gets the uuids a migrated one kept.

- Var: name => name it was pinned under

**`if ($location->aliases === null) {`**

A row seeded before aliases existed gets them once; a set value is never overwritten.

## `database/seeders/NotificationTypeSeeder.php`

**`NotificationTypeSeeder`**

Registers the eight notification types shipped in Phase 10. `key` matches each
Notification's databaseType() slug, and `default_channels` seeds to
['database'] — in-app only until an admin enables more.

Idempotent, and **split by owner**: identity is corrected on every run while
operator configuration is written on create only. See the note in run().

**`$record = NotificationType::query()->firstOrNew(['key' => $type['key']]);`**

Split by owner, the rule from #105: a seeder must not write a
column an admin can edit.

`name` and `category` are identity and are corrected on every run.
`is_active` and `default_channels` are operator configuration — an
admin muting a noisy type, or enabling push on one, must not have
it reverted by the next `db:seed`, silently and with nothing in the
logs. Both are written on create only.

`firstOrNew` rather than `updateOrCreate` because the two sets have
to be applied conditionally, and because `default_channels` is NOT
NULL — it has to be present on the insert.

Fresh installs and the test suite are unaffected: no row exists, so
the defaults apply.

## `database/seeders/PaymentGatewaySeeder.php`

**`$gateways = [`**

`is_active` is seeder-owned: there is no admin API for gateways, so
this is the single writer and updateOrCreate is correct here (the
#105 rule bites only where an admin can edit the same column).

PayUnit ships **inactive**. A driver exists for it, but routing traffic
there is an operational decision, not a side effect of deploying: it
needs `is_active` flipped *and* the country_currency_gateway pivot
repointed. Two steps, both deliberate.

## `database/seeders/PlanSeeder.php`

**`run()`**

Tentative launch pricing — confirmed in plan/context.md (Agent: Free/Pro/Premium,
Renter: Free/Explorer/Premium). All values stored as DB records so they can be
adjusted from the admin dashboard without code changes.

Only plans whose entitlements the code enforces are on sale (#130, decision
D4). Today that is `max_active_listings` alone, so Agent Premium (which buys
nothing Pro doesn't) and both renter paid tiers (which buy nothing) ship
with `is_active` false. They stay seeded so a real feature can put them back
on sale, and so existing grants and subscriptions keep resolving.

**`$plan = Plan::query()->firstOrNew(['slug' => $row['slug']]);`**

`is_active` is written on create only. It used to be forced to true
on every run, so taking a plan off sale lasted until the next deploy
that seeded: the #105 bug class. Whether a plan is on sale is decided
by a migration or an operator, never as a side effect of seeding.
Everything else here is seeder-owned: no admin endpoint edits it.

**`$existing = $plan->features()->pluck('features.id')->all();`**

Create-only, deliberately. This was `sync($sync)`, which rewrote
every pivot row on every run — harmless while feature values were
seed-only, and a live bug the moment #101 let an admin edit them:
any deploy that seeded would silently revert their configuration.
A seeder must not write a column an admin can edit.

The cost of the split is that a feature *removed* from the array
above no longer detaches on the next run. That is the right trade:
un-granting an entitlement is a deliberate act that should be a
migration or an admin action, not a side effect of seeding.

## `database/seeders/PlatformSettingSeeder.php`

**`PlatformSettingSeeder`**

Registers the operational knobs that are admin-tunable at runtime (Phase
12.6; `media.min_photos_to_publish` added in #131). Each row is seeded with `value = null`, meaning "no override — use the
config default"; an admin PATCH sets the override, and clearing it back to
null reverts to config. `key` mirrors the config dot-path so the
platform_setting() helper's fallback is a plain config($key) read.

Deliberately excluded: trust weights (interdependent + need a recompute to
apply) and verification secrets/disk (security/infra). Those stay in config.
Idempotent (updateOrCreate on key) and never clobbers an existing override.

## `database/seeders/PromotionalCampaignSeeder.php`

**`run()`**

Seeds the canonical launch-time campaigns. Both renter and agent audiences
receive parallel campaigns so the launch growth lever covers both sides.

- `launch-promo-{audience}` — INACTIVE by default. Flip `is_active=true` and set
  `ends_at` from the admin dashboard (or via tinker) to start the launch window.
  Grants expire on `ends_at` thanks to `grant_until_campaign_end=true`.
- `signup-trial-{audience}` — ACTIVE. Every new signup gets a 30-day trial.
  The continuous knob that survives the launch promo.
- `verified-identity-bonus-{audience}` — ACTIVE. Verifying ID adds another 30 days.
  The KYC synergy from Phase 14 — friction becomes an unlock, not a tax.
- `referral-{audience}` — ACTIVE. Inviter and invitee each get 30 days. Viral lever.

What a trial grants (#130, decision D4): **agents get Pro**, the highest tier
that is on sale. Premium buys nothing Pro doesn't, and granting a plan the
pricing page doesn't sell would leave trial users holding something they
can't renew. **Renter campaigns are created switched off**: no renter paid
tier has an enforced feature, so a renter trial unlocks nothing. They still
point at Renter Premium, so switching one on later is an operator decision
once that plan sells something real.

**`$onByDefault = [`**

Whether a campaign starts switched on when its row is first created.

**`$record = PromotionalCampaign::query()->firstOrNew(['slug' => $campaign['slug']]);`**

Split by owner, the rule from #105 — and this was the worst of the
three seeders it applies to, because its admin editor already
existed. `updateOrCreate` rewrote the **entire row** on every run,
including the four columns `PATCH /admin/campaigns/{campaign}`
edits.

The concrete failure: `launch-promo-*` ships inactive and is
*started* by flipping `is_active`. Any deploy that seeded therefore
switched a running promotional campaign back off — no error, no log
line, and diagnosed weeks later as "conversions dropped".

Seeder-owned (identity, corrected every run): slug, name, type,
plan_id. UpdateCampaignRequest states outright that type, plan and
slug are not editable, so there is no contest over them.

Admin-owned (written on create only): is_active, starts_at,
ends_at, config.

The cost, taken knowingly: a config key added to this seeder later
will not reach environments that already have the row. That is the
right trade — an operator's tuning surviving a deploy matters more
than a new default arriving automatically, and the admin API is
audited where a silent seeder rewrite is not.

## `database/seeders/RoleSeeder.php`

**`run()`**

Seed the roles table with default roles.

## `database/seeders/Support/DemoPhotoPool.php`

**`DemoPhotoPool`**

The demo catalogue's stock photos (Phase C1, spec §4): 82 openly licensed
photos (Openverse: CC0, public domain, CC BY, CC BY-SA) in
`database/seeders/demo-photos/`, shared by every demo media row through
`media.pool_key`.

Which photo fills a slot is a function of the property type, the slot's
caption, the listing's seed and the position alone. So the 5,000-listing
catalogue comes out identical on every run, and every count the client's
tests assert stays put.

**`private const ROOMS = [`**

Where a residential listing's caption sends its photo.

**`private const EXTERIORS = [`**

The outside of each residential type.

**`private const WHOLE_TYPE = ['Land' => 'land', 'Commercial' => 'commercial', 'Industrial' …`**

Non-residential types show their own kind of place at every position ("Vue 1", "Vue 2"…).

**`photos()`**

Every pool photo, keyed by pool key (`kitchen-03`).

**`directory()`**

Where the committed originals, `manifest.json` and `CREDITS.md` live.

**`sourcePath()`**

The committed original of one pool photo.

**`pick()`**

The pool photo for one photo slot of one listing.

Consecutive positions step by 1 through the category, so a gallery shows
every photo of a category before it repeats one. A step sharing a factor
with a category's size cycles through only part of it: a step of 3 over
the six industrial photos showed two, alternating.

**`roomCategory()`**

The category a residential caption names; "exterior" depends on the type.

## `database/seeders/Support/ReferenceUuid.php`

**`ReferenceUuid`**

Deterministic UUIDs for seeded reference data.

`HasUuid` draws a random v4 UUID on create, so every `migrate:fresh --seed`
gave Akwa or "Apartment" a new id — and every fixture that embeds one, or
filters by one, changed with it (#193). Pinning the id to the row's natural
key makes a fresh seed reproduce it. Only rows a seeder *creates* are
affected: existing rows on QA or production keep the id they already have.

**`public const NAMESPACE = 'a3d1f6e2-7c4b-4e8a-9b1d-2f6c8e0a5b37';`**

Fixed namespace for reference-data uuid5 values. Never change it.

**`pinned()`**

Run a create-or-update with the next generated UUID pinned to this row.

## `database/seeders/PropertyTypeSeeder.php`

**`PINNED_AS`**

"Chambre simple" is the old "Room" type under its new name (#220), and keeps
its uuid, so saved links and searches still work.

"Chambre moderne" is last, so the other types keep their order in the demo
catalogue. The demo seeder gives it half of the rooms.
