<?php

namespace App\Models;

use App\Enums\IdentityVerificationOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $verification_request_id
 * @property int $admin_user_id
 * @property IdentityVerificationOutcome $decision
 * @property string|null $reason
 * @property CarbonImmutable $decided_at
 */
#[Fillable([])]
class IdentityVerificationDecision extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = 'decided_at';

    protected $table = 'identity_verification_decisions';

    protected function casts(): array
    {
        return [
            'decision' => IdentityVerificationOutcome::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Identity verification decisions are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Identity verification decisions are immutable.');
        });
    }

    /**
     * @return BelongsTo<IdentityVerificationRequest, $this>
     */
    public function verificationRequest(): BelongsTo
    {
        return $this->belongsTo(IdentityVerificationRequest::class, 'verification_request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }
}
