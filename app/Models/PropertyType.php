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

#[Fillable(['name', 'description'])]
class PropertyType extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid, SoftDeletes;

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function catalogueCacheFamilies(): array
    {
        return [CatalogueCache::REFERENCE, CatalogueCache::LISTINGS];
    }
}
