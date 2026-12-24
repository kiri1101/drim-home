# Notes: app/listeners

## `app/Listeners/Agents/GrantPublishingOnIdentityVerified.php`

**`GrantPublishingOnIdentityVerified`**

Clears an agent to publish once an admin approves their identity.

Hung off the existing `IdentityVerified` event rather than called from
`VerificationService::approve()` directly, which is the convention every other
consequence of approval already follows (grant issuance, the in-app
notification). The approval path stays unaware of what it triggers, so future
consequences can be added without touching it.

Scoped to the agent role deliberately. Renters verify their identity too — it
is what gates booking a visit — and most verifications on the platform will be
theirs. Granting publishing rights to every verified user would hand the
capability to exactly the people it was built to keep it from.

**`enablePublishing()`**

Idempotent: re-approving an already-cleared agent must not move the
timestamp, which is the record of when clearance was first given.

forceFill because `publishing_enabled_at` is not mass-assignable — it gates
a capability, so it follows the SEC-11 rule and is written only by the code
authorised to grant it.

## `app/Listeners/Notifications/SendDisputeResolvedNotification.php`

**`handle()`**

Both parties to the visit are notified. The audience flag lets the
frontend pick side-appropriate copy for the same outcome.

## `app/Listeners/Notifications/SendReportResolvedNotification.php`

**`handle()`**

The reporter always learns the outcome. The reported party is notified
only when the report is upheld — a dismissed report carries no signal to
the accused and surfacing it would just invite retaliation.

**`resolveTargetUser()`**

Map the polymorphic target to the user whose reputation absorbed the
penalty — mirrors {@see ReportService::resolveTargetUserId}.
Returns null when the target account/listing no longer resolves (the
penalty still landed by id; we just don't notify a missing account).

## `app/Listeners/Notifications/SendReviewMilestoneNotification.php`

**`handle()`**

Only the milestone review earns the reward, so only it warrants a
notification. Mirrors the threshold gate in the grant-issuing listener.
