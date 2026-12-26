<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Enums\PlanEndKind;
use Carbon\CarbonImmutable;

trait NamesPlanEnd
{
    private function planLine(string $key, PlanEndKind $kind, string $name, ?string $day = null): string
    {
        return __("notifications.plan_end.{$key}.{$kind->value}", [
            'name' => $name,
            'date' => $day === null ? '' : $this->day($day),
        ]);
    }

    private function day(string $date): string
    {
        return CarbonImmutable::parse($date)->locale(app()->getLocale())->isoFormat('Do MMMM');
    }

    private function page(string $path): string
    {
        return rtrim((string) config('app.frontend_url', ''), '/').$path;
    }
}
