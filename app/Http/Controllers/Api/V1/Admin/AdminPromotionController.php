<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangePromotionLastDayRequest;
use App\Http\Requests\Admin\PreviewPromotionRequest;
use App\Http\Requests\Admin\PromotionRequest;
use App\Http\Resources\V1\PromotionResource;
use App\Models\PromotionalCampaign;
use App\Services\Listing\ListingQuotaService;
use App\Services\Subscription\PromotionForecast;
use App\Services\Subscription\PromotionGroup;
use App\Services\Subscription\PromotionService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminPromotionController extends Controller
{
    public function __construct(
        private PromotionService $promotions,
        private PromotionForecast $forecast,
        private PromotionGroup $group,
        private ListingQuotaService $quota,
    ) {}

    #[Endpoint(title: 'List the promotions, latest first day first')]
    public function index(): JsonResponse
    {
        $promotions = PromotionalCampaign::query()
            ->promotions()
            ->with(['plan', 'creator'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json(PromotionResource::collection($promotions)->response()->getData(true));
    }

    #[Endpoint(title: 'Count the agents concerned and give the dates, without creating anything')]
    public function preview(PreviewPromotionRequest $request): JsonResponse
    {
        $input = $request->validated();

        return response()->json(['data' => [
            'agents' => $this->group->agents($this->group->fromInput($input))->count(),
            'all_agents' => $this->group->agents()->count(),
            'schedule' => isset($input['last_day'])
                ? $this->forecast->schedule($this->group->startOf($input['first_day']), $this->group->endOf($input['last_day']))
                : null,
            'free_listings' => $this->quota->freeLimit(),
        ]]);
    }

    #[Endpoint(title: 'Create a promotion')]
    public function store(PromotionRequest $request): JsonResponse
    {
        return $this->show($this->promotions->create($request->validated(), $request->user()))
            ->setStatusCode(Response::HTTP_CREATED);
    }

    #[Endpoint(title: 'Show a promotion with the listings that will come down')]
    public function show(PromotionalCampaign $promotion): JsonResponse
    {
        return response()->json(['data' => [
            ...(new PromotionResource($promotion->load(['plan', 'creator'])))->resolve(),
            'impact' => $this->forecast->impact($promotion),
            'if_stopped_now' => $this->forecast->ifStoppedNow($promotion),
            'free_listings' => $this->quota->freeLimit(),
        ]]);
    }

    #[Endpoint(title: 'Change a promotion before its first day')]
    public function update(PromotionRequest $request, PromotionalCampaign $promotion): JsonResponse
    {
        return $this->show($this->promotions->update($promotion, $request->validated(), $request->user()));
    }

    #[Endpoint(title: 'Change the last day of a running promotion')]
    public function changeLastDay(ChangePromotionLastDayRequest $request, PromotionalCampaign $promotion): JsonResponse
    {
        return $this->show($this->promotions->changeLastDay($promotion, $request->validated('last_day'), $request->user()));
    }

    #[Endpoint(title: 'Stop a running promotion')]
    public function stop(Request $request, PromotionalCampaign $promotion): JsonResponse
    {
        return $this->show($this->promotions->stop($promotion, $request->user()));
    }

    #[Endpoint(title: 'Delete a promotion before its first day')]
    public function destroy(Request $request, PromotionalCampaign $promotion): Response
    {
        $this->promotions->delete($promotion, $request->user());

        return response()->noContent();
    }
}
