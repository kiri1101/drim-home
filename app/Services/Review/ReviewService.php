<?php

declare(strict_types=1);

namespace App\Services\Review;

use App\Enums\VisitStatus;
use App\Events\Grants\ReviewSubmitted;
use App\Exceptions\BusinessRuleException;
use App\Models\Review;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    public function __construct(
        private TrustScoreService $trustScoreService,
    ) {}

    /**
     * Submit a review for a completed visit.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(User $renter, array $data): Review
    {
        $visit = Visit::where('uuid', $data['visit_id'])->firstOrFail();

        if ($visit->status !== VisitStatus::COMPLETED) {
            throw new BusinessRuleException('You can only review completed visits.', 'VISIT_NOT_COMPLETED');
        }

        if ($visit->renter_id !== $renter->id) {
            throw new AuthorizationException('You can only review visits you participated in as a renter.');
        }

        if (! $renter->isIdentityVerified()) {
            throw new AuthorizationException('Identity verification is required to leave reviews.');
        }

        if (Review::where('visit_id', $visit->id)->exists()) {
            throw new BusinessRuleException('A review has already been submitted for this visit.', 'REVIEW_ALREADY_SUBMITTED');
        }

        $overallRating = round(
            ($data['listing_accuracy'] + $data['professionalism'] + $data['hidden_fees']) / 3,
            2,
        );

        /*
         * The exists() check above reads before this insert writes, so a double
         * submit passes it twice. `reviews.visit_id` is unique, and the second
         * insert gets the answer the check would have given rather than a 500
         * (#237). Its own transaction, so a caller's survives the violation.
         */
        try {
            $review = DB::transaction(fn (): Review => Review::create([
                'visit_id' => $visit->id,
                'reviewer_id' => $renter->id,
                'agent_id' => $visit->agent_id,
                'listing_accuracy' => $data['listing_accuracy'],
                'professionalism' => $data['professionalism'],
                'hidden_fees' => $data['hidden_fees'],
                'overall_rating' => $overallRating,
                'comment' => $data['comment'] ?? null,
            ]));
        } catch (UniqueConstraintViolationException $violation) {
            if (! str_contains($violation->getMessage(), 'reviews_visit_id_unique')) {
                throw $violation;
            }

            throw new BusinessRuleException('A review has already been submitted for this visit.', 'REVIEW_ALREADY_SUBMITTED');
        }

        $this->trustScoreService->recompute($visit->agent_id);

        $reviewCount = Review::query()->where('reviewer_id', $renter->id)->count();
        ReviewSubmitted::dispatch($renter, $reviewCount);

        return $review->load(['visit', 'reviewer', 'agent']);
    }

    /**
     * Get visible reviews for an agent.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getAgentReviews(User $agent, array $filters = []): LengthAwarePaginator
    {
        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return Review::where('agent_id', $agent->id)
            ->visible()
            ->with(['reviewer', 'visit'])
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Get a single review with relationships.
     */
    public function show(Review $review): Review
    {
        return $review->load(['visit', 'reviewer', 'agent']);
    }

    /**
     * List all reviews for admin (including hidden).
     *
     * @param  array<string, mixed>  $filters
     */
    public function adminIndex(array $filters = []): LengthAwarePaginator
    {
        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        $query = Review::with(['reviewer', 'agent', 'visit']);

        if (isset($filters['agent_id'])) {
            $agent = User::where('uuid', $filters['agent_id'])->first();
            if ($agent) {
                $query->where('agent_id', $agent->id);
            }
        }

        if (isset($filters['is_visible'])) {
            $query->where('is_visible', filter_var($filters['is_visible'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->latest()->paginate($perPage);
    }

    /**
     * Toggle a review's visibility (admin action).
     */
    public function toggleVisibility(Review $review): Review
    {
        $review->update([
            'is_visible' => ! $review->is_visible,
        ]);

        $this->trustScoreService->recompute($review->agent_id);

        return $review->refresh()->load(['reviewer', 'agent', 'visit']);
    }
}
