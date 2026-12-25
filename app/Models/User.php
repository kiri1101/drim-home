<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlanAudience;
use App\Enums\ProfileStatus;
use App\Enums\PublishingStatus;
use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasUuid;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

#[
    Fillable([
        'first_name',
        'last_name',
        'email',
        'phone',
        'phone_code',
        'password',
        'phone_verified_at',
        'social_provider',
        'social_provider_id',
    ])
]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

    public const SEARCH_EXPRESSION = "(first_name || ' ' || last_name || ' ' || email || ' ' || coalesce(phone, ''))";

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'social_provider' => SocialProvider::class,
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => self::normalisedEmail($value));
    }

    protected function pendingEmail(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => self::normalisedEmail($value));
    }

    private static function normalisedEmail(?string $value): ?string
    {
        return $value === null ? null : Str::lower(trim($value));
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->withTimestamps()
            ->withPivot('deleted_at');
    }

    public function twoFactorCredential(): HasOne
    {
        return $this->hasOne(TwoFactorCredential::class);
    }

    public function renterSituation(): HasOne
    {
        return $this->hasOne(RenterSituation::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    public function searchPreferences(): HasMany
    {
        return $this->hasMany(SearchPreference::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function marketActivities(): HasMany
    {
        return $this->hasMany(MarketActivity::class);
    }

    public function savedListings(): HasMany
    {
        return $this->hasMany(SavedListing::class);
    }

    public function visitsAsRenter(): HasMany
    {
        return $this->hasMany(Visit::class, 'renter_id');
    }

    public function visitsAsAgent(): HasMany
    {
        return $this->hasMany(Visit::class, 'agent_id');
    }

    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function reviewsGiven(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'agent_id');
    }

    public function trustScore(): HasOne
    {
        return $this->hasOne(TrustScore::class);
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(UserGrant::class);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $escaped = addcslashes($term, '%_\\');

        return $query->whereRaw(self::SEARCH_EXPRESSION.' ILIKE ?', ['%'.$escaped.'%']);
    }

    public function activePlan(PlanAudience $audience): ?Plan
    {
        return app(FeatureGateService::class)->effectivePlan($this, $audience);
    }

    public function latestVerification(): HasOne
    {
        return $this->hasOne(IdentityVerification::class)->latestOfMany();
    }

    public function isIdentityVerified(): bool
    {
        if ($this->relationLoaded('latestVerification')) {
            return $this->latestVerification?->status === VerificationStatus::APPROVED;
        }

        return $this->identityVerifications()->where('status', VerificationStatus::APPROVED)->exists();
    }

    public function hasIdentityUnderReview(): bool
    {
        return $this->identityVerifications()->where('status', VerificationStatus::PENDING)->exists();
    }

    public function publishingStatus(): ?PublishingStatus
    {
        if (! $this->hasRole(UserRole::Agent->value)) {
            return null;
        }

        if ($this->profile?->publishing_enabled_at !== null) {
            return PublishingStatus::ENABLED;
        }

        return $this->isIdentityVerified()
            ? PublishingStatus::SUSPENDED
            : PublishingStatus::AWAITING_IDENTITY;
    }

    public function isSuspended(): bool
    {
        return $this->profile?->status === ProfileStatus::SUSPENDED;
    }

    public function hasRole(string $role): bool
    {
        if ($this->hasExactRole($role)) {
            return true;
        }

        return $role === UserRole::Admin->value
            && $this->hasExactRole(UserRole::SuperAdmin->value);
    }

    public function actsAsAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin->value) && $this->hasConfirmedTwoFactor();
    }

    public function hasConfirmedTwoFactor(): bool
    {
        $token = $this->currentAccessToken();

        return $token instanceof PersonalAccessToken
            && $token->two_factor_confirmed_at !== null
            && Carbon::parse($token->two_factor_confirmed_at)
                ->addMinutes((int) config('auth.two_factor.confirmed_for_minutes'))
                ->isFuture();
    }

    public function hasExactRole(string $role): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $role);
        }

        return $this->roles()->where('name', $role)->exists();
    }

    public function assignRole(string $role): void
    {
        $roleModel = Role::where('name', $role)->firstOrFail();

        $this->roles()->syncWithoutDetaching([$roleModel->id]);
    }
}
