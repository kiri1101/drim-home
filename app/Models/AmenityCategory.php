<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BumpsCatalogueCache;
use App\Models\Concerns\HasUuid;
use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'is_active'])]
class AmenityCategory extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function amenities(): HasMany
    {
        return $this->hasMany(Amenity::class);
    }

    public function catalogueCacheFamilies(): array
    {
        return [CatalogueCache::REFERENCE];
    }
}
