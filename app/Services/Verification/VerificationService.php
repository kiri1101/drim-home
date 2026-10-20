<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\VerificationAction;
use App\Enums\VerificationStatus;
use App\Events\Grants\IdentityVerified;
use App\Exceptions\BusinessRuleException;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\VerificationAuditLog;
use App\Notifications\IdentityRejectedNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            throw new BusinessRuleException('Your identity is already verified.', 'ALREADY_VERIFIED');
        }

        if ($existing?->status === VerificationStatus::PENDING) {
            throw new BusinessRuleException('You already have a verification under review.', 'VERIFICATION_PENDING');
        }

        $attemptCount = $user->identityVerifications()->count();
        $maxAttempts = platform_setting('verification.max_attempts');

        if ($attemptCount >= $maxAttempts) {
            throw new BusinessRuleException('Maximum verification attempts reached.', 'MAX_VERIFICATION_ATTEMPTS');
        }

        if ($existing?->cooldown_until?->isFuture()) {
            throw new BusinessRuleException("Please wait until {$existing->cooldown_until->toDateTimeString()} before resubmitting.", 'VERIFICATION_COOLDOWN');
        }

        $documentHash = $this->hashDocumentNumber($data['document_number']);

        $existingApproved = IdentityVerification::where('document_number_hash', $documentHash)
            ->where('status', VerificationStatus::APPROVED)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($existingApproved) {
            throw new BusinessRuleException('This document number is already associated with another account.', 'DOCUMENT_ALREADY_USED');
        }

        $disk = config('verification.disk');
        $prefix = config('verification.path_prefix');

        $documentPath = $data['document_file']->store("{$prefix}/{$user->id}", $disk);
        $selfiePath = $data['selfie_file']->store("{$prefix}/{$user->id}", $disk);

        // Absent for a passport, which has no reverse — see SubmitVerificationRequest.
        $documentBackPath = isset($data['document_back_file'])
            ? $data['document_back_file']->store("{$prefix}/{$user->id}", $disk)
            : null;

        /*
         * The pending check above reads before this insert writes, so two
         * submissions in flight together both pass it. The partial unique index
         * allows one under review per user (#237), and the loser gets the answer
         * the check would have given. Its own transaction, so a caller's survives
         * the violation on PostgreSQL.
         */
        try {
            $verification = DB::transaction(fn (): IdentityVerification => $user->identityVerifications()->create([
                'document_type' => $data['document_type'],
                'document_number_hash' => $documentHash,
                'document_path' => $documentPath,
                'document_back_path' => $documentBackPath,
                'selfie_path' => $selfiePath,
                'status' => VerificationStatus::PENDING,
                'attempt_number' => $attemptCount + 1,
            ]));
        } catch (UniqueConstraintViolationException $violation) {
            // No row points at these files any more.
            Storage::disk($disk)->delete(array_filter([$documentPath, $documentBackPath, $selfiePath]));

            if (! str_contains($violation->getMessage(), 'identity_verifications_one_pending_per_user_unique')) {
                throw $violation;
            }

            throw new BusinessRuleException('You already have a verification under review.', 'VERIFICATION_PENDING');
        }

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
        $approved = DB::transaction(function () use ($verification, $admin, $ipAddress): IdentityVerification {
            $locked = $this->lockPending($verification, 'Only pending verifications can be approved.');

            // Re-assert the one-identity-one-account invariant at approval time. The
            // submit-time check can be bypassed when two accounts submit the same
            // document number before either is approved (neither is APPROVED yet),
            // so this is the authoritative gate. The partial unique index on
            // (document_number_hash WHERE status = approved) is the race backstop.
            $this->assertDocumentNotAlreadyApproved($locked);

            try {
                $locked->update([
                    'status' => VerificationStatus::APPROVED,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleException('This document number is already associated with another verified account.', 'DOCUMENT_ALREADY_USED');
            }

            $this->logAudit($locked, VerificationAction::APPROVED, $admin, ipAddress: $ipAddress);

            return $locked;
        });

        // After commit: the grant, booking and publishing clearance follow a
        // decision that stands.
        IdentityVerified::dispatch($approved->user);

        return $approved->refresh();
    }

    /**
     * Admin rejects a pending verification with a reason.
     */
    public function reject(IdentityVerification $verification, User $admin, string $reason, ?string $ipAddress = null): IdentityVerification
    {
        $rejected = DB::transaction(function () use ($verification, $admin, $reason, $ipAddress): IdentityVerification {
            $locked = $this->lockPending($verification, 'Only pending verifications can be rejected.');

            $maxAttempts = platform_setting('verification.max_attempts');

            $locked->update([
                'status' => VerificationStatus::REJECTED,
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'cooldown_until' => $locked->attempt_number < $maxAttempts
                    ? now()->addHours(platform_setting('verification.cooldown_hours'))
                    : null,
            ]);

            $this->logAudit($locked, VerificationAction::REJECTED, $admin, $reason, $ipAddress);

            return $locked;
        });

        // A null cooldown means the attempt budget is spent, so the message has to
        // stop inviting a resubmission the service would refuse.
        $rejected->user->notify(new IdentityRejectedNotification($reason, canResubmit: $rejected->cooldown_until !== null));

        return $rejected->refresh();
    }

    /**
     * The verification, re-read under a row lock, if it is still pending (#235).
     *
     * Two admins working one queue can open the same item together. Read again
     * under the lock, the second decision sees the first instead of overwriting
     * it, and only the first one's email or event goes out.
     */
    private function lockPending(IdentityVerification $verification, string $refusal): IdentityVerification
    {
        $locked = IdentityVerification::query()->whereKey($verification->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== VerificationStatus::PENDING) {
            throw new BusinessRuleException($refusal, 'VERIFICATION_NOT_PENDING');
        }

        return $locked;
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
     * Reject approval when another account already holds an APPROVED verification
     * for the same document number. Mirrors the submit-time check but runs at the
     * authoritative moment (approval), closing the window where two accounts both
     * pass the submit-time check before either is approved.
     */
    private function assertDocumentNotAlreadyApproved(IdentityVerification $verification): void
    {
        $clash = IdentityVerification::query()
            ->where('document_number_hash', $verification->document_number_hash)
            ->where('status', VerificationStatus::APPROVED)
            ->where('user_id', '!=', $verification->user_id)
            ->exists();

        if ($clash) {
            throw new BusinessRuleException('This document number is already associated with another verified account.', 'DOCUMENT_ALREADY_USED');
        }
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
