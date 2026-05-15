<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->isIdentityVerified()) {
            return response()->json([
                'message' => 'Identity verification required.',
                'code' => 'IDENTITY_VERIFICATION_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}
