<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SocialCallbackRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\JsonResponse;

/**
 * Handles OAuth social authentication (Google, Facebook, Apple).
 *
 * Flow:
 *   1. Nuxt → GET  /api/v1/auth/social/{provider}/redirect → JSON {url, state}
 *   2. Browser navigates to {url}, user authenticates with provider
 *   3. Provider redirects browser back to Nuxt callback page with {code, state}
 *   4. Nuxt → POST /api/v1/auth/social/{provider}/callback {code, state, device_name?}
 *   5. Laravel validates state, completes PKCE token exchange, returns Sanctum token
 */
class SocialAuthController extends Controller
{
    public function __construct(
        private SocialAuthService $socialAuthService,
    ) {}

    /**
     * Issue a signed redirect URL the SPA can navigate to.
     */
    public function redirect(SocialProvider $provider): JsonResponse
    {
        $payload = $this->socialAuthService->generateRedirectUrl($provider);

        return response()->json($payload);
    }

    /**
     * Exchange the authorization code for a local Sanctum token.
     */
    public function callback(SocialProvider $provider, SocialCallbackRequest $request): JsonResponse
    {
        $result = $this->socialAuthService->handleProviderCallback(
            $provider,
            $request->validated('code'),
            $request->validated('state'),
            $request->validated('device_name'),
            $request->userAgent(),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'is_new' => $result['is_new'],
        ], $result['is_new'] ? 201 : 200);
    }
}
