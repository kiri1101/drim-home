<?php

declare(strict_types=1);

namespace App\Services\Chat;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MessageFiles
{
    public function delete(array $paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== [] && ! Storage::disk(config('chat.disk'))->delete($paths)) {
            throw new RuntimeException('Some files of a conversation are still in storage.');
        }
    }
}
