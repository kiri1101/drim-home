<?php

declare(strict_types=1);

use App\Enums\VerificationAction;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\VerificationAuditLog;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake(config('verification.disk'));

    $this->admin = User::factory()->withRole('admin')->create();
    $this->verification = IdentityVerification::factory()->pending()->create([
        'document_path' => 'verifications/1/front.jpg',
        'document_back_path' => 'verifications/1/back.jpg',
        'selfie_path' => 'verifications/1/photo.jpg',
    ]);

    foreach (['front', 'back', 'photo'] as $file) {
        Storage::disk(config('verification.disk'))->put("verifications/1/{$file}.jpg", "bytes of {$file}");
    }
});

dataset('identity files', [
    'front' => ['document', 'document_path', 'front'],
    'back' => ['document-back', 'document_back_path', 'back'],
    'photo' => ['selfie', 'selfie_path', 'photo'],
]);

it('records who opened which identity file, and from where', function (string $route, string $column, string $file): void {
    $response = $this->actingAs($this->admin)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->get("/api/v1/admin/verifications/{$this->verification->uuid}/{$route}")
        ->assertOk();

    expect($response->streamedContent())->toBe("bytes of {$file}");

    $line = VerificationAuditLog::query()->sole();

    expect($line->action)->toBe(VerificationAction::VIEWED)
        ->and($line->verification_id)->toBe($this->verification->id)
        ->and($line->performed_by)->toBe($this->admin->id)
        ->and($line->notes)->toBe($file)
        ->and($line->ip_address)->toBe('198.51.100.7');
})->with('identity files');

it('sends no identity file when the view cannot be recorded', function (string $route): void {
    VerificationAuditLog::creating(fn () => throw new RuntimeException('audit log unavailable'));

    $this->actingAs($this->admin)
        ->get("/api/v1/admin/verifications/{$this->verification->uuid}/{$route}")
        ->assertServerError();
})->with('identity files');

it('answers 404 and records nothing when there is no such file', function (string $route, string $column, string $file): void {
    Storage::disk(config('verification.disk'))->delete("verifications/1/{$file}.jpg");

    $this->actingAs($this->admin)
        ->get("/api/v1/admin/verifications/{$this->verification->uuid}/{$route}")
        ->assertNotFound();

    expect(VerificationAuditLog::query()->count())->toBe(0);
})->with('identity files');

it('answers 404 and records nothing for the back of a passport', function (): void {
    $passport = IdentityVerification::factory()->pending()->create(['document_back_path' => null]);

    $this->actingAs($this->admin)
        ->get("/api/v1/admin/verifications/{$passport->uuid}/document-back")
        ->assertNotFound();

    expect(VerificationAuditLog::query()->count())->toBe(0);
});

it('gives nothing to the owner of the files, and records no view', function (string $route): void {
    $this->actingAs($this->verification->user)
        ->get("/api/v1/admin/verifications/{$this->verification->uuid}/{$route}")
        ->assertForbidden();

    expect(VerificationAuditLog::query()->count())->toBe(0);
})->with('identity files');
