<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\StoreAvatarRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\ProfileResource;
use App\Services\Listing\MediaService;
use App\Services\Profile\ProfileService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService,
        private MediaService $mediaService,
    ) {}

    #[Endpoint(title: 'Show the authenticated user\'s own profile')]
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->profile->load(['country', 'avatarMedia']);

        return response()->json([
            'data' => new ProfileResource($profile),
        ]);
    }

    #[Endpoint(title: 'Update the authenticated user\'s own profile')]
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->update($request->user(), $request->validated());

        return response()->json([
            'data' => new ProfileResource($profile->load(['country', 'avatarMedia'])),
        ]);
    }

    #[Endpoint(title: 'Upload or replace the avatar')]
    public function storeAvatar(StoreAvatarRequest $request): JsonResponse
    {
        $user = $request->user();

        $this->mediaService->replaceAvatar($user->profile, $request->file('avatar'));

        $this->profileService->markCompletionIfReached($user, $user->profile->refresh());

        return response()->json([
            'data' => new ProfileResource($user->profile->load(['country', 'avatarMedia'])),
        ]);
    }

    #[Endpoint(title: 'Remove the avatar')]
    public function destroyAvatar(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->mediaService->removeAvatar($user->profile);

        return response()->json([
            'data' => new ProfileResource($user->profile->refresh()->load(['country', 'avatarMedia'])),
        ]);
    }
}
