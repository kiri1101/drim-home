<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketActivityStatus;
use App\Models\Concerns\BumpsCatalogueCache;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $owner_id
 * @property int $location_id
 * @property int $property_type_id
 * @property string $title
 * @property string|null $description
 * @property int|null $bedrooms
 * @property int|null $bathrooms
 * @property int|null $toilets
 * @property string|null $size
 * @property bool $is_furnished
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[
    Fillable([
        'location_id',
        'property_type_id',
        'title',
        'description',
        'bedrooms',
        'bathrooms',
        'toilets',
        'size',
        'is_furnished',
    ])
]
class Property extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_furnished' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class);
    }

    public function marketActivities(): HasMany
    {
        return $this->hasMany(MarketActivity::class);
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    /**
     * Whether renters can see anything that depends on this property: the #102
     * freeze. `exists()` rather than a count, because the question is binary.
     * One live listing among ten freezes it exactly as much as ten do.
     */
    public function isLive(): bool
    {
        return $this->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->exists();
    }
}
