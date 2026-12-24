# Notes: bootstrap

## `bootstrap/app.php`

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
