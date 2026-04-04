<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'amenity_category_id', 'is_active'])]
class Amenity extends Model
{
    use SoftDeletes;

    protected function casts()
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get all of the properties for the Amenity
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class);
    }
}
