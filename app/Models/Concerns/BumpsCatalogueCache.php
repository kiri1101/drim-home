<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Eloquent\Model;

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

    public function catalogueCacheFamilies(): array
    {
        return [CatalogueCache::LISTINGS];
    }
}
