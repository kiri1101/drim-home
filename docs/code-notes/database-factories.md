# Notes: database/factories

## `database/factories/AuditLogFactory.php`

**`forTarget()`**

Attach a polymorphic target to the logged action.

## `database/factories/ConversationFactory.php`

**`withParticipants()`**

Create a conversation with two participants.

## `database/factories/MarketActivityFactory.php`

**`withPhotos()`**

Enough photos on the listing's property to publish (#131 requires 3 by
default). The images are unprocessed, so the photo quality gates skip
them and only the count applies.

## `database/factories/ProfileFactory.php`

**`definition()`**

Define the model's default state.

## `database/factories/PushSubscriptionFactory.php`

**`'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.bin2hex(random_bytes(16)),`**

Unique per row: the endpoint carries a database-level unique index,
and a shared faker value would collide the moment a test registers
two devices.

## `database/factories/RoleFactory.php`

**`definition()`**

Define the model's default state.

**`agent()`**

Create an agent role.

**`admin()`**

Create an admin role.

## `database/factories/UserFactory.php`

**`protected static ?string $password;`**

The current password being used by the factory.

**`definition()`**

Define the model's default state.

**`configure()`**

Every user gets a Profile attached automatically — Phase 5.5 wired the
profile.country_id NOT NULL FK, and most domain code reads through the
profile chain. Auto-creating it keeps every existing test green without
a per-test `Profile::factory()` call.

**`unverified()`**

Indicate that the model's email address should be unverified.

**`phoneVerified()`**

Create a user with phone verified.

**`social()`**

Create a social login user (no password).

**`withRole()`**

Assign a role to the user after creation.

**`publishingEnabled()`**

Clear this agent to publish, as an admin approval would.

Agent accounts start with `publishing_enabled_at` null (audit #25), so any
test that publishes through the API needs this. Written with forceFill
because the column is not mass-assignable.

**`emailUnverified()`**

Leave the email address unconfirmed.

The default state verifies it, so the whole existing suite keeps working
unchanged now that `verified.email` gates the authenticated routes. Named
for the email specifically to stay unambiguous next to
{@see self::identityVerified()}, which is the unrelated KYC gate.

**`identityVerified()`**

Mark the user as identity-verified by attaching an APPROVED
IdentityVerification record. Required for booking visits after
Phase 14's KYC gate landed on POST /api/v1/visits.

**`inCountry()`**

Place this user's profile in a specific country (overrides the CM default).

## `database/factories/VisitFactory.php`

**`scheduled()`**

Accepted by the agent, visit still ahead. Accepting records no
attendance (#129), so neither confirmation is set.

**`agentConfirmed()`**

Attendance can only be confirmed once the visit time has passed, so
the confirmed states below put the visit in the past. A confirmation
on a future visit is a state the API can't produce.
