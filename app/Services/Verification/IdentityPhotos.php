<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Enums\VerificationAction;
use App\Enums\VerificationStatus;
use App\Jobs\EraseIdentityPhotos;
use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class IdentityPhotos
{
    private const array COLUMNS = ['document_path', 'document_back_path', 'selfie_path'];

    public function present(Builder $verifications): Builder
    {
        return $verifications->whereAny(self::COLUMNS, '!=', null);
    }

    public function erase(IdentityVerification $verification): void
    {
        $paths = array_values(array_filter($verification->only(self::COLUMNS)));

        if ($paths !== [] && ! Storage::disk(config('verification.disk'))->delete($paths)) {
            throw new RuntimeException("Identity photos of verification {$verification->id} are still in storage.");
        }

        $verification->update(array_fill_keys(self::COLUMNS, null));
    }

    public function eraseAllOf(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $verifications = $this->present(IdentityVerification::query()->where('user_id', $user->id))->lockForUpdate()->get();

            foreach ($verifications as $verification) {
                $verification->forceFill(['photos_due_at' => now()])->save();

                if ($verification->status === VerificationStatus::PENDING) {
                    $verification->auditLogs()->create(['performed_by' => $user->id, 'action' => VerificationAction::WITHDRAWN]);
                    $verification->delete();
                }

                EraseIdentityPhotos::dispatch($verification->id);
            }
        });
    }
}
