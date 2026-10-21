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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
 * @property list<string>|null $zone_coverage uuids of the neighbourhoods the agent works in (#167)
 * @property list<string>|null $zone_proposals areas the agent named that the list lacks, for an admin to add
 * @property int|null $years_experience
 * @property Carbon|null $publishing_enabled_at when this agent was cleared to publish; null means they cannot. Never mass-assignable (SEC-11)
 * @property string|null $bio
 * @property int|null $avatar_media_id the uploaded avatar; never mass-assignable, it is set by the upload endpoint (#135)
 * @property Carbon|null $profile_completed_at
 * @property string $tz
 * @property string $referral_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
/**
 * `status`, `country_id` and `referral_code` are deliberately absent from the
 * mass-assignable set (audit SEC-11). `status` drives suspension via
 * EnsureActiveAccount / User::isSuspended and `country_id` drives the listing
 * geo-fence, so neither may be reachable from request-shaped input — relying on
 * a form request to omit them leaves no guard for any future path that fills a
 * Profile with less-filtered data. Both are written server-side only:
 * UserModerationService (suspend/reactivate) and the two registration flows,
 * each via an explicit force-write.
 */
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
    /** @use HasFactory<ProfileFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Profile $profile): void {
            if ($profile->referral_code === null || $profile->referral_code === '') {
                $profile->referral_code = self::generateReferralCode();
            }
        });
    }

    /**
     * Generate a unique 8-character upper-case referral code. The 36^8 keyspace
     * (~2.8 trillion) makes collisions vanishingly rare; the database-side
     * unique index turns any clash into a retry.
     */
    public static function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }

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
            'zone_proposals' => 'array',
            'profile_completed_at' => 'datetime',
            'publishing_enabled_at' => 'datetime',
        ];
    }

    /**
     * The neighbourhoods in `zone_coverage`, as `{id, name}`, in the order the
     * agent picked them, in one query. One an admin has since removed is left
     * out rather than shown under a name that no longer exists.
     *
     * @return list<array{id: string, name: string}>
     */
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

    /**
     * The names of the agent's neighbourhoods: what the public sees.
     *
     * @return list<string>
     */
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

    /**
     * The uploaded avatar (#135). A belongsTo rather than "the profile's one
     * media row", so replacing it is a single write and the old row can go.
     */
    public function avatarMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'avatar_media_id');
    }

    /**
     * Media attached to this profile. Today that is only the avatar; the
     * relation exists so uploads use the same morph as every other upload.
     */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
}
