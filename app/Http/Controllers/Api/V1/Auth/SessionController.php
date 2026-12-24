<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SessionResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class SessionController extends Controller
{
    #[Endpoint(title: 'List the user\'s active sessions')]
    public function index(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()->orderByDesc('last_used_at')->get();

        return response()->json([
            'data' => SessionResource::collection($tokens),
        ]);
    }

    #[Endpoint(title: 'Revoke a specific session by its token id')]
    public function destroy(Request $request, int $id): JsonResponse
    {
        $token = $request->user()->tokens()->find($id);

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(['message' => 'Session not found.'], Response::HTTP_NOT_FOUND);
        }

        $token->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Endpoint(title: 'Revoke every session for the authenticated user, including the current one')]
    public function logoutEverywhere(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
