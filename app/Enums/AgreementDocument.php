<?php

declare(strict_types=1);

namespace App\Enums;

enum AgreementDocument: string
{
    case TERMS = 'terms';
    case PRIVACY = 'privacy';
    case ADULT = 'adult';
    case IDENTITY = 'identity';

    public const int MAX_VERSION_LENGTH = 40;

    public static function forAccount(): array
    {
        return [self::TERMS, self::PRIVACY, self::ADULT];
    }

    public function isText(): bool
    {
        return $this !== self::ADULT;
    }

    public function canBeWithdrawn(): bool
    {
        return $this !== self::ADULT;
    }

    public function version(): string
    {
        return (string) config("agreements.versions.{$this->value}");
    }

    public function isProvisional(): bool
    {
        return $this->isText()
            && ($this->version() === '' || str_starts_with(mb_strtolower($this->version()), (string) config('agreements.provisional_prefix')));
    }

    public function hasUsableVersion(): bool
    {
        $version = $this->version();

        return $version !== '' && $version === trim($version) && mb_strlen($version) <= self::MAX_VERSION_LENGTH;
    }
}
