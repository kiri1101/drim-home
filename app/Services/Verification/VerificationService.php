<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\VerificationAction;
use App\Enums\VerificationStatus;
use App\Events\Grants\IdentityVerified;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\VerificationAuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RuntimeException;

class VerificationService
{
    /**
     * Submit a new identity verification (or resubmission after rejection).
     *
     * @param  array<string, mixed>  $data  Keys: document_type, document_number, document_file (UploadedFile), selfie_file (UploadedFile)
     */
    public function submit(User $user, array $data, ?string $ipAddress = null): IdentityVerification
    {
        $existing = $user->identityVerifications()->latest()->first();

        if ($existing?->status === VerificationStatus::APPROVED) {
            throw new RuntimeException('Your identity is already verified.');
        }

        if ($existing?->status === VerificationStatus::PENDING) {
            throw new RuntimeException('You already have a verification under review.');
        }

        $attemptCount = $user->identityVerifications()->count();
        $maxAttempts = platform_setting('verification.max_attempts');

        if ($attemptCount >= $maxAttempts) {
            throw new RuntimeException('Maximum verification attempts reached.');
        }

        if ($existing?->cooldown_until?->isFuture()) {
            throw new RuntimeException("Please wait until {$existing->cooldown_until->toDateTimeString()} before resubmitting.");
        }

        $documentHash = $this->hashDocumentNumber($data['document_number']);

        $existingApproved = IdentityVerification::where('document_number_hash', $documentHash)
            ->where('status', VerificationStatus::APPROVED)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($existingApproved) {
            throw new RuntimeException('This document number is already associated with another account.');
        }

        $disk = config('verification.disk');
        $prefix = config('verification.path_prefix');

        $documentPath = $data['document_file']->store("{$prefix}/{$user->id}", $disk);
        $selfiePath = $data['selfie_file']->store("{$prefix}/{$user->id}", $disk);

        $verification = $user->identityVerifications()->create([
            'document_type' => $data['document_type'],
            'document_number_hash' => $documentHash,
            'document_path' => $documentPath,
            'selfie_path' => $selfiePath,
            'status' => VerificationStatus::PENDING,
            'attempt_number' => $attemptCount + 1,
        ]);

        $this->logAudit(
            $verification,
            $attemptCount > 0 ? VerificationAction::RESUBMITTED : VerificationAction::SUBMITTED,
            $user,
            ipAddress: $ipAddress,
        );

        return $verification;
    }

    /**
     * Admin approves a pending verification.
     */
    public function approve(IdentityVerification $verification, User $admin, ?string $ipAddress = null): IdentityVerification
    {
        if ($verification->status !== VerificationStatus::PENDING) {
            throw new RuntimeException('Only pending verifications can be approved.');
        }

        $verification->update([
            'status' => VerificationStatus::APPROVED,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->logAudit($verification, VerificationAction::APPROVED, $admin, ipAddress: $ipAddress);

        IdentityVerified::dispatch($verification->user);

        return $verification->refresh();
    }

    /**
     * Admin rejects a pending verification with a reason.
     */
    public function reject(IdentityVerification $verification, User $admin, string $reason, ?string $ipAddress = null): IdentityVerification
    {
        if ($verification->status !== VerificationStatus::PENDING) {
            throw new RuntimeException('Only pending verifications can be rejected.');
        }

        $maxAttempts = platform_setting('verification.max_attempts');
        $cooldownUntil = $verification->attempt_number < $maxAttempts
            ? now()->addHours(platform_setting('verification.cooldown_hours'))
            : null;

        $verification->update([
            'status' => VerificationStatus::REJECTED,
            'rejection_reason' => $reason,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'cooldown_until' => $cooldownUntil,
        ]);

        $this->logAudit($verification, VerificationAction::REJECTED, $admin, $reason, $ipAddress);

        return $verification->refresh();
    }

    /**
     * Get the latest verification for a user.
     */
    public function getStatus(User $user): ?IdentityVerification
    {
        return $user->identityVerifications()
            ->latest()
            ->first();
    }

    /**
     * List all pending verifications (admin view).
     *
     * @param  array<string, mixed>  $filters
     */
    public function listPending(array $filters = []): LengthAwarePaginator
    {
        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return IdentityVerification::where('status', VerificationStatus::PENDING)
            ->with('user')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * HMAC-SHA256 of the document number using a server-side pepper. A database
     * leak alone is insufficient to brute-force document numbers without also
     * obtaining the pepper from the application environment.
     */
    private function hashDocumentNumber(string $documentNumber): string
    {
        $pepper = (string) config('verification.hash_pepper');

        if ($pepper === '') {
            throw new RuntimeException('VERIFICATION_HASH_PEPPER is not configured.');
        }

        return hash_hmac('sha256', $documentNumber, $pepper);
    }

    private function logAudit(
        IdentityVerification $verification,
        VerificationAction $action,
        ?User $performer,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): void {
        VerificationAuditLog::create([
            'verification_id' => $verification->id,
            'performed_by' => $performer?->id,
            'action' => $action,
            'notes' => $notes,
            'ip_address' => $ipAddress,
        ]);
    }
}
