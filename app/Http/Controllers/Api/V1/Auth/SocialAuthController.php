<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles OAuth social authentication (Google, Facebook, Apple).
 */
class SocialAuthController extends Controller
{
    public function __construct(
        private SocialAuthService $socialAuthService,
    ) {}

    /**
     * Return the OAuth redirect URL for the given provider.
     */
    public function redirect(string $provider): JsonResponse
    {
        $url = $this->socialAuthService->getRedirectUrl($provider);

        return response()->json([
            'url' => $url,
        ]);
    }

    /**
     * Handle the OAuth provider callback and authenticate the user.
     */
    public function callback(string $provider, Request $request): JsonResponse
    {
        $result = $this->socialAuthService->handleProviderCallback($provider);

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'is_new' => $result['is_new'],
        ], $result['is_new'] ? 201 : 200);
    }
}
