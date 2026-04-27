<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Models\Concerns\HasUuid;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int $country_id
 * @property string|null $username
 * @property string|null $business_name
 * @property string|null $business_mailing_address
 * @property string|null $business_phone
 * @property string|null $business_phone_code
 * @property ProfileActiveName $active_name
 * @property ProfileStatus $status
 * @property string|null $agency_name
 * @property array|null $zone_coverage
 * @property int|null $years_experience
 * @property string|null $bio
 * @property string|null $avatar_url
 * @property string $tz
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[
    Fillable([
        'country_id',
        'username',
        'business_name',
        'business_mailing_address',
        'business_phone',
        'business_phone_code',
        'active_name',
        'status',
        'agency_name',
        'zone_coverage',
        'years_experience',
        'bio',
        'avatar_url',
        'tz',
    ])
]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProfileStatus::class,
            'active_name' => ProfileActiveName::class,
            'zone_coverage' => 'array',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
