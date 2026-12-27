# Notes: bootstrap

## `bootstrap/app.php`

**`->withBroadcasting(__DIR__.'/../routes/channels.php', [`**

Clients authenticate with Sanctum tokens. Passing `channels:` to
`withRouting()` registers `/broadcasting/auth` for browser sessions only, so
every token client got a 403 and live chat never worked (#256).

The route now has the same protection as the other signed-in routes: a token,
an active account, the current agreements and the `api` rate limit. Under `api/v1` it is also covered
by `config/cors.php`, which only lists `api/*`.

Never pass `channels:` to `withRouting()` again: it would register the session
route a second time.

**`$exceptions->render(function (AccessDeniedHttpException $e, Request $request) {`**

Surface a policy's machine-readable code on the JSON body.

`Response::deny($message, $code)` already carries one and Laravel's
default rendering drops it — so a client receives an identical bare 403
whether the caller does not own the thing or merely needs to unpublish
it first. Those need different prompts, and only one of them is worth
showing a user a button for (#102).

⚠️ Hinted on AccessDeniedHttpException rather than AuthorizationException,
and that is not a style choice: `Handler::render()` runs
`prepareException()` *before* the render callbacks, converting the
authorization exception into Symfony's. A callback hinted on the
original type never matches, and fails silently — the response looks
exactly like a policy that forgot to set a code.

Codes are opt-in: a policy returning plain `false` carries none and
renders exactly as before, so nothing existing changes shape.
