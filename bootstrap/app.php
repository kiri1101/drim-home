<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAgentApproved;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureIdVerified;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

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
        //
    })->create();
