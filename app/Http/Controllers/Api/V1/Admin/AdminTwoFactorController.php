<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminTwoFactorController extends Controller
{
    #[Endpoint(title: 'Reset another admin\'s second sign-in step and sign them out (superadmin)')]
    public function reset(Request $request, User $user, TwoFactorService $twoFactor): JsonResponse
    {
        if ($user->is($request->user())) {
            throw new BusinessRuleException('Your own account can only be reset on the server.', 'TWO_FACTOR_RESET_ON_SERVER');
        }

        $twoFactor->reset($user, $request->user());

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
