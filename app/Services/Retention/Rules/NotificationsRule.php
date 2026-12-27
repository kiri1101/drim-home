<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

class NotificationsRule extends RetentionRule
{
    public function name(): string
    {
        return 'notifications';
    }

    public function due(): Builder
    {
        return DatabaseNotification::query()->where('created_at', '<=', $this->periods->cutoff('notifications'));
    }

    public function erase(Model $record): void
    {
        $record->delete();
    }
}
