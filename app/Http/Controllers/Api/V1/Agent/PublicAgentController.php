<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Agent;

use App\Enums\MarketActivityStatus;
use App\Enums\PublishingStatus;
use App\Http\Controllers\Concerns\ResolvesGeoFence;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MarketActivityResource;
use App\Http\Resources\V1\PublicAgentResource;
use App\Models\User;
use App\Services\Country\CountryInferenceService;
use App\Services\Listing\ListingService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicAgentController extends Controller
{
    use ResolvesGeoFence;

    public function __construct(
        private ListingService $listingService,
        private CountryInferenceService $countryInference,
    ) {}

    #[Endpoint(title: 'Show an agent\'s public profile')]
    public function show(User $user): JsonResponse
    {
        $this->assertPubliclyVisible($user);

        $user->load(['roles', 'profile.country', 'trustScore'])
            ->loadCount(['marketActivities as live_listings_count' => fn ($query) => $query->where('status', MarketActivityStatus::ACTIVE->value)]);

        return response()->json([
            'data' => new PublicAgentResource($user),
        ]);
    }

    #[Endpoint(title: 'List an agent\'s live listings')]
    public function listings(Request $request, User $user): JsonResponse
    {
        $this->assertPubliclyVisible($user);

        $listings = $this->listingService->forAgent(
            $user,
            $this->resolveGeoFenceCountryId($request, $this->countryInference),
            $request->integer('per_page', 15),
        );

        return response()->json(
            MarketActivityResource::collection($listings)->response()->getData(true),
        );
    }

    private function assertPubliclyVisible(User $user): void
    {
        if ($user->publishingStatus() !== PublishingStatus::ENABLED) {
            abort(404);
        }
    }
}
