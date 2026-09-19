<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\StoreAvatarRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\ProfileResource;
use App\Services\Listing\MediaService;
use App\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService,
        private MediaService $mediaService,
    ) {}

    /**
     * Show the authenticated user's own profile.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->profile->load(['country', 'avatarMedia']);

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
            'data' => new ProfileResource($profile->load(['country', 'avatarMedia'])),
        ]);
    }

    /**
     * Upload (or replace) the avatar (#135). An uploaded image rather than a
     * URL: an externally hosted avatar is fetched by every profile viewer's
     * browser, which makes it a tracking pixel and lets the image change after
     * it was moderated.
     */
    public function storeAvatar(StoreAvatarRequest $request): JsonResponse
    {
        $user = $request->user();

        $this->mediaService->replaceAvatar($user->profile, $request->file('avatar'));

        // Completion is judged here too: the avatar is often the last piece.
        $this->profileService->markCompletionIfReached($user, $user->profile->refresh());

        return response()->json([
            'data' => new ProfileResource($user->profile->load(['country', 'avatarMedia'])),
        ]);
    }

    /**
     * Remove the avatar. Does not un-complete the profile: the grant completion
     * earned is not clawed back either.
     */
    public function destroyAvatar(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->mediaService->removeAvatar($user->profile);

        return response()->json([
            'data' => new ProfileResource($user->profile->refresh()->load(['country', 'avatarMedia'])),
        ]);
    }
}
