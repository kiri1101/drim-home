# Notes: app/notifications

## `app/Notifications/AgentPublishingRestoredNotification.php`

**`AgentPublishingRestoredNotification`**

Tells an agent their publishing rights are back.

Explicit about the fact that nothing is republished automatically — restoring
access is a decision about the account, not an instruction to put previously
pulled listings back in front of renters, and the agent is the one who should
choose what still stands.

## `app/Notifications/AgentPublishingRevokedNotification.php`

**`AgentPublishingRevokedNotification`**

Tells an agent their publishing rights have been withdrawn, and why.

Someone whose listings stopped reaching renters — or vanished from the site
entirely — must be told the reason, or the support queue becomes the
notification channel. Mail-only and sent directly, like the other
account-blocking notices: a decision that stops someone trading must not be
silenceable by a notification preference.

## `app/Notifications/Channels/WebPushChannel.php`

**`WebPushChannel`**

Delivers a notification to every browser a user has registered (#115).

The third channel alongside `database` and `mail`. It matters most for the
notifications whose value decays fastest — a visit outcome, a plan about to
lapse, a login from a new device — which until now landed only in an inbox.

**`__construct()`**

The client is resolved lazily rather than injected, because constructing it
validates the VAPID keypair and throws when there is none. Injecting it
would run that check *before* the configured() guard below — so an
environment without keys would fail at container resolution, taking down
every other channel on the notification with it.

Resolution still goes through the container, so a test double binds exactly
as it would for a constructor dependency.

**`if (! $this->configured()) {`**

An environment with no keypair degrades to "no push" rather than
throwing. A notification usually has more than one channel, and an
exception here would fail the whole send — taking the mail down with
it because push was not configured. The quiet channel is the right
failure.

**`Log::warning('Push subscription could not be queued', [`**

A malformed row cannot be fixed by retrying, and must not stop the
user's other devices from being notified.

**`flush()`**

Send the batch, then act on what came back.

**404 and 410 are the only reasons to delete.** They mean the browser
dropped the subscription — the user cleared site data, uninstalled the app,
revoked permission — so retrying is a growing pile of guaranteed failures.

Every other failure is the push service having a bad day. Deleting on those
would silently unsubscribe users during an outage, and they would never know
to re-enable it.

**`$reports = $webPush->flush();`**

Returns a Generator, not an array — reports arrive as each request
completes rather than after the whole batch. `foreach` handles it,
but anything expecting an array (a test double included) will trip
the declared return type.

## `app/Notifications/ConfirmEmailChangeNotification.php`

**`ConfirmEmailChangeNotification`**

Sent to the **new** address when an email change is requested.

Delivered as an on-demand notification rather than through `$user->notify()`,
because the user's own mail route is still the old address — the whole point is
that `users.email` has not moved yet.

**`confirmUrl()`**

The hash is taken over the *pending* address, so the link dies the moment
the pending change is cancelled or replaced — no revocation list needed.

## `app/Notifications/DisputeResolvedNotification.php`

**`DisputeResolvedNotification`**

In-app outcome notice for a resolved visit dispute. Both parties receive one;
the `audience` field ('renter' | 'agent') lets the frontend pick the right
copy since an upheld dispute reads very differently to each side.
Dispatched from a listener on {@see DisputeResolved}.

## `app/Notifications/EmailChangeRequestedNotification.php`

**`EmailChangeRequestedNotification`**

Sent to the **current** address when an email change is requested.

This is the security half of the flow, and the reason the pending-email pattern
is worth the extra column: a session thief can start a change, but the real
owner is told while the account is still theirs, and the cancel link lets them
stop it without contacting support. A notice with no action attached would tell
them something is wrong and leave them unable to do anything about it.

**`return ['mail'];`**

Mail only, and sent via $user->notify() rather than through
NotificationDispatcher. A security notice must not be mutable by
notification preferences, and it has to reach someone who is not
logged in — which an in-app row would not. Staying off the `database`
channel also keeps an unregistered type slug out of the Phase 12
notification-type registry.

**`maskedEmail()`**

The address is masked so this notice cannot be used to read back an address
an attacker typed — it confirms *that* a change was requested, not *what to*.

## `app/Notifications/IdentityRejectedNotification.php`

**`IdentityRejectedNotification`**

Tells a user their identity verification was rejected, and why.

The reason has been persisted on the verification record since Phase 13, but
nothing ever delivered it — the user saw a status flip with no explanation and
no idea what to fix. For an agent that is worse than unhelpful: verification is
what unlocks publishing, so a silent rejection reads as the platform being
broken.

Sent via `$user->notify()` directly rather than through
{@see NotificationDispatcher}, and mail-only, for the
same reasons as {@see EmailChangeRequestedNotification}: an account-blocking
decision must not be silenceable by a notification preference, and it has to
reach someone who is not logged in.

## `app/Notifications/IdentityVerifiedNotification.php`

**`IdentityVerifiedNotification`**

In-app confirmation that the user's identity verification was approved and a
reward grant issued. Co-exists with the grant-issuing listener on the same
event; the reward amount stays out of the payload (the frontend renders the
reward copy) until the Phase 12 config registry can supply it.
Dispatched from a listener on {@see IdentityVerified}.

## `app/Notifications/ListingsUnpublishedNotification.php`

**`ListingsUnpublishedNotification`**

Tells an agent that the listings above their plan's allowance have been returned to
draft. It names what ended when a `plan_ends` row explains it, and only the limit when
an admin lowered it.

Mail-only and sent directly, deliberately absent from the `notification_types`
registry — exactly like {@see AgentPublishingRevokedNotification}. An event that
takes an agent's listings off the market must not be silenceable by a
notification preference: the one person who most wants to mute platform mail is
the one who most needs this particular message.

It is also the only prompt to act. Nothing republishes on the agent's behalf, so
an agent who never reads this simply has no live listings and no explanation.

The best listings stay online since 2026-12-26 (#301). Before, all of them came down
and the agent chose afterwards. Now the agent chooses beforehand, and the ranking
decides only when they didn't.

## `app/Notifications/LoginFromNewDeviceNotification.php`

**`LoginFromNewDeviceNotification`**

In-app security notice that a login occurred from a device the account had
not been seen on before. Dispatched from a listener on
{@see LoginFromNewDevice}.

## `app/Notifications/Messages/WebPushMessage.php`

**`WebPushMessage`**

What a push notification says and where it goes.

Deliberately small. A push payload is encrypted per device and there is a
4KB ceiling on it across push services, so this carries a pointer into the
app rather than the content itself — the app fetches the detail when opened,
which also means a notification cannot go stale in a push service's queue.

**`public readonly string $path = '/',`**

Path within the SPA, not an absolute URL — the host comes from config.

**`public readonly ?string $tag = null,`**

Collapse key. Two notifications sharing a tag replace each other on the
device rather than stacking, which is what stops three "your plan
expires" reminders piling up on a lock screen.

**`toArray()`**

The Declarative Web Push shape (RFC 8030 `web_push: 8030`).

iOS 18.4+ renders this with **no service worker involved**; Chrome hands
the raw JSON to the worker, which reads the same `notification` object. So
one payload serves both platforms — the alternative would be branching on
a user agent that the push service has already discarded by the time the
message is delivered.

## `app/Notifications/PasswordChangedNotification.php`

**`PasswordChangedNotification`**

Security notice sent after a password is set or reset.

The point is the negative case: someone who did not do this needs to find out
while they can still act. Sent to the account's verified address, so it reaches
the real owner even when an attacker has just taken the password — the same
reasoning as the warning to the old address in the email-change flow (#78).

## `app/Notifications/ProfileCompletedNotification.php`

**`ProfileCompletedNotification`**

In-app confirmation that the user completed their profile and a reward grant
was issued. Co-exists with the grant-issuing listener on the same event.
Dispatched from a listener on {@see ProfileCompleted}.

## `app/Notifications/QueuedNotification.php`

**`QueuedNotification`**

Base class for every notification the platform sends.

Delivery is queued rather than performed inside the request that triggered it.
Notifications were synchronous by an explicit Phase 10 decision, taken when the
only channel was `database` (a single cheap insert) and the deployment ran no
worker. Both halves of that premise have changed: the deployment now runs a
worker, and mail is joining the channel list — third-party SMTP is exactly the
kind of slow, failure-prone I/O that must not sit on a user-facing request.

The preference gate in {@see NotificationDispatcher}
stays synchronous on purpose, so the send/suppress decision is made against the
user's preferences at event time rather than whenever a worker reaches the job.

After-commit dispatch is configured on the queue connection itself
(config/queue.php), not here — `Illuminate\Bus\Queueable` already declares the
`$afterCommit` property, and the connection-level setting covers every future
job rather than only the ones that remember to opt in.

**`public int $tries = 3;`**

Total attempts before the job is written to `failed_jobs`. Deliberately
finite: a notification that cannot be delivered after three tries is a
problem to investigate, not to retry forever.

**`public array $backoff = [10, 60, 300];`**

Seconds to wait between attempts. Escalating, because the usual causes of
a failed delivery (provider rate limit, transient outage) resolve on a
timescale of minutes rather than seconds. Laravel reuses the final value
for any attempt beyond the length of this array.

**`via()`**

Where this notification goes.

Registry-driven when the type is registered, so enabling push or email on
a notification type is an **admin config change rather than a deploy**.
`NotificationType.default_channels` had existed since Phase 12.5 — seeded,
returned by the API, and read by nothing that decided delivery. This is the
reader it was always missing.

**A subclass that overrides `via()` never reaches this**, and that is the
mechanism, not an accident: the account-critical notifications (publishing
revoked, listings unpublished, password reset, email verification) declare
their own channels and are deliberately absent from the registry. An event
that stops someone trading, or that is the only way back into an account,
must not be silenceable by a preference. Under this design "has an explicit
via()" and "is not configurable" are the same fact.

**`$channels = $configured ?? $this->defaultChannels();`**

Null means the type is not registered; an empty array means an admin
has switched every channel off, which is a decision to respect.

**`defaultChannels()`**

Channels to use when the registry has nothing to say. Overridden by
notifications that are registered but want a different starting point.

## `app/Notifications/ReportResolvedNotification.php`

**`ReportResolvedNotification`**

In-app outcome notice for a reviewed report. The reporter always receives one;
the reported user receives one only when the report is upheld. The `audience`
field ('reporter' | 'target') drives the copy.
Dispatched from a listener on {@see ReportResolved}.

## `app/Notifications/ResetPasswordNotification.php`

**`ResetPasswordNotification`**

The password-reset link.

Unlike the verification and email-change links, this one targets the **SPA**
rather than the API. Those flows could complete themselves the moment the link
was opened; this one cannot — the user still has to choose a new password, so
the link has to land somewhere with a form on it.

The credential is the broker's token, not a URL signature. That difference is
load-bearing: a signed URL stays valid until it expires and can be replayed by
anyone who obtains it, whereas the token row is consumed on use. For a link
that grants control of an account, single-use is the property that matters.

**`resetUrl()`**

The client's French page for choosing a new password (#223).

## `app/Notifications/ReviewMilestoneNotification.php`

**`ReviewMilestoneNotification`**

In-app confirmation that the user hit the review-count milestone and a reward
grant was issued. Co-exists with the grant-issuing listener on the same event,
which gates on the same threshold so this only fires on the milestone review.
Dispatched from a listener on {@see ReviewSubmitted}.

## `app/Notifications/SubscriptionExpiringNotification.php`

**`SubscriptionExpiringNotification`**

In-app reminder that a paid renter subscription is approaching its expiry date. Agents
get `PlanEndingNotification` instead.
Dispatched from a listener on {@see SubscriptionExpiring}.

**`databaseType()`**

Stable type slug stored in the `type` column, decoupled from the class
name so the frontend contract survives refactors.

**`listingsAtRisk()`**

How many live listings this user loses if the plan lapses, or 0.

Only the extra listings: the best ones stay online (#301).

Always 0 for a renter plan: it doesn't affect the listings of a renter who is also an
agent.

Scoped rather than blanket. Most expiring subscribers are already inside the
free allowance and lose nothing, and a warning that does not apply teaches
people to ignore the ones that do. Renters resolve to 0 — they have no
listing allowance at all.

A number rather than a sentence: this is a database notification, so the
payload is data and the frontend owns the copy.

## `app/Notifications/VerifyEmailNotification.php`

**`VerifyEmailNotification`**

The email-address confirmation link sent at registration.

The link targets the **API** route directly rather than a page in the SPA, and
that endpoint redirects to the frontend once it has verified. The alternative —
linking to the SPA and having it rebuild the API call from its own query string
— requires the frontend to reproduce the signed URL byte for byte; any
difference in parameter order or trailing slash invalidates the signature. This
way the signature is checked against exactly the URL that was signed, and the
link works from any inbox on any device without the SPA holding a token.

Sent via `$user->notify()` directly rather than through
{@see NotificationDispatcher}: the dispatcher applies
the user's notification preferences, and nobody should be able to switch off the
message that lets them use their own account.

**`verificationUrl()`**

A temporary signed URL to the API verification route. The hash binds the
link to the address it was sent to, so a link issued before an address
change cannot verify the new one.

## `app/Notifications/VisitNoShowNotification.php`

**`VisitNoShowNotification`**

In-app notice to the party penalised for a no-show: their scheduled visit
aged past the confirmation window, so it was expired and their trust score
took a no-show hit. Dispatched from a listener on
{@see VisitNoShow}.

## `app/Notifications/AdminTwoFactorNotification.php`

Sent when the protection is turned on or reset, or when a recovery code is used. Email only, and it can't be switched off: it is how an admin learns that someone else did it.

## `app/Notifications/PlanEndingNotification.php`

The reminder before an agent's promotion, offer or subscription ends. Sent by email
only, and not listed in `notification_types`, for the same reason as
`ListingsUnpublishedNotification`: it can't be silenced. It holds plain values, not
models, so a late worker sends what was true when the reminder was decided.

The button opens the client app's choice page, `/agent/annonces/garder`. An agent who is
signed out signs in first, then lands there.

Once the agent has chosen as many listings as the free plan allows, the subject and the
button say so instead of asking again. The reminders still go out: they carry the date.

## `app/Notifications/PromotionStartedNotification.php`

**`withDelay()`**

A promotion starts at midnight. The email waits for the reminder time of that day in
Cameroon: at that moment the day in UTC is still the day before.

**`shouldSend()`**

Dropped if the promotion was stopped while the email was waiting.
