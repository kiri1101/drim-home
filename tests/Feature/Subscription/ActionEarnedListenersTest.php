<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\VerificationStatus;
use App\Events\Grants\IdentityVerified;
use App\Events\Grants\ProfileCompleted;
use App\Events\Grants\ReviewSubmitted;
use App\Listeners\Grants\IssueGrantOnIdentityVerified;
use App\Listeners\Grants\IssueGrantOnProfileCompleted;
use App\Listeners\Grants\IssueGrantOnReviewSubmitted;
use App\Models\IdentityVerification;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Verification\VerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('wires every grant listener to its event', function () {
    Event::fake();

    Event::assertListening(IdentityVerified::class, IssueGrantOnIdentityVerified::class);
    Event::assertListening(ProfileCompleted::class, IssueGrantOnProfileCompleted::class);
    Event::assertListening(ReviewSubmitted::class, IssueGrantOnReviewSubmitted::class);
});

it('issues the identity-verified grant when the event fires', function () {
    $user = User::factory()->create();

    IdentityVerified::dispatch($user);

    $grants = UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::ACTION->value)
        ->with('plan')
        ->get();

    // Only the agent campaign is live since #130: renter trials unlock nothing.
    expect($grants->pluck('plan.slug')->all())->toBe(['agent-pro']);
});

it('is idempotent: re-firing IdentityVerified does not duplicate', function () {
    $user = User::factory()->create();

    IdentityVerified::dispatch($user);
    IdentityVerified::dispatch($user);

    $grants = UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::ACTION->value)
        ->count();

    expect($grants)->toBe(1);
});

it('does not grant reviews_count_5 until the submitter reaches 5 reviews', function () {
    $user = User::factory()->create();

    ReviewSubmitted::dispatch($user, 4);

    expect(UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::ACTION->value)
        ->count())->toBe(0);
});

it('grants reviews_count_5 once the submitter crosses 5 reviews', function () {
    $user = User::factory()->create();

    PromotionalCampaign::factory()
        ->actionEarned('reviews_count_5')
        ->create(['slug' => 'reviews-bonus', 'is_active' => true]);

    ReviewSubmitted::dispatch($user, 5);

    expect(UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::ACTION->value)
        ->count())->toBe(1);
});

it('dispatches IdentityVerified after VerificationService::approve', function () {
    Event::fake([IdentityVerified::class]);

    $admin = User::factory()->withRole('admin')->create();
    $user = User::factory()->create();

    $verification = IdentityVerification::factory()->create([
        'user_id' => $user->id,
        'status' => VerificationStatus::PENDING,
    ]);

    app(VerificationService::class)->approve($verification, $admin);

    Event::assertDispatched(IdentityVerified::class, fn (IdentityVerified $event) => $event->user->id === $user->id);
});
