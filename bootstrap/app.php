<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAgentApproved;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureIdVerified;
use App\Http\Middleware\EnsureRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'verified.id' => EnsureIdVerified::class,
            'verified.email' => EnsureEmailVerified::class,
            'agent.approved' => EnsureAgentApproved::class,
            'active' => EnsureActiveAccount::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * Surface a policy's machine-readable code on the JSON body.
         *
         * `Response::deny($message, $code)` already carries one and Laravel's
         * default rendering drops it — so a client receives an identical bare 403
         * whether the caller does not own the thing or merely needs to unpublish
         * it first. Those need different prompts, and only one of them is worth
         * showing a user a button for (#102).
         *
         * ⚠️ Hinted on AccessDeniedHttpException rather than AuthorizationException,
         * and that is not a style choice: `Handler::render()` runs
         * `prepareException()` *before* the render callbacks, converting the
         * authorization exception into Symfony's. A callback hinted on the
         * original type never matches, and fails silently — the response looks
         * exactly like a policy that forgot to set a code.
         *
         * Codes are opt-in: a policy returning plain `false` carries none and
         * renders exactly as before, so nothing existing changes shape.
         */
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            $original = $e->getPrevious();
            $code = $original instanceof AuthorizationException
                ? $original->response()?->code()
                : null;

            if ($code === null || ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $code,
            ], 403);
        });
    })->create();
