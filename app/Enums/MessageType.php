<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageType: string
{
    case TEXT = 'text';
    case IMAGE = 'image';
    case FILE = 'file';
    case VOICE_NOTE = 'voice_note';
    case SYSTEM = 'system';

    public function label(): string
    {
        return match ($this) {
            self::TEXT => 'Text',
            self::IMAGE => 'Image',
            self::FILE => 'File',
            self::VOICE_NOTE => 'Voice Note',
            self::SYSTEM => 'System',
        };
    }

    public function isMedia(): bool
    {
        return in_array($this, [self::IMAGE, self::FILE, self::VOICE_NOTE]);
    }
}
