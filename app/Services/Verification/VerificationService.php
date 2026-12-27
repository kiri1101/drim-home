<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\AgreementDocument;
use App\Enums\VerificationAction;
use App\Enums\VerificationStatus;
use App\Events\Grants\IdentityVerified;
use App\Exceptions\BusinessRuleException;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\VerificationAuditLog;
use App\Notifications\IdentityRejectedNotification;
use App\Services\Agreement\AgreementService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class VerificationService
{
    public function __construct(
        private AgreementService $agreements,
    ) {}

    public function submit(User $user, array $data, ?string $ipAddress = null): IdentityVerification
    {
        $existing = $user->identityVerifications()->latest()->first();

        if ($existing?->status === VerificationStatus::APPROVED) {
            throw new BusinessRuleException('Your identity is already verified.', 'ALREADY_VERIFIED');
        }

        if ($existing?->status === VerificationStatus::PENDING) {
            throw new BusinessRuleException('You already have a verification under review.', 'VERIFICATION_PENDING');
        }

        $attemptCount = $user->identityVerifications()->withTrashed()->count();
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

        $stored = [];

        try {
            foreach (['document_file', 'document_back_file', 'selfie_file'] as $field) {
                if (isset($data[$field])) {
                    $stored[$field] = "{$prefix}/{$user->id}/{$data[$field]->hashName()}";
                    $data[$field]->store("{$prefix}/{$user->id}", $disk);
                }
            }

            $verification = DB::transaction(function () use ($user, $data, $documentHash, $stored, $attemptCount): IdentityVerification {
                $this->agreements->record($user, [AgreementDocument::IDENTITY->value => $data['identity_agreement'] ?? null]);

                return $user->identityVerifications()->create([
                    'document_type' => $data['document_type'],
                    'document_number_hash' => $documentHash,
                    'document_path' => $stored['document_file'],
                    'document_back_path' => $stored['document_back_file'] ?? null,
                    'selfie_path' => $stored['selfie_file'],
                    'status' => VerificationStatus::PENDING,
                    'attempt_number' => $attemptCount + 1,
                ]);
            });
        } catch (Throwable $failure) {
            rescue(fn (): bool => Storage::disk($disk)->delete(array_values($stored)));

            if (! $failure instanceof UniqueConstraintViolationException
                || ! str_contains($failure->getMessage(), 'identity_verifications_one_pending_per_user_unique')) {
                throw $failure;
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

    public function approve(IdentityVerification $verification, User $admin, ?string $ipAddress = null): IdentityVerification
    {
        $approved = DB::transaction(function () use ($verification, $admin, $ipAddress): IdentityVerification {
            $locked = $this->lockPending($verification, 'Only pending verifications can be approved.');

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

        IdentityVerified::dispatch($approved->user);

        return $approved->refresh();
    }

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

        $rejected->user->notify(new IdentityRejectedNotification($reason, canResubmit: $rejected->cooldown_until !== null));

        return $rejected->refresh();
    }

    private function lockPending(IdentityVerification $verification, string $refusal): IdentityVerification
    {
        $locked = IdentityVerification::query()->whereKey($verification->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== VerificationStatus::PENDING) {
            throw new BusinessRuleException($refusal, 'VERIFICATION_NOT_PENDING');
        }

        return $locked;
    }

    public function getStatus(User $user): ?IdentityVerification
    {
        return $user->identityVerifications()
            ->latest()
            ->first();
    }

    public function listPending(array $filters = []): LengthAwarePaginator
    {
        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return IdentityVerification::where('status', VerificationStatus::PENDING)
            ->with(['user.roles', 'user.profile.avatarMedia'])
            ->oldest()
            ->oldest('id')
            ->paginate($perPage);
    }

    public function loadForReview(IdentityVerification $verification): IdentityVerification
    {
        return $verification->load(['user.roles', 'user.profile.avatarMedia', 'reviewer']);
    }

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

    private function hashDocumentNumber(string $documentNumber): string
    {
        $pepper = (string) config('verification.hash_pepper');

        if ($pepper === '') {
            throw new RuntimeException('VERIFICATION_HASH_PEPPER is not configured.');
        }

        return hash_hmac('sha256', $documentNumber, $pepper);
    }

    public function recordView(IdentityVerification $verification, User $admin, string $file, ?string $ipAddress = null): void
    {
        $this->logAudit($verification, VerificationAction::VIEWED, $admin, $file, $ipAddress);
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
