<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\StoreSearchPreferenceRequest;
use App\Http\Requests\Onboarding\UpdateSearchPreferenceRequest;
use App\Http\Resources\V1\SearchPreferenceResource;
use App\Models\SearchPreference;
use App\Services\Onboarding\OnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchPreferenceController extends Controller
{
    public function __construct(
        private OnboardingService $onboardingService,
    ) {}

    /**
     * List the authenticated user's search preferences.
     */
    public function index(Request $request): JsonResponse
    {
        $preferences = $request->user()
            ->searchPreferences()
            ->with(['propertyType', 'location'])
            ->latest()
            ->get();

        return response()->json([
            'data' => SearchPreferenceResource::collection($preferences),
        ]);
    }

    /**
     * Create a new search preference.
     */
    public function store(StoreSearchPreferenceRequest $request): JsonResponse
    {
        $preference = $this->onboardingService->storeSearchPreference(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'data' => new SearchPreferenceResource($preference->load(['propertyType', 'location'])),
        ], 201);
    }

    /**
     * Show a specific search preference.
     */
    public function show(Request $request, SearchPreference $searchPreference): JsonResponse
    {
        if ($searchPreference->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => new SearchPreferenceResource($searchPreference->load(['propertyType', 'location'])),
        ]);
    }

    /**
     * Update a search preference.
     */
    public function update(UpdateSearchPreferenceRequest $request, SearchPreference $searchPreference): JsonResponse
    {
        if ($searchPreference->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $preference = $this->onboardingService->updateSearchPreference(
            $searchPreference,
            $request->validated(),
        );

        return response()->json([
            'data' => new SearchPreferenceResource($preference->load(['propertyType', 'location'])),
        ]);
    }

    /**
     * Delete a search preference.
     */
    public function destroy(Request $request, SearchPreference $searchPreference): JsonResponse
    {
        if ($searchPreference->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->onboardingService->deleteSearchPreference($searchPreference);

        return response()->json(null, 204);
    }
}
