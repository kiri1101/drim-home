<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MediaType;
use App\Models\Concerns\BumpsCatalogueCache;
use App\Models\Concerns\HasUuid;
use App\Services\Media\MediaPipeline;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

#[
    Fillable([
        'mediable_type',
        'mediable_id',
        'type',
        'url',
        'mime_type',
        'size',
        'alt_text',
        'is_primary',
        'order',
    ])
]
class Media extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid;

    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'is_primary' => 'boolean',
            'processed_at' => 'datetime',
            'processing_failed_at' => 'datetime',
            'concealed_at' => 'datetime',
            'files_pending_since' => 'datetime',
            'exif_captured_at' => 'datetime',
            'sharpness' => 'float',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }

    public function isPooled(): bool
    {
        return $this->pool_key !== null;
    }

    public function availableWidths(): array
    {
        return $this->concealed_at === null ? $this->fittingWidths() : [];
    }

    public function fittingWidths(): array
    {
        if (! $this->isProcessed() || $this->width === null) {
            return [];
        }

        $ladder = array_values((array) config('media.widths'));
        $fitting = array_values(array_filter($ladder, fn (int $w): bool => $w <= $this->width));

        return $fitting !== [] ? $fitting : [min($ladder)];
    }

    public function variantUrls(): array
    {
        $disk = Storage::disk(config('media.disks.derivatives'));
        $urls = [];

        foreach ($this->availableWidths() as $width) {
            foreach ((array) config('media.formats') as $format) {
                $urls["{$width}.{$format}"] = $disk->url(MediaPipeline::variantPath($this, $width, $format));
            }
        }

        return $urls;
    }

    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }
}
