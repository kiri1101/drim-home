# Notes: app/exceptions

## `app/Exceptions/Admin/AdminGuardException.php`

**`AdminGuardException`**

Thrown when an admin action violates a safety guard — suspending oneself,
self-demotion, or removing the last administrator. Renders as a 422 with a
machine-readable code so the admin UI can show the precise reason.

## `app/Exceptions/Auth/EmailAlreadyExistsException.php`

**`EmailAlreadyExistsException`**

Thrown when an OAuth callback returns an email that already belongs to a
local account that has not yet linked the provider. Policy B (anti-takeover):
we refuse to auto-link and require the user to log in with their password
first, then explicitly link the social account from settings.

## `app/Exceptions/Auth/InvalidOAuthStateException.php`

**`InvalidOAuthStateException`**

Thrown when an OAuth callback presents a state token that fails integrity
validation — malformed, signature mismatch, expired, or already consumed.
Every one of these signals an untrusted or replayed callback, so it renders
as a 403 rather than leaking the specific failure as a server error.

## `app/Exceptions/BusinessRuleException.php`

**`BusinessRuleException`**

Thrown when a request targets a resource the caller is allowed to touch, but
the action is invalid given the resource's current state or a domain rule —
e.g. confirming a cancelled visit, reviewing an incomplete visit, or
resubmitting a verification that is already approved.

Renders as a 422 with a machine-readable code so the frontend can map the
failure to a precise message. Distinct from a 403 (authorization) and from
a 404 (resource not found): the resource exists and is the caller's to act
on, the action itself is just not permitted right now.

**`__construct()`**

- `$meta`: facts the client needs to act on the refusal (e.g. how many photos are missing); rendered as `meta` only when non-empty

## `app/Exceptions/Media/UnprocessableImageException.php`

**`UnprocessableImageException`**

The upload cannot be turned into derivatives.

Thrown for files that are structurally unusable — not decodable as an image,
or so large that decoding would exhaust the worker. Distinct from a quality
rejection (too small, too blurry), which is a publish-time judgement about a
perfectly valid image and belongs on a different path.

## `app/Exceptions/Payment/MissingProfileCountryException.php`

**`MissingProfileCountryException`**

Thrown when a user attempts to start a payment flow before their profile
has a `country_id` set. Country drives gateway resolution; without it we
cannot pick which gateway to call.

## `app/Exceptions/Payment/NoGatewayConfiguredException.php`

**`NoGatewayConfiguredException`**

Thrown when no active payment gateway is configured for the
(country, currency) tuple a caller is trying to transact in.

Active triples are seeded into `country_currency_gateway`. A miss
here is either a misconfigured environment, an inactive currency,
or a country we have not yet enabled.

## `app/Exceptions/Payment/PaymentInitializationException.php`

**`PaymentInitializationException`**

Thrown when the upstream gateway rejects an initialization request.
The original payload from the gateway is preserved for debugging in
`payment_transactions.gateway_response`; the user sees a generic message.
