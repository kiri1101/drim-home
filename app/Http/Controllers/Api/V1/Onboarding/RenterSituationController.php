<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\StoreRenterSituationRequest;
use App\Http\Requests\Onboarding\UpdateRenterSituationRequest;
use App\Http\Resources\V1\RenterSituationResource;
use App\Services\Onboarding\OnboardingService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RenterSituationController extends Controller
{
    public function __construct(
        private OnboardingService $onboardingService,
    ) {}

    #[Endpoint(title: 'Get the authenticated user\'s renter situation')]
    public function show(Request $request): JsonResponse
    {
        $situation = $request->user()->renterSituation;

        if (! $situation) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => new RenterSituationResource($situation),
        ]);
    }

    #[Endpoint(title: 'Create or update the authenticated user\'s renter situation')]
    public function store(StoreRenterSituationRequest $request): JsonResponse
    {
        $situation = $this->onboardingService->storeRenterSituation(
            $request->user(),
            $request->validated(),
        );

        $isNew = $situation->wasRecentlyCreated;

        return response()->json([
            'data' => new RenterSituationResource($situation),
        ], $isNew ? 201 : 200);
    }

    #[Endpoint(title: 'Update the authenticated user\'s renter situation')]
    public function update(UpdateRenterSituationRequest $request): JsonResponse
    {
        $situation = $request->user()->renterSituation;

        if (! $situation) {
            return response()->json(['message' => 'No renter situation found. Use POST to create one.'], 404);
        }

        $situation = $this->onboardingService->updateRenterSituation(
            $situation,
            $request->validated(),
        );

        return response()->json([
            'data' => new RenterSituationResource($situation),
        ]);
    }

    #[Endpoint(title: 'Mark the renter situation as completed')]
    public function complete(Request $request): JsonResponse
    {
        $situation = $request->user()->renterSituation;

        if (! $situation) {
            return response()->json(['message' => 'No renter situation found.'], 404);
        }

        $situation = $this->onboardingService->completeRenterSituation($situation);

        return response()->json([
            'data' => new RenterSituationResource($situation),
        ]);
    }
}
