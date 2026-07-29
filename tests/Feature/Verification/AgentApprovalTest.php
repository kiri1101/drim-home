<?php

declare(strict_types=1);

use App\Enums\DocumentType;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Notifications\IdentityRejectedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake(config('verification.disk'));
});

function submitPayload(array $overrides = []): array
{
    return array_merge([
        'document_type' => DocumentType::CNI->value,
        'document_number' => 'CM1234567',
        'document_file' => UploadedFile::fake()->image('front.jpg'),
        'document_back_file' => UploadedFile::fake()->image('back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ], $overrides);
}

// --- Third document image ---

it('stores the reverse of the document', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/verification', submitPayload())
        ->assertCreated();

    expect(IdentityVerification::firstOrFail()->document_back_path)->not->toBeNull();
});

it('requires the reverse for a CNI, which differs on each face', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/verification', submitPayload(['document_back_file' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('document_back_file');
});

it('refuses a reverse image for a passport, which has none', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/verification', submitPayload([
            'document_type' => DocumentType::PASSPORT->value,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('document_back_file');
});

it('accepts a passport without a reverse', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/verification', submitPayload([
            'document_type' => DocumentType::PASSPORT->value,
            'document_back_file' => null,
        ]))
        ->assertCreated();

    expect(IdentityVerification::firstOrFail()->document_back_path)->toBeNull();
});

// --- Approval grants publishing ---

it('clears an agent to publish when their identity is approved', function () {
    $agent = User::factory()->withRole('agent')->create();
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $agent->id]);

    expect($agent->profile->publishing_enabled_at)->toBeNull();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", ['decision' => 'approve'])
        ->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at)->not->toBeNull();
});

it('does not hand publishing rights to a verified renter', function () {
    // Renters verify their identity too — it gates booking a visit — and most
    // verifications will be theirs. Granting on approval alone would hand the
    // capability to exactly the people the gate exists to keep it from.
    $renter = User::factory()->withRole('renter')->create();
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $renter->id]);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", ['decision' => 'approve'])
        ->assertOk();

    expect($renter->fresh()->profile->publishing_enabled_at)->toBeNull();
});

it('does not move the clearance timestamp on a later approval', function () {
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $granted = $agent->profile->publishing_enabled_at;
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $agent->id]);

    $this->travel(2)->days();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", ['decision' => 'approve'])
        ->assertOk();

    expect($agent->fresh()->profile->publishing_enabled_at->timestamp)->toBe($granted->timestamp);
});

// --- Rejection reaches the user ---

it('emails the rejection reason, which was previously persisted and never sent', function () {
    Notification::fake();
    $user = User::factory()->create();
    $verification = IdentityVerification::factory()->pending()->create(['user_id' => $user->id]);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", [
            'decision' => 'reject',
            'rejection_reason' => 'The photo of the document is too blurred to read.',
        ])
        ->assertOk();

    Notification::assertSentTo($user, IdentityRejectedNotification::class);
});

// --- Admin review context ---

it('shows the reviewer the agent business details alongside the documents', function () {
    $agent = User::factory()->withRole('agent')->create();
    $agent->profile->update(['agency_name' => 'Nguema Immobilier']);
    IdentityVerification::factory()->pending()->create(['user_id' => $agent->id]);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->getJson('/api/v1/admin/verifications')
        ->assertOk()
        ->assertJsonPath('data.0.agent_details.agency_name', 'Nguema Immobilier');
});

it('omits agent details for a renter verification', function () {
    $renter = User::factory()->withRole('renter')->create();
    IdentityVerification::factory()->pending()->create(['user_id' => $renter->id]);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->getJson('/api/v1/admin/verifications')
        ->assertOk()
        ->assertJsonMissingPath('data.0.agent_details');
});
