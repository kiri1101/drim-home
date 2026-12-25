<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketActivityStatus;
use App\Enums\MediaType;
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

    public function photosOnTheirWay(): MorphMany
    {
        return $this->media()
            ->where('type', MediaType::IMAGE)
            ->whereNotNull('concealed_at')
            ->whereNotNull('files_pending_since');
    }

    public static function lockAllOwnedBy(int $ownerId): void
    {
        self::query()->where('owner_id', $ownerId)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    public function isLive(): bool
    {
        return $this->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->exists();
    }
}
