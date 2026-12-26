<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\Agreement\AgreementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgreements
{
    public function __construct(private AgreementService $agreements) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $needed = $this->agreements->neededFrom($user);

        if ($needed === [] || $user->hasRole(UserRole::Admin->value)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Agree to the current texts first.',
            'code' => 'AGREEMENTS_REQUIRED',
            'meta' => ['documents' => $needed],
        ], 403);
    }
}
