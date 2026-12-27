<?php

declare(strict_types=1);

namespace App\Services\Retention;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class RetentionRule
{
    public function __construct(protected RetentionPeriods $periods) {}

    abstract public function name(): string;

    abstract public function due(): Builder;

    public function expected(): int
    {
        return $this->due()->count();
    }

    abstract public function erase(Model $record): void;
}
