<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\ProfileResource;
use App\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService,
    ) {}

    /**
     * Show the authenticated user's own profile.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->profile->load('country');

        return response()->json([
            'data' => new ProfileResource($profile),
        ]);
    }

    /**
     * Update the authenticated user's own profile (partial). Completing the
     * profile for the first time dispatches ProfileCompleted via the service.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->update($request->user(), $request->validated());

        return response()->json([
            'data' => new ProfileResource($profile->load('country')),
        ]);
    }
}
