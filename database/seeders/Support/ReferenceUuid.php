<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class ReferenceUuid
{
    public const NAMESPACE = 'a3d1f6e2-7c4b-4e8a-9b1d-2f6c8e0a5b37';

    public static function for(string $table, string $naturalKey): string
    {
        return self::uuid($table, $naturalKey)->toString();
    }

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
