<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Review;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TrustScoreResource;
use App\Models\User;
use App\Services\Review\TrustScoreService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class TrustScoreController extends Controller
{
    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    #[Endpoint(title: 'Get the trust score for a user')]
    public function show(User $user): JsonResponse
    {
        $trustScore = $this->trustScoreService->getScore($user);

        return response()->json([
            'data' => new TrustScoreResource($trustScore->load('user')),
        ]);
    }
}
