<?php

namespace App\Models;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use RuntimeException;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property string $locale
 * @property Carbon|null $email_verified_at
 * @property CarbonImmutable|null $deletion_started_at
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $suspension_expires_at
 * @property string|null $suspension_reason
 * @property int|null $suspended_by
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public bool $deferProfilePhotoCleanup = false;

    protected static function booted(): void
    {
        static::deleting(static function (User $user): void {
            if (! $user->deferProfilePhotoCleanup) {
                throw new RuntimeException('Users must be deleted through the account deletion workflow.');
            }
        });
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
            'deletion_started_at' => 'immutable_datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'suspended_at' => 'immutable_datetime',
            'suspension_expires_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Whether this user's suspension is currently in effect.
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null
            && ($this->suspension_expires_at === null || $this->suspension_expires_at->isFuture());
    }

    public function isDeletionPending(): bool
    {
        return $this->deletion_started_at !== null;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeNotSuspended(Builder $query): Builder
    {
        $now = Carbon::now();

        return $query->whereNull('deletion_started_at')
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('suspended_at')
                    ->orWhere(function (Builder $query) use ($now): void {
                        $query->whereNotNull('suspension_expires_at')
                            ->where('suspension_expires_at', '<=', $now);
                    });
            });
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * @return HasMany<ProfilePhoto, $this>
     */
    public function profilePhotos(): HasMany
    {
        return $this->hasMany(ProfilePhoto::class);
    }

    /**
     * @return HasMany<IdentityVerificationRequest, $this>
     */
    public function identityVerificationRequests(): HasMany
    {
        return $this->hasMany(IdentityVerificationRequest::class);
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * @return BelongsToMany<Conversation, $this, ConversationParticipant>
     */
    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->using(ConversationParticipant::class)
            ->withPivot(['id', 'archived_at', 'last_read_message_id'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_user_id');
    }

    /**
     * @return HasMany<UserBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocker_user_id');
    }

    /**
     * @return HasMany<UserBlock, $this>
     */
    public function blockedBy(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocked_user_id');
    }

    /**
     * @return HasMany<MessageReport, $this>
     */
    public function filedMessageReports(): HasMany
    {
        return $this->hasMany(MessageReport::class, 'reporter_user_id');
    }

    /**
     * @return HasMany<MessageReport, $this>
     */
    public function receivedMessageReports(): HasMany
    {
        return $this->hasMany(MessageReport::class, 'reported_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function suspendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function suspensionsIssued(): HasMany
    {
        return $this->hasMany(User::class, 'suspended_by');
    }

    /**
     * @return HasMany<AdminActionAudit, $this>
     */
    public function adminActionsPerformed(): HasMany
    {
        return $this->hasMany(AdminActionAudit::class, 'actor_admin_id');
    }

    /**
     * @return HasMany<AdminActionAudit, $this>
     */
    public function adminActionAuditsReceived(): HasMany
    {
        return $this->hasMany(AdminActionAudit::class, 'target_user_id');
    }
}
