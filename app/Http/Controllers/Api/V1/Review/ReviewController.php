<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Review;

use App\Http\Controllers\Controller;
use App\Http\Requests\Review\AdminListReviewsRequest;
use App\Http\Requests\Review\ListAgentReviewsRequest;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\V1\ReviewResource;
use App\Models\Review;
use App\Models\User;
use App\Services\Review\ReviewService;
use Illuminate\Http\JsonResponse;

class ReviewController extends Controller
{
    public function __construct(
        private ReviewService $reviewService,
    ) {}

    /**
     * Submit a review for a completed visit.
     */
    public function store(StoreReviewRequest $request): JsonResponse
    {
        $review = $this->reviewService->submit(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'data' => new ReviewResource($review),
            'message' => 'Review submitted successfully.',
        ], 201);
    }

    /**
     * Show a single review.
     */
    public function show(Review $review): JsonResponse
    {
        $user = request()->user();

        $canView = $review->is_visible
            || $review->reviewer_id === $user->id
            || $review->agent_id === $user->id
            || $user->hasRole('admin');

        if (! $canView) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $review = $this->reviewService->show($review);

        return response()->json([
            'data' => new ReviewResource($review),
        ]);
    }

    /**
     * List visible reviews for an agent (public).
     */
    public function agentReviews(User $user, ListAgentReviewsRequest $request): JsonResponse
    {
        $reviews = $this->reviewService->getAgentReviews($user, $request->validated());

        return response()->json(
            ReviewResource::collection($reviews)->response()->getData(true),
        );
    }

    /**
     * List all reviews (admin).
     */
    public function adminIndex(AdminListReviewsRequest $request): JsonResponse
    {
        $reviews = $this->reviewService->adminIndex($request->validated());

        return response()->json(
            ReviewResource::collection($reviews)->response()->getData(true),
        );
    }

    /**
     * Toggle review visibility (admin).
     */
    public function toggleVisibility(Review $review): JsonResponse
    {
        $review = $this->reviewService->toggleVisibility($review);

        return response()->json([
            'data' => new ReviewResource($review),
            'message' => $review->is_visible ? 'Review is now visible.' : 'Review is now hidden.',
        ]);
    }
}
