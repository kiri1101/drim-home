<?php

declare(strict_types=1);

namespace App\Services\Retention;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class DataRetention
{
    private const int CHUNK = 200;

    private const array RULES = [
        Rules\IdentityPhotosRule::class,
        Rules\WithdrawnIdentitiesRule::class,
        Rules\DeletedMessagesRule::class,
        Rules\UnusedConversationsRule::class,
        Rules\DeletedPhotosRule::class,
        Rules\DeletedListingsRule::class,
        Rules\DeletedPropertiesRule::class,
        Rules\RemovedFavouritesRule::class,
        Rules\RemovedSearchesRule::class,
        Rules\VisitPositionsRule::class,
        Rules\NotificationsRule::class,
        Rules\IdentityLogAddressesRule::class,
        Rules\PaymentsRule::class,
    ];

    public function count(): array
    {
        return $this->rules()->mapWithKeys(fn (RetentionRule $rule): array => [$rule->name() => $rule->due()->count()])->all();
    }

    public function erase(): array
    {
        return $this->rules()->mapWithKeys(fn (RetentionRule $rule): array => [$rule->name() => $this->apply($rule)])->all();
    }

    private function rules(): Collection
    {
        return collect(self::RULES)->map(fn (string $rule): RetentionRule => app($rule));
    }

    private function apply(RetentionRule $rule): array
    {
        $result = ['erased' => 0, 'failed' => 0];

        $rule->due()->chunkById(self::CHUNK, function (Collection $records) use ($rule, &$result): void {
            foreach ($records as $record) {
                try {
                    $result['erased'] += $this->eraseIfStillDue($rule, $record) ? 1 : 0;
                } catch (Throwable $failure) {
                    report($failure);
                    $result['failed']++;
                }
            }
        });

        return $result;
    }

    private function eraseIfStillDue(RetentionRule $rule, Model $record): bool
    {
        return DB::transaction(function () use ($rule, $record): bool {
            $current = $rule->due()->whereKey($record->getKey())->lockForUpdate()->first();

            if ($current === null) {
                return false;
            }

            $rule->erase($current);

            return true;
        });
    }
}
