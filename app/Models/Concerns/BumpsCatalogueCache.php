<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Empties the public catalogue cache whenever the model is written (Phase C1).
 *
 * `saved` covers creates, updates, `forceFill()->save()`, a soft-delete
 * `restore()`, and even a `save()` with nothing dirty: Eloquent fires `saved`
 * for a clean model too. That is why PropertyService's amenity `sync()` needs
 * no bump of its own. `deleted` covers deletes, soft or not.
 *
 * Bulk query-builder statements fire no events, which is why the two bulk
 * paths, the suspension archive and the take-down to draft, bump explicitly.
 *
 * @mixin Model
 */
trait BumpsCatalogueCache
{
    public static function bootBumpsCatalogueCache(): void
    {
        $bump = static function (Model $model): void {
            $catalogue = app(CatalogueCache::class);

            foreach ($model->catalogueCacheFamilies() as $family) {
                $catalogue->bump($family);
            }
        };

        static::saved($bump);
        static::deleted($bump);
    }

    /**
     * The cache families this model's rows appear in.
     *
     * @return list<string>
     */
    public function catalogueCacheFamilies(): array
    {
        return [CatalogueCache::LISTINGS];
    }
}
