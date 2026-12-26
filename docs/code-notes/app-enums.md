# Notes: app/enums

## `app/Enums/AuditAction.php`

**`AuditAction`**

Typo-safe vocabulary for the `action` slug stored on audit_logs.
The DB column and API contract stay plain strings (frontend maps copy);
this enum just keeps writer call-sites honest. Grows per sub-phase.

**`case EmailChangeRequested = 'account.email_change_requested';`**

Account-security events, actor = the account holder rather than an admin.
These are the rows an incident investigation actually reaches for: an email
change is how an account is taken over, and a password reset is how it is
kept. Everything above this line is something staff did; everything below
is something that happened to an account.

## `app/Enums/EnforcedFeature.php`

**`EnforcedFeature`**

Plan features that code actually enforces. Each case names a `features.slug`.

Seeding a feature doesn't make it real: until #130, fifteen of the sixteen
seeded features gated nothing, and pricing would have sold them anyway. A
slug belongs here if and only if some code path reads it to allow or refuse
something. Only these reach public surfaces such as `GET /plans`.

**Implementing a feature?** Add its case here in the same change as the code
that enforces it. That is what puts it on the pricing page.

**`case MAX_ACTIVE_LISTINGS = 'max_active_listings';`**

Live listings an agent may have at once; `-1` is unlimited. Read by ListingQuotaService.

## `app/Enums/FeatureValueType.php`

**`validationRule()`**

Laravel validation rules for an incoming plan_feature value of this type.

INT is floored at -1 rather than 0: -1 is the system-wide "unlimited"
sentinel (see PlanSeeder's paid tiers), so it is the smallest value with a
meaning. Anything below it would be stored happily and then read by
ListingQuotaService as a limit no agent can be under, blocking publishing
entirely with nothing to explain why.

**`serialize()`**

Normalize a validated value to the JSON text stored in `plan_feature.value`.

The pivot has always held JSON (PlanSeeder json_encodes on the way in,
PlanResource and FeatureGateService json_decode on the way out), so the
admin write has to produce the same representation rather than a bare
string — otherwise `json_decode` throws on the next read.

## `app/Enums/NotificationCategory.php`

**`NotificationCategory`**

Grouping + mutability tier for notification types. CRITICAL notifications
(security signals) cannot be muted by users; the rest can.

**`isMutable()`**

Whether a user may silence notifications of this category. Security-grade
notices stay on regardless of preference.

## `app/Enums/NotificationChannel.php`

**`NotificationChannel`**

The delivery channels an admin may configure on a notification type.

A closed vocabulary rather than free strings: `default_channels` is now
editable through the admin API, and an unrecognised value there would be
accepted, stored, and then silently dropped at delivery — a notification type
that looks configured and sends nothing.

**`driver()`**

What Laravel's notification system expects: a driver name for the built-in
channels, a class name for the custom one.

## `app/Enums/PaymentPurpose.php`

**`PaymentPurpose`**

What a payment_transactions row is paying for. Only `subscription_charge`
is wired today; future entries (`featured_listing`, `report_purchase`) will
slot in without schema changes when those features land.

## `app/Enums/PublishingStatus.php`

**`PublishingStatus`**

Whether an agent's listings can reach renters, and if not, why (#133).

`profiles.publishing_enabled_at` alone can't answer the "why": identity
approval sets it, while an admin revocation and an upheld report's freeze
(#96) both clear it back to null, the same value a brand-new agent has. The
identity verification is what separates "not yet" from "taken away".

**`case AWAITING_IDENTITY = 'awaiting_identity';`**

Never cleared: their identity isn't approved yet.

**`case SUSPENDED = 'suspended';`**

Identity approved, but publishing was revoked or frozen by an admin.

## `app/Enums/ReportReason.php`

**`ReportReason`**

Lightweight categorization for user-submitted reports. Free-text rationale
still goes on the report's `details` field; the enum is for filtering /
analytics / admin triage.

## `app/Enums/SettingValueType.php`

**`SettingValueType`**

The storage/cast contract for a {@see PlatformSetting}. Values
live in a single text column; this enum knows how to validate incoming input,
serialize it to text for storage, and cast it back to its native PHP type on
read. Only `Integer` is used at launch; the rest are headroom for future
tunables.

**`validationRule()`**

Laravel validation rule for an incoming override value of this type.

**`serialize()`**

Normalize a validated value to its text representation for storage.

**`cast()`**

Cast a stored text value back to its native PHP type.

## `app/Enums/UserRole.php`

**`UserRole`**

Defines the available user roles in the system.

**`case SuperAdmin = 'superadmin';`**

The owner. Does everything Admin does, plus manages admin accounts, and is
the only audience for the audit log.

Never assignable through the API — see {@see UserModerationService}.
The only way to hold it is `php artisan superadmin:designate`, which needs
shell access to the server.

**`label()`**

Get the human-readable label for this role.

## `app/Enums/PhotoProblem.php`

**`PhotoProblem`**

What stops a photo from being published. The order of the cases is the order
in which the publish refusal picks its code. `PROCESSING` is not a fault: it
asks the agent to wait.

## `app/Enums/PlanEndKind.php`

What an ending plan came from. `promotion` is a campaign an admin created, shown by its
name. `offer` is an automatic offer (sign-up trial, identity bonus, referral) or a manual
one, shown by the plan's name, because its campaign name is internal and in English.
