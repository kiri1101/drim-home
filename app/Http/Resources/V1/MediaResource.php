<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Media
 */
class MediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'type' => $this->type->value,

            /*
             * For a processed image `url` is the original upload, which the
             * pipeline deletes once the derivatives exist — it points at nothing,
             * and only `variants` are servable. It stays a key (null, not
             * omitted) so a typed client sees `string | null` either way. A
             * video, or an image still waiting for the queue, keeps its real,
             * servable file.
             */
            'url' => $this->isProcessed() ? null : $this->url,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'alt_text' => $this->alt_text,
            'is_primary' => $this->is_primary,
            'order' => $this->order,

            /*
             * Derivatives, keyed "{width}.{format}" — the client builds a srcset
             * from these rather than being handed one, because the right widths
             * depend on where the image is rendered and only the client knows
             * that. An unprocessed row returns an empty map, which is the honest
             * answer while the queue catches up.
             */
            'variants' => $this->variantUrls(),

            /*
             * Intrinsic dimensions, so the feed can reserve the right space
             * before the image loads. Without them a masonry layout reflows as
             * every tile arrives, which is the single worst thing a photo feed
             * can do on a slow connection.
             */
            'width' => $this->width,
            'height' => $this->height,

            // Deliberately absent: exif_lat / exif_long. They are a review
            // signal for admins, never a public field (#114).
        ];
    }
}
