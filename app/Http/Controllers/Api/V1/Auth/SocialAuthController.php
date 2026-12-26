<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SocialCallbackRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\SocialAuthService;
use App\Services\Auth\TrustedDevice;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class SocialAuthController extends Controller
{
    public function __construct(
        private SocialAuthService $socialAuthService,
    ) {}

    #[Endpoint(title: 'Get the sign-in URL of a social provider')]
    public function redirect(SocialProvider $provider): JsonResponse
    {
        $payload = $this->socialAuthService->generateRedirectUrl($provider);

        return response()->json($payload);
    }

    #[Endpoint(title: 'Exchange a social sign-in code for a token')]
    public function callback(SocialProvider $provider, SocialCallbackRequest $request): JsonResponse
    {
        $result = $this->socialAuthService->handleProviderCallback(
            $provider,
            $request->validated('code'),
            $request->validated('state'),
            $request->validated('device_name'),
            $request->userAgent(),
            TrustedDevice::idFrom($request),
            $request->validated('agreements') ?? [],
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'is_new' => $result['is_new'],
        ], $result['is_new'] ? 201 : 200);
    }
}
