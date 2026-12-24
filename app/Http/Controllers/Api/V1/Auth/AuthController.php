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
use App\Services\Auth\TrustedDevice;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private AuthService $authService,
    ) {}

    #[Endpoint(title: 'Register a new user account')]
    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register(
            $request->validated(),
            $request->userAgent(),
            $request->ip(),
            deviceId: TrustedDevice::idFrom($request),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'requires_country_confirmation' => $result['requires_country_confirmation'],
        ], 201);
    }

    #[Endpoint(title: 'Register an agent account')]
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
            TrustedDevice::idFrom($request),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'requires_country_confirmation' => $result['requires_country_confirmation'],
        ], 201);
    }

    #[Endpoint(title: 'Sign in')]
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name'),
            $request->userAgent(),
            TrustedDevice::idFrom($request),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
        ]);
    }

    #[Endpoint(title: 'Revoke the current authentication token')]
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json(null, 204);
    }

    #[Endpoint(title: 'Return the currently authenticated user')]
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles', 'profile.country']);

        return response()->json([
            'data' => new UserResource($user),
        ]);
    }
}
