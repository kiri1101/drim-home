<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Policies\MarketActivityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the capability that reaches renters: putting a listing in front of them.
 *
 * The `agent` role is a UX label granted at signup, so it does **not** imply the
 * account was ever vetted. That is the invariant to hold on to: any future agent
 * capability that touches renters must check this, not just `role:agent`. Audit
 * #25 [SEC-13] happened because a route group looked sufficient and was not — so
 * this gate is applied at the route table, where it is visible, as well as in
 * {@see MarketActivityPolicy::publish()}.
 */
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
