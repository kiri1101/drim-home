<?php

declare(strict_types=1);

use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\Verification\IdentityPhotos;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InMemoryBucket;

uses(RefreshDatabase::class);

it('submits a verification with valid documents', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg', 800, 600),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status.value', 'pending')
        ->assertJsonPath('data.document_type.value', 'cni')
        ->assertJsonPath('data.attempt_number', 1)
        ->assertJsonPath('message', 'Verification submitted successfully.');

    $this->assertDatabaseHas('identity_verifications', [
        'user_id' => $user->id,
        'status' => 'pending',
        'attempt_number' => 1,
    ]);

    $this->assertDatabaseHas('verification_audit_logs', [
        'action' => 'submitted',
    ]);

    Storage::disk(config('verification.disk'))->assertExists(
        IdentityVerification::first()->document_path,
    );
});

it('keeps no identity file when one of them cannot be saved', function (int $saved) {
    config(['verification.disk' => 'r2_identity']);
    $bucket = InMemoryBucket::mount('r2_identity');
    $bucket->writesAllowed = $saved;

    $this->actingAs(User::factory()->create())->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => 'CNI-123456',
        'document_file' => UploadedFile::fake()->image('cni.jpg', 800, 600),
        'document_back_file' => UploadedFile::fake()->image('back.jpg', 800, 600),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
    ])->assertServerError();

    expect($bucket->paths())->toBe([])
        ->and(IdentityVerification::query()->count())->toBe(0);
})->with([1, 2]);

it('removes an identity file that was saved although the bucket never confirmed it', function () {
    config(['verification.disk' => 'r2_identity']);
    $bucket = InMemoryBucket::mount('r2_identity');
    $bucket->losesAnswers = true;

    $this->actingAs(User::factory()->create())->postJson('/api/v1/verification', [
        'document_type' => 'passport',
        'document_number' => 'P-123456',
        'document_file' => UploadedFile::fake()->image('passport.jpg', 800, 600),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
    ])->assertServerError();

    expect($bucket->paths())->toBe([]);
});

it('accepts identity files on their own bucket, all private', function () {
    config(['verification.disk' => 'r2_identity']);
    $bucket = InMemoryBucket::mount('r2_identity');

    $this->actingAs(User::factory()->create())->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => 'CNI-123456',
        'document_file' => UploadedFile::fake()->image('cni.jpg', 800, 600),
        'document_back_file' => UploadedFile::fake()->image('back.jpg', 800, 600),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
    ])->assertCreated();

    $verification = IdentityVerification::query()->sole();

    expect($bucket->paths())->toEqualCanonicalizing([$verification->document_path, $verification->document_back_path, $verification->selfie_path])
        ->and(array_unique(array_values($bucket->acls)))->toBe(['private']);
});

it('rejects submission without required fields', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['document_type', 'document_number', 'document_file', 'selfie_file']);
});

it('rejects oversized files', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->create('cni.jpg', 6000),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['document_file']);
});

it('rejects invalid file types', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->create('doc.exe', 100),
        'selfie_file' => UploadedFile::fake()->create('selfie.gif', 100),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['document_file', 'selfie_file']);
});

it('blocks submission when already pending', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();
    IdentityVerification::factory()->pending()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'VERIFICATION_PENDING');
});

it('blocks submission when already approved', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();
    IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'ALREADY_VERIFIED');
});

it('allows resubmission after rejection past cooldown', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();
    IdentityVerification::factory()->rejected()->create([
        'user_id' => $user->id,
        'cooldown_until' => now()->subHour(),
        'attempt_number' => 1,
    ]);

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'passport',
        'document_number' => '987654321',
        'document_file' => UploadedFile::fake()->image('passport.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.attempt_number', 2);

    $this->assertDatabaseHas('verification_audit_logs', [
        'action' => 'resubmitted',
    ]);
});

it('blocks resubmission during cooldown', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();
    IdentityVerification::factory()->cooldown()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'VERIFICATION_COOLDOWN');
});

it('counts a withdrawn request as an attempt', function () {
    Storage::fake(config('verification.disk'));
    $user = User::factory()->create();
    $documents = fn (): array => [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ];

    foreach (range(1, config('verification.max_attempts')) as $attempt) {
        $this->actingAs($user)->postJson('/api/v1/verification', $documents())
            ->assertCreated()->assertJsonPath('data.attempt_number', $attempt);
        app(IdentityPhotos::class)->eraseAllOf($user);
    }

    $this->actingAs($user)->postJson('/api/v1/verification', $documents())
        ->assertUnprocessable()->assertJsonPath('code', 'MAX_VERIFICATION_ATTEMPTS');
});

it('blocks submission after max attempts reached', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();

    for ($i = 1; $i <= config('verification.max_attempts'); $i++) {
        IdentityVerification::factory()->rejected()->create([
            'user_id' => $user->id,
            'attempt_number' => $i,
            'cooldown_until' => null,
        ]);
    }

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'MAX_VERIFICATION_ATTEMPTS');
});

it('blocks duplicate document number verified by another user', function () {
    Storage::fake(config('verification.disk'));

    $otherUser = User::factory()->create();
    IdentityVerification::factory()->approved()->create([
        'user_id' => $otherUser->id,
        'document_number_hash' => hash_hmac('sha256', '123456789', config('verification.hash_pepper')),
    ]);

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'DOCUMENT_ALREADY_USED');
});

it('stores HMAC-SHA256 of document number, not plain SHA-256', function () {
    Storage::fake(config('verification.disk'));

    $user = User::factory()->create();
    $documentNumber = '123456789';

    $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => $documentNumber,
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ])->assertCreated();

    $stored = IdentityVerification::first()->document_number_hash;

    expect($stored)->toBe(hash_hmac('sha256', $documentNumber, config('verification.hash_pepper')));
    expect($stored)->not->toBe(hash('sha256', $documentNumber));
});

it('throws when VERIFICATION_HASH_PEPPER is empty at submission', function () {
    Storage::fake(config('verification.disk'));
    config(['verification.hash_pepper' => '']);

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/verification', [
        'document_type' => 'cni',
        'document_number' => '123456789',
        'document_file' => UploadedFile::fake()->image('cni.jpg'),
        'document_back_file' => UploadedFile::fake()->image('cni-back.jpg'),
        'selfie_file' => UploadedFile::fake()->image('selfie.jpg'),
    ]);

    $response->assertStatus(500);
});

it('requires authentication to submit', function () {
    $response = $this->postJson('/api/v1/verification', []);

    $response->assertUnauthorized();
});

it('returns latest verification status', function () {
    $user = User::factory()->create();
    IdentityVerification::factory()->pending()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/verification/status');

    $response->assertOk()
        ->assertJsonPath('data.status.value', 'pending')
        ->assertJsonStructure(['data' => ['id', 'document_type', 'status', 'attempt_number', 'created_at']]);
});

it('returns null when no verification exists', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/verification/status');

    $response->assertOk()
        ->assertJsonPath('data', null);
});

it('does not expose sensitive fields in response', function () {
    $user = User::factory()->create();
    IdentityVerification::factory()->pending()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/verification/status');

    $response->assertOk();
    $data = $response->json('data');
    expect($data)->not->toHaveKey('document_number_hash')
        ->not->toHaveKey('document_path')
        ->not->toHaveKey('selfie_path');
});

it('admin approves a pending verification', function () {
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $verification = IdentityVerification::factory()->pending()->create();

    $response = $this->actingAs($admin)->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", [
        'decision' => 'approve',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.status.value', 'approved')
        ->assertJsonPath('message', 'Verification approved.');

    $this->assertDatabaseHas('identity_verifications', [
        'id' => $verification->id,
        'status' => 'approved',
        'reviewed_by' => $admin->id,
    ]);

    $this->assertDatabaseHas('verification_audit_logs', [
        'verification_id' => $verification->id,
        'action' => 'approved',
        'performed_by' => $admin->id,
    ]);
});

it('admin rejects a pending verification with reason', function () {
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $verification = IdentityVerification::factory()->pending()->create();

    $response = $this->actingAs($admin)->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", [
        'decision' => 'reject',
        'rejection_reason' => 'Document is blurry.',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.status.value', 'rejected');

    $this->assertDatabaseHas('identity_verifications', [
        'id' => $verification->id,
        'status' => 'rejected',
        'rejection_reason' => 'Document is blurry.',
    ]);

    $this->assertDatabaseHas('verification_audit_logs', [
        'verification_id' => $verification->id,
        'action' => 'rejected',
        'notes' => 'Document is blurry.',
    ]);
});

it('non-admin cannot access admin verification routes', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/admin/verifications');

    $response->assertForbidden();
});

it('cannot review a non-pending verification', function () {
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $verification = IdentityVerification::factory()->approved()->create();

    $response = $this->actingAs($admin)->postJson("/api/v1/admin/verifications/{$verification->uuid}/review", [
        'decision' => 'approve',
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'VERIFICATION_NOT_PENDING');
});

it('admin lists pending verifications', function () {
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    IdentityVerification::factory()->pending()->count(3)->create();
    IdentityVerification::factory()->approved()->create();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/verifications');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('admin downloads document file', function () {
    Storage::fake(config('verification.disk'));
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $path = 'verifications/1/doc.jpg';
    Storage::disk(config('verification.disk'))->put($path, 'fake-content');

    $verification = IdentityVerification::factory()->pending()->create([
        'document_path' => $path,
    ]);

    $response = $this->actingAs($admin)->get("/api/v1/admin/verifications/{$verification->uuid}/document");

    $response->assertOk();
});

it('non-admin cannot download document', function () {
    $user = User::factory()->create();
    $verification = IdentityVerification::factory()->pending()->create();

    $response = $this->actingAs($user)->get("/api/v1/admin/verifications/{$verification->uuid}/document");

    $response->assertForbidden();
});

it('admin downloads selfie file', function () {
    Storage::fake(config('verification.disk'));
    $this->seed(RoleSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $path = 'verifications/1/selfie.jpg';
    Storage::disk(config('verification.disk'))->put($path, 'fake-content');

    $verification = IdentityVerification::factory()->pending()->create([
        'selfie_path' => $path,
    ]);

    $response = $this->actingAs($admin)->get("/api/v1/admin/verifications/{$verification->uuid}/selfie");

    $response->assertOk();
});

it('EnsureIdVerified allows verified user', function () {
    Route::middleware(['auth:sanctum', 'verified.id'])->get('/test-verified', fn () => response()->json(['ok' => true]));

    $user = User::factory()->create();
    IdentityVerification::factory()->approved()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/test-verified');

    $response->assertOk()
        ->assertJsonPath('ok', true);
});

it('EnsureIdVerified blocks unverified user', function () {
    Route::middleware(['auth:sanctum', 'verified.id'])->get('/test-verified', fn () => response()->json(['ok' => true]));

    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/test-verified');

    $response->assertForbidden()
        ->assertJsonPath('message', 'Identity verification required.');
});

it('EnsureIdVerified blocks rejected user', function () {
    Route::middleware(['auth:sanctum', 'verified.id'])->get('/test-verified', fn () => response()->json(['ok' => true]));

    $user = User::factory()->create();
    IdentityVerification::factory()->rejected()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/test-verified');

    $response->assertForbidden();
});
