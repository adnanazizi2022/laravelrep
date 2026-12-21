<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property int $id @property int|null $user_id @property string $status */
#[Fillable([])]
class AccountDeletionRun extends Model
{
    protected $table = 'account_deletion_runs';

    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'immutable_datetime',
            'relational_deleted_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AccountDeletionFileCleanup, $this> */
    public function fileCleanups(): HasMany
    {
        return $this->hasMany(AccountDeletionFileCleanup::class, 'deletion_run_id');
    }
}
