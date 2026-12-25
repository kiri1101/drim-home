<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Http\Requests\Auth\TwoFactorConfirmRequest;
use App\Services\Auth\TwoFactorService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    #[Endpoint(title: 'Tell whether the second sign-in step is on, and done for this session (admin)')]
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'enabled' => $this->twoFactor->isOn($request->user()),
                'confirmed' => $request->user()->hasConfirmedTwoFactor(),
            ],
        ]);
    }

    #[Endpoint(title: 'Start turning on the second sign-in step (admin)')]
    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->twoFactor->begin($request->user())], Response::HTTP_CREATED);
    }

    #[Endpoint(title: 'Turn on the second sign-in step with a first code (admin)')]
    public function confirm(TwoFactorConfirmRequest $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'recovery_codes' => $this->twoFactor->confirm($request->user(), $this->sessionToken($request), $request->totpCode()),
            ],
        ]);
    }

    #[Endpoint(title: 'Complete a sign-in with a code or a recovery code (admin)')]
    public function challenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        $token = $this->sessionToken($request);

        $request->filled('recovery_code')
            ? $this->twoFactor->challengeWithRecoveryCode($request->user(), $token, $request->validated('recovery_code'))
            : $this->twoFactor->challenge($request->user(), $token, $request->totpCode());

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    private function sessionToken(Request $request): PersonalAccessToken
    {
        $token = $request->user()->currentAccessToken();

        abort_unless($token instanceof PersonalAccessToken, Response::HTTP_FORBIDDEN);

        return $token;
    }
}
