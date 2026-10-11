<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * Deterministic UUIDs for seeded reference data.
 *
 * `HasUuid` draws a random v4 UUID on create, so every `migrate:fresh --seed`
 * gave Akwa or "Apartment" a new id — and every fixture that embeds one, or
 * filters by one, changed with it (#193). Pinning the id to the row's natural
 * key makes a fresh seed reproduce it. Only rows a seeder *creates* are
 * affected: existing rows on QA or production keep the id they already have.
 */
final class ReferenceUuid
{
    /** Fixed namespace for reference-data uuid5 values. Never change it. */
    public const NAMESPACE = 'a3d1f6e2-7c4b-4e8a-9b1d-2f6c8e0a5b37';

    public static function for(string $table, string $naturalKey): string
    {
        return self::uuid($table, $naturalKey)->toString();
    }

    /**
     * Run a create-or-update with the next generated UUID pinned to this row.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    public static function pinned(string $table, string $naturalKey, callable $write): mixed
    {
        Str::createUuidsUsing(fn (): UuidInterface => self::uuid($table, $naturalKey));

        try {
            return $write();
        } finally {
            Str::createUuidsNormally();
        }
    }

    private static function uuid(string $table, string $naturalKey): UuidInterface
    {
        return Uuid::uuid5(self::NAMESPACE, "{$table}:{$naturalKey}");
    }
}
