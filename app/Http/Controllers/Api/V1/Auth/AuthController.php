<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterAgentRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles standard email/password authentication endpoints.
 */
class AuthController extends Controller
{
    public function __construct(
        private AuthService $authService,
    ) {}

    /**
     * Register a new user account.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register(
            $request->validated(),
            $request->userAgent(),
            $request->ip(),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'requires_country_confirmation' => $result['requires_country_confirmation'],
        ], 201);
    }

    /**
     * Register an agent account.
     *
     * Its own route rather than a flag on `register`, so the two funnels can
     * diverge as agent-specific requirements land, and so the role is decided by
     * the endpoint rather than by the payload (audit #25 [SEC-13]).
     *
     * The account is created with the agent role immediately — the agent gets a
     * dashboard and can prepare listings straight away — but with
     * `publishing_enabled_at` null, so nothing reaches a renter until an admin
     * approves their identity.
     */
    public function registerAgent(RegisterAgentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->authService->register(
            $validated,
            $request->userAgent(),
            $request->ip(),
            UserRole::Agent,
            [
                'agency_name' => $validated['agency_name'],
                'zone_coverage' => $validated['zone_coverage'] ?? [],
                'zone_proposals' => $validated['zone_proposals'] ?? [],
            ],
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'requires_country_confirmation' => $result['requires_country_confirmation'],
        ], 201);
    }

    /**
     * Authenticate an existing user.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name'),
            $request->userAgent(),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
        ]);
    }

    /**
     * Revoke the current authentication token.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json(null, 204);
    }

    /**
     * Return the currently authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles', 'profile.country']);

        return response()->json([
            'data' => new UserResource($user),
        ]);
    }
}
