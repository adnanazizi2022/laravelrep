<?php

namespace App\Models;

use App\Enums\FamilyInvitationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_user_id
 * @property int|null $invited_user_id
 * @property string|null $invited_email
 * @property string $relationship_type
 * @property FamilyInvitationStatus $status
 * @property array<int, string> $permissions
 * @property Carbon|null $responded_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([])]
class FamilyInvitation extends Model
{
    protected function casts(): array
    {
        return [
            'status' => FamilyInvitationStatus::class,
            'permissions' => 'array',
            'responded_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }
}
