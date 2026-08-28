<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlanAudience;
use App\Enums\ProfileStatus;
use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasUuid;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\Subscription\FeatureGateService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $uuid
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $phone
 * @property string|null $phone_code
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $phone_verified_at
 * @property string|null $password
 * @property SocialProvider|null $social_provider
 * @property string|null $social_provider_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property string|null $pending_email an address awaiting confirmation; never mass-assignable, since it becomes the login identity
 */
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
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

    /**
     * Send the verification link.
     *
     * Overridden so the mail goes through our own queued notification rather than
     * the framework's, which builds a link to a `verification.verify` web route
     * this API does not have. See {@see VerifyEmailNotification} for why the link
     * targets the API directly instead of the SPA.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /**
     * Send the password-reset link.
     *
     * Overridden so it goes through our own queued, SPA-targeted notification
     * rather than the framework's, which builds a link to a `password.reset` web
     * route this API does not have.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'social_provider' => SocialProvider::class,
        ];
    }

    /**
     * Get the user's profile.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Get the roles assigned to this user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->withTimestamps()
            ->withPivot('deleted_at');
    }

    /**
     * Get the user's renter situation.
     */
    public function renterSituation(): HasOne
    {
        return $this->hasOne(RenterSituation::class);
    }

    /**
     * Get the user's notification preferences (per-type mute overrides).
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    /**
     * Get the user's search preferences.
     */
    public function searchPreferences(): HasMany
    {
        return $this->hasMany(SearchPreference::class);
    }

    /**
     * Get the properties owned by this user.
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    /**
     * Get the market activities (listings) created by this user.
     */
    /**
     * Browsers this user has enabled notifications on (#115).
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function marketActivities(): HasMany
    {
        return $this->hasMany(MarketActivity::class);
    }

    /**
     * Get the user's saved listings.
     */
    public function savedListings(): HasMany
    {
        return $this->hasMany(SavedListing::class);
    }

    /**
     * Get visits where this user is the renter.
     */
    public function visitsAsRenter(): HasMany
    {
        return $this->hasMany(Visit::class, 'renter_id');
    }

    /**
     * Get visits where this user is the agent.
     */
    public function visitsAsAgent(): HasMany
    {
        return $this->hasMany(Visit::class, 'agent_id');
    }

    /**
     * Get conversations the user participates in.
     */
    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * Get messages sent by this user.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Get reviews written by this user (as renter).
     */
    public function reviewsGiven(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    /**
     * Get reviews received by this user (as agent).
     */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'agent_id');
    }

    /**
     * Get the user's trust score.
     */
    public function trustScore(): HasOne
    {
        return $this->hasOne(TrustScore::class);
    }

    /**
     * Get the user's identity verifications.
     */
    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    /**
     * Get the user's subscription history (paid plans only).
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    /**
     * Get all promotional grants issued to this user (any source).
     */
    public function grants(): HasMany
    {
        return $this->hasMany(UserGrant::class);
    }

    /**
     * Highest-tier plan currently granting access in the given audience.
     * Includes the soft-paywall grace window after a subscription or grant
     * expires; the caller distinguishes grace via FeatureGateService
     * ::isInGracePeriod(). Returns null only when the user has never had a
     * plan in this audience (or every prior record has aged out of grace).
     * Resolution lives in FeatureGateService so per-request caching applies.
     */
    public function activePlan(PlanAudience $audience): ?Plan
    {
        return app(FeatureGateService::class)->effectivePlan($this, $audience);
    }

    /**
     * Get the user's latest identity verification.
     */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(IdentityVerification::class)->latestOfMany();
    }

    /**
     * Check if the user has an approved identity verification.
     */
    public function isIdentityVerified(): bool
    {
        if ($this->relationLoaded('latestVerification')) {
            return $this->latestVerification?->status === VerificationStatus::APPROVED;
        }

        return $this->identityVerifications()->where('status', VerificationStatus::APPROVED)->exists();
    }

    /**
     * Whether the account has been administratively suspended. Drives the
     * EnsureActiveAccount gate — a suspended user is locked out of every
     * authenticated route regardless of token state.
     */
    public function isSuspended(): bool
    {
        return $this->profile?->status === ProfileStatus::SUSPENDED;
    }

    /**
     * Check if the user has the given role.
     */
    /**
     * Whether the user holds this role, **or a role that subsumes it**.
     *
     * SuperAdmin satisfies Admin. Implemented here rather than by granting the
     * account both roles, because `EnsureRole` delegates to this method and every
     * policy calls it — so one change covers all 11 admin route groups and every
     * gate, with no route edits. Holding both roles would also be fragile: strip
     * the admin role from the owner's account and their access to the admin API
     * silently disappears.
     *
     * Use {@see self::hasExactRole()} where the distinction matters — notably the
     * last-administrator guard, which must count real admins and not the owner.
     */
    public function hasRole(string $role): bool
    {
        if ($this->hasExactRole($role)) {
            return true;
        }

        return $role === UserRole::Admin->value
            && $this->hasExactRole(UserRole::SuperAdmin->value);
    }

    /**
     * Whether the user literally holds this role, ignoring the hierarchy.
     */
    public function hasExactRole(string $role): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $role);
        }

        return $this->roles()->where('name', $role)->exists();
    }

    /**
     * Assign a role to the user by name.
     */
    public function assignRole(string $role): void
    {
        $roleModel = Role::where('name', $role)->firstOrFail();

        $this->roles()->syncWithoutDetaching([$roleModel->id]);
    }
}
