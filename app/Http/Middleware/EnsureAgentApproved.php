<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgentApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->profile?->publishing_enabled_at === null) {
            return response()->json([
                'message' => 'Your agent account is awaiting approval. You can prepare listings, but not publish them yet.',
                'code' => 'AGENT_NOT_APPROVED',
            ], 403);
        }

        return $next($request);
    }
}
