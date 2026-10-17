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
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'description'])]
class PropertyType extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid, SoftDeletes;

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /**
     * Reference data, whose name also appears inside every listing payload.
     *
     * @return list<string>
     */
    public function catalogueCacheFamilies(): array
    {
        return [CatalogueCache::REFERENCE, CatalogueCache::LISTINGS];
    }
}
