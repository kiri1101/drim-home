<?php

declare(strict_types=1);

namespace App\Services\Agreement;

use App\Enums\AgreementAction;
use App\Enums\AgreementDocument;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Agreement;
use App\Models\User;
use App\Services\Verification\IdentityPhotos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AgreementService
{
    public function __construct(private IdentityPhotos $identityPhotos) {}

    public function isRequired(): bool
    {
        return (bool) config('agreements.required');
    }

    public function neededFrom(User $user): array
    {
        if (! $this->isRequired()) {
            return [];
        }

        $latest = $this->latest($user);

        $needed = $this->names(array_filter(
            AgreementDocument::forAccount(),
            fn (AgreementDocument $document): bool => ! $this->isCurrent($latest->get($document->value), $document),
        ));

        return $needed === [] || $user->hasRole(UserRole::Admin->value) ? [] : $needed;
    }

    public function assertCompleteForSignUp(array $accepted): void
    {
        if (! $this->isRequired()) {
            return;
        }

        $missing = $this->names(array_filter(
            AgreementDocument::forAccount(),
            fn (AgreementDocument $document): bool => ($accepted[$document->value] ?? null) !== $document->version(),
        ));

        if ($missing !== []) {
            throw new BusinessRuleException('Agree to the current texts before creating an account.', 'AGREEMENTS_REQUIRED', ['documents' => $missing]);
        }
    }

    public function record(User $user, array $accepted): void
    {
        $accepted = array_filter($accepted, fn (?string $version): bool => $version !== null);

        if ($accepted === []) {
            return;
        }

        DB::transaction(function () use ($user, $accepted): void {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            $latest = $this->latest($user);

            foreach ($accepted as $name => $version) {
                $document = AgreementDocument::from($name);

                if (! $this->isCurrent($latest->get($name), $document)) {
                    $this->add($user, $document, $version, AgreementAction::GIVEN);
                }
            }
        });
    }

    public function withdraw(User $user, AgreementDocument $document): void
    {
        DB::transaction(function () use ($user, $document): void {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            $latest = $this->latest($user)->get($document->value);

            if ($latest?->action === AgreementAction::GIVEN) {
                $this->add($user, $document, $latest->version, AgreementAction::WITHDRAWN);
            }

            if ($document === AgreementDocument::IDENTITY) {
                $this->identityPhotos->eraseAllOf($user);
            }
        });
    }

    public function latest(User $user): Collection
    {
        return Agreement::query()
            ->selectRaw('distinct on (document) *')
            ->where('user_id', $user->id)
            ->orderBy('document')
            ->orderByDesc('id')
            ->get()
            ->keyBy(fn (Agreement $agreement): string => $agreement->document->value);
    }

    private function add(User $user, AgreementDocument $document, string $version, AgreementAction $action): void
    {
        Agreement::create([
            'user_id' => $user->id,
            'document' => $document,
            'version' => $version,
            'action' => $action,
        ]);
    }

    private function isCurrent(?Agreement $agreement, AgreementDocument $document): bool
    {
        return $agreement?->action === AgreementAction::GIVEN && $agreement->version === $document->version();
    }

    private function names(array $documents): array
    {
        return array_values(array_map(fn (AgreementDocument $document): string => $document->value, $documents));
    }
}
