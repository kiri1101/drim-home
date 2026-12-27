<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Agreement\AgreementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgreements
{
    public const string ONCE_VERIFIED = 'once-verified';

    public function __construct(private AgreementService $agreements) {}

    public function handle(Request $request, Closure $next, ?string $when = null): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($when === self::ONCE_VERIFIED && ! $user->hasVerifiedEmail()) {
            return $next($request);
        }

        $needed = $this->agreements->neededFrom($user);

        if ($needed === []) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Agree to the current texts first.',
            'code' => 'AGREEMENTS_REQUIRED',
            'meta' => ['documents' => $needed],
        ], 403);
    }
}
