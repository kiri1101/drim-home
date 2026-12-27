<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\Conversation;
use App\Services\Chat\MessageFiles;
use App\Services\Retention\OpenCases;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UnusedConversationsRule extends RetentionRule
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
        return 'unused conversations';
    }

    public function due(): Builder
    {
        return $this->openCases->leaveOut(
            Conversation::withTrashed()->where('updated_at', '<=', $this->periods->cutoff('chat')),
        );
    }

    public function erase(Model $record): void
    {
        $this->files->delete($record->messages()->withTrashed()->pluck('file_path')->all());

        $record->messages()->withTrashed()->forceDelete();
        $record->participants()->withTrashed()->forceDelete();
        $record->forceDelete();
    }
}
