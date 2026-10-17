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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property string $mediable_type
 * @property int $mediable_id
 * @property MediaType $type
 * @property string $url
 * @property string|null $mime_type
 * @property int|null $size
 * @property string|null $alt_text
 * @property bool $is_primary
 * @property int $order
 * @property Carbon|null $processed_at
 * @property string|null $perceptual_hash 64-bit dHash, hex; compared by Hamming distance, never equality
 * @property float|null $sharpness variance of the Laplacian; unitless, content-dependent
 * @property Carbon|null $concealed_at when derivatives were pulled off the public disk (#113)
 * @property int|null $width
 * @property int|null $height
 * @property string|null $original_path where the metadata-free archival copy lives on the private disk
 * @property string|null $exif_lat GPS lifted out of EXIF before it was stripped (#114); never a public signal
 * @property string|null $exif_long
 * @property Carbon|null $exif_captured_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'is_primary' => 'boolean',
            'processed_at' => 'datetime',
            'concealed_at' => 'datetime',
            'exif_captured_at' => 'datetime',
            'sharpness' => 'float',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * Whether this row has been through {@see MediaPipeline}.
     * Video is never processed, so it is never "processed" either.
     */
    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }

    /**
     * Whether this row shares the demo photo pool's files instead of owning
     * its own derivatives (Phase C1). Shared files must never be moved or
     * deleted through one row.
     */
    public function isPooled(): bool
    {
        return $this->pool_key !== null;
    }

    /**
     * Ladder rungs that actually exist for this image.
     *
     * Derived rather than stored: the pipeline skips any rung wider than the
     * source, so "which files exist" is a function of the source width and the
     * configured ladder. Storing it would be a second source of truth to keep in
     * step every time the ladder changes.
     *
     * @return list<int>
     */
    public function availableWidths(): array
    {
        // A concealed row must advertise nothing: returning URLs that 404 is
        // worse than returning none (#113).
        if (! $this->isProcessed() || $this->width === null || $this->concealed_at !== null) {
            return [];
        }

        /** @var list<int> $ladder */
        $ladder = array_values((array) config('media.widths'));
        $fitting = array_values(array_filter($ladder, fn (int $w): bool => $w <= $this->width));

        // A source narrower than every rung still gets the smallest one, written
        // at its own size, so it has something to serve.
        return $fitting !== [] ? $fitting : [min($ladder)];
    }

    /**
     * Public URLs for every variant, keyed "{width}.{format}".
     *
     * @return array<string, string>
     */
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
