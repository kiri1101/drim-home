<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAgentApproved;
use App\Http\Middleware\EnsureAgreements;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureIdVerified;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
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
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', 'auth:sanctum', 'active', 'agreements', 'throttle:api'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'verified.id' => EnsureIdVerified::class,
            'verified.email' => EnsureEmailVerified::class,
            'agent.approved' => EnsureAgentApproved::class,
            'active' => EnsureActiveAccount::class,
            'agreements' => EnsureAgreements::class,
            'two-factor' => EnsureTwoFactorConfirmed::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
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
