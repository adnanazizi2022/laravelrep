<?php

namespace App\Models;

use App\Enums\IdentityVerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $user_id
 * @property IdentityVerificationStatus $status
 * @property int|null $active_user_id
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([])]
#[Hidden(['active_user_id'])]
class IdentityVerificationRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => IdentityVerificationStatus::class,
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<IdentityVerificationDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(IdentityVerificationDocument::class, 'verification_request_id');
    }

    /**
     * @return HasOne<IdentityVerificationDecision, $this>
     */
    public function decision(): HasOne
    {
        return $this->hasOne(IdentityVerificationDecision::class, 'verification_request_id');
    }
}
