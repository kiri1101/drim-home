<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\Message;
use App\Services\Chat\MessageFiles;
use App\Services\Retention\OpenCases;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeletedMessagesRule extends RetentionRule
{
    public function __construct(
        RetentionPeriods $periods,
        private OpenCases $openCases,
        private MessageFiles $files,
    ) {
        parent::__construct($periods);
    }

    public function name(): string
    {
        return 'deleted messages';
    }

    public function due(): Builder
    {
        return Message::onlyTrashed()
            ->where('deleted_at', '<=', $this->periods->cutoff('deleted'))
            ->whereHas('conversation', fn (Builder $conversation): Builder => $this->openCases->leaveOut($conversation->withTrashed()));
    }

    public function erase(Model $record): void
    {
        $this->files->delete([$record->file_path]);
        $record->forceDelete();
    }
}
