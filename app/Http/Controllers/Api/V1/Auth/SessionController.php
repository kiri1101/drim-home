<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manages active Sanctum sessions (personal_access_tokens) for the authenticated user.
 */
class SessionController extends Controller
{
    /**
     * List the user's active sessions.
     */
    public function index(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()->orderByDesc('last_used_at')->get();

        return response()->json([
            'data' => SessionResource::collection($tokens),
        ]);
    }

    /**
     * Revoke a specific session by its token id. Revoking the current token is
     * permitted — it is equivalent to logging out from this device.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $token = $request->user()->tokens()->find($id);

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(['message' => 'Session not found.'], Response::HTTP_NOT_FOUND);
        }

        $token->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Revoke every session for the authenticated user, including the current one.
     */
    public function logoutEverywhere(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
