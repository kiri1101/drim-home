<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\VerificationStatus;
use App\Enums\VisitStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Conversation;
use App\Models\IdentityVerification;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\Property;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\Visit;
use App\Services\Listing\MediaService;
use App\Services\Verification\VerificationService;
use App\Services\Visit\VisitService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Wave 1 of the 2026-07 audit remediation — the check-then-act concurrency
 * fixes. The behavioural idempotency of grants/booking/reports is already
 * covered by their own suites; these tests cover the net-new guarantees:
 *   - the TOCTOU / post-lock re-checks in application code, and
 *   - the partial unique indexes that back the guards at the database level.
 */

// ── #13 (QUAL-5) confirm() post-lock status re-check ──────────────

it('rejects confirm() when the visit was disputed after the model was loaded', function () {
    $renter = User::factory()->create();
    $agent = User::factory()->create();

    // Renter has already confirmed; an agent confirm would normally complete it.
    $visit = Visit::factory()->renterConfirmed()->create([
        'renter_id' => $renter->id,
        'agent_id' => $agent->id,
    ]);

    // Simulate a concurrent dispute() landing after $visit was loaded: the DB row
    // is now DISPUTED, but the in-memory model still reads SCHEDULED so the stale
    // guard would pass. The post-lock re-check must catch it.
    Visit::where('id', $visit->id)->update(['status' => VisitStatus::DISPUTED->value]);
    expect($visit->status)->toBe(VisitStatus::SCHEDULED);

    expect(fn () => app(VisitService::class)->confirm($visit, $agent))
        ->toThrow(BusinessRuleException::class);

    // The dispute stands — it was NOT silently completed.
    expect(Visit::find($visit->id)->status)->toBe(VisitStatus::DISPUTED);
});

// ── #12 (QUAL-4) one identity → one verified account ──────────────

it('blocks approving a verification for a document already approved on another account', function () {
    $hash = hash('sha256', 'shared-document-number');
    $admin = User::factory()->create();
    $service = app(VerificationService::class);

    $first = IdentityVerification::factory()->pending()->create(['document_number_hash' => $hash]);
    $second = IdentityVerification::factory()->pending()->create(['document_number_hash' => $hash]);

    $service->approve($first, $admin);

    expect(fn () => $service->approve($second, $admin))
        ->toThrow(BusinessRuleException::class);

    expect($second->fresh()->status)->toBe(VerificationStatus::PENDING);
});

it('enforces one approved verification per document number at the DB level', function () {
    $hash = hash('sha256', 'duplicate-document-number');

    IdentityVerification::factory()->approved()->create(['document_number_hash' => $hash]);

    expect(fn () => IdentityVerification::factory()->approved()->create(['document_number_hash' => $hash]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('still allows two pending (unapproved) verifications to share a document number', function () {
    $hash = hash('sha256', 'pending-document-number');

    IdentityVerification::factory()->pending()->create(['document_number_hash' => $hash]);
    $second = IdentityVerification::factory()->pending()->create(['document_number_hash' => $hash]);

    expect($second->exists)->toBeTrue();
});

// ── #15 (QUAL-3) one active visit per (renter, listing) ───────────

it('enforces one active visit per (renter, listing) at the DB level', function () {
    $renter = User::factory()->create();
    $listing = MarketActivity::factory()->create();

    Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'market_activity_id' => $listing->id,
    ]);

    expect(fn () => Visit::factory()->scheduled()->create([
        'renter_id' => $renter->id,
        'market_activity_id' => $listing->id,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('allows a fresh visit for the same (renter, listing) once the prior one is terminal', function () {
    $renter = User::factory()->create();
    $listing = MarketActivity::factory()->create();

    Visit::factory()->cancelled()->create([
        'renter_id' => $renter->id,
        'market_activity_id' => $listing->id,
    ]);

    $fresh = Visit::factory()->pending()->create([
        'renter_id' => $renter->id,
        'market_activity_id' => $listing->id,
    ]);

    expect($fresh->exists)->toBeTrue();
});

// ── #17 (QUAL-7) one primary media per parent ─────────────────────

it('enforces one primary media item per parent at the DB level', function () {
    $property = Property::factory()->create();

    Media::factory()->primary()->forProperty($property)->create();

    expect(fn () => Media::factory()->primary()->forProperty($property)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('setPrimary atomically moves the primary flag to the target', function () {
    $property = Property::factory()->create();
    $current = Media::factory()->primary()->forProperty($property)->create();
    $target = Media::factory()->forProperty($property)->create();

    app(MediaService::class)->setPrimary($target);

    expect($current->fresh()->is_primary)->toBeFalse();
    expect($target->fresh()->is_primary)->toBeTrue();
});

// ── #18 (QUAL-16) one conversation per visit ──────────────────────

it('enforces one conversation per visit at the DB level', function () {
    $visit = Visit::factory()->create();

    Conversation::factory()->create(['visit_id' => $visit->id]);

    expect(fn () => Conversation::factory()->create(['visit_id' => $visit->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

// ── #10 (QUAL-2) one grant per (user, campaign) ───────────────────

it('enforces one campaign grant per (user, campaign) at the DB level', function () {
    $user = User::factory()->create();
    $campaign = PromotionalCampaign::query()->firstOrFail();
    $plan = Plan::query()->firstOrFail();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'campaign_id' => $campaign->id,
        'source' => GrantSource::ACTION,
    ]);

    expect(fn () => UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'campaign_id' => $campaign->id,
        'source' => GrantSource::ACTION,
    ]))->toThrow(UniqueConstraintViolationException::class);
});
