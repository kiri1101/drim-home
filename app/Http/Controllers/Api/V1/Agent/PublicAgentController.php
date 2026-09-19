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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The agent profile a renter reaches from a listing (#134).
 *
 * Public, and therefore built on PublicUserResource: contact is exchanged in
 * chat and never surfaced cross-user.
 */
class PublicAgentController extends Controller
{
    use ResolvesGeoFence;

    public function __construct(
        private ListingService $listingService,
        private CountryInferenceService $countryInference,
    ) {}

    /**
     * An agent's public profile: who they are, their trust score, and how many
     * listings they have live.
     */
    public function show(User $user): JsonResponse
    {
        $this->assertPubliclyVisible($user);

        $user->load(['roles', 'profile.country', 'trustScore'])
            ->loadCount(['marketActivities as live_listings_count' => fn ($query) => $query->where('status', MarketActivityStatus::ACTIVE->value)]);

        return response()->json([
            'data' => new PublicAgentResource($user),
        ]);
    }

    /**
     * That agent's live listings, geo-fenced exactly like browsing.
     */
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

    /**
     * 404 for anyone without a public profile — someone who is not an agent, or
     * an agent not cleared to publish (awaiting identity approval, or revoked).
     *
     * A 404 rather than a 403: a distinguishable refusal would turn this route
     * into a way to ask whether an account exists. It also keeps the profile in
     * step with the listings, which are already gone in both cases.
     */
    private function assertPubliclyVisible(User $user): void
    {
        if ($user->publishingStatus() !== PublishingStatus::ENABLED) {
            abort(404);
        }
    }
}
