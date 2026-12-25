<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

class MarketActivityPolicy
{
    use FreezesPublishedContent;

    public function view(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    public function update(User $user, MarketActivity $listing): Response|bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return $listing->status === MarketActivityStatus::ACTIVE
            ? $this->deniedBecausePublished('listing')
            : true;
    }

    public function publish(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id
            && $user->profile?->publishing_enabled_at !== null;
    }

    public function archive(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    public function conclude(User $user, MarketActivity $listing): bool
    {
        return $user->id === $listing->user_id;
    }

    public function delete(User $user, MarketActivity $listing): Response|bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return $listing->status === MarketActivityStatus::ACTIVE
            ? $this->deniedBecausePublished('listing')
            : true;
    }
}
