# Notes: app/events

## `app/Events/Auth/LoginFromNewDevice.php`

**`LoginFromNewDevice`**

Fired by {@see AuthService::login()} the first time a user
authenticates from a device whose name has no existing token. The deferred D1
security signal: Phase 10 turns it into a "new login from a new device"
notification.

## `app/Events/Grants/IdentityVerified.php`

**`IdentityVerified`**

Fired when a user's identity verification is approved. Drives the
`identity_verified` action-earned grant trigger.

## `app/Events/Grants/ProfileCompleted.php`

**`ProfileCompleted`**

Fired when a user's profile crosses the "completed" threshold (bio, avatar,
and business_phone all present). Drives the `profile_completed`
action-earned grant trigger.

## `app/Events/Grants/ReviewSubmitted.php`

**`ReviewSubmitted`**

Fired when a user submits a review. The `reviews_count_5` action-earned
trigger checks the submitter's running review count and grants once they
reach the configured threshold.

## `app/Events/Reports/ReportResolved.php`

**`ReportResolved`**

Fired when an admin closes out a report. Phase 10 (Notifications) will
register the listener — for now this is a recorded event without an
externalised side effect.

## `app/Events/Subscriptions/SubscriptionExpiring.php`

**`SubscriptionExpiring`**

Fired by `subscriptions:check-expiring` for every active paid subscription
whose `ends_at` falls inside the reminder window. Phase 10 (Notifications)
will register the listener that turns this into a user-facing reminder.

## `app/Events/Visit/DisputeResolved.php`

**`DisputeResolved`**

Fired after an admin resolves a disputed visit. Phase 10 (Notifications)
will register the listener that surfaces the outcome to both parties;
for now this is a recorded event without an externalised side effect.

## `app/Events/Visit/VisitNoShow.php`

**`VisitNoShow`**

Fired by {@see VisitConfirmationService::penalize()} when a
scheduled visit ages past its confirmation grace window. Carries the offender
— the party who absorbed the no-show penalty — so Phase 10 can notify them
that their visit expired and their trust score took the hit.
