<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorConfirmed
{
    public function __construct(private TwoFactorService $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->hasConfirmedTwoFactor()) {
            return $next($request);
        }

        return response()->json($this->twoFactor->isOn($user)
            ? ['message' => 'Enter the code from your authenticator app.', 'code' => 'TWO_FACTOR_REQUIRED']
            : ['message' => 'Turn on the second sign-in step first.', 'code' => 'TWO_FACTOR_SETUP_REQUIRED'], 403);
    }
}
