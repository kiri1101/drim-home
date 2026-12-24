<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[
    Fillable([
        'username',
        'business_name',
        'business_mailing_address',
        'business_phone',
        'business_phone_code',
        'active_name',
        'agency_name',
        'zone_coverage',
        'zone_proposals',
        'years_experience',
        'bio',
        'tz',
    ])
]
class Profile extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Profile $profile): void {
            if ($profile->referral_code === null || $profile->referral_code === '') {
                $profile->referral_code = self::generateReferralCode();
            }
        });
    }

    public static function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }

    protected function casts(): array
    {
        return [
            'status' => ProfileStatus::class,
            'active_name' => ProfileActiveName::class,
            'zone_coverage' => 'array',
            'zone_proposals' => 'array',
            'profile_completed_at' => 'datetime',
            'publishing_enabled_at' => 'datetime',
        ];
    }

    public function zones(): array
    {
        $uuids = $this->zone_coverage ?? [];

        if ($uuids === []) {
            return [];
        }

        $names = Location::query()->whereIn('uuid', $uuids)->pluck('name', 'uuid');

        $zones = [];
        foreach ($uuids as $uuid) {
            if (isset($names[$uuid])) {
                $zones[] = ['id' => $uuid, 'name' => $names[$uuid]];
            }
        }

        return $zones;
    }

    public function zoneNames(): array
    {
        return array_column($this->zones(), 'name');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function avatarMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'avatar_media_id');
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
}
