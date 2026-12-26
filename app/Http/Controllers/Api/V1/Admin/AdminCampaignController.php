<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCampaignRequest;
use App\Http\Resources\V1\CampaignResource;
use App\Models\PromotionalCampaign;
use App\Services\Admin\CampaignService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AdminCampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns) {}

    #[Endpoint(title: 'List every promotional campaign with its grant counts')]
    public function index(): JsonResponse
    {
        $campaigns = PromotionalCampaign::query()
            ->automaticOffers()
            ->with('plan')
            ->withCount('grants')
            ->orderBy('type')
            ->get();

        return response()->json([
            'data' => CampaignResource::collection($campaigns),
        ]);
    }

    #[Endpoint(title: 'Show a promotional campaign')]
    public function show(PromotionalCampaign $campaign): JsonResponse
    {
        $campaign->load('plan')->loadCount('grants');

        return response()->json([
            'data' => new CampaignResource($campaign),
        ]);
    }

    #[Endpoint(title: 'Update a promotional campaign')]
    public function update(UpdateCampaignRequest $request, PromotionalCampaign $campaign): JsonResponse
    {
        $campaign = $this->campaigns->update($campaign, $request->validated(), $request->user());
        $campaign->load('plan')->loadCount('grants');

        return response()->json([
            'data' => new CampaignResource($campaign),
            'message' => 'Campaign updated.',
        ]);
    }
}
