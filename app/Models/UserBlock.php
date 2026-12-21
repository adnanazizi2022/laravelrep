<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([])]
class UserBlock extends Model
{
    /**
     * @param  Builder<UserBlock>  $query
     * @return Builder<UserBlock>
     */
    public function scopeBetween(Builder $query, int $firstUserId, int $secondUserId): Builder
    {
        return $query->where(function (Builder $query) use ($firstUserId, $secondUserId): void {
            $query->where(function (Builder $query) use ($firstUserId, $secondUserId): void {
                $query->where('blocker_user_id', $firstUserId)
                    ->where('blocked_user_id', $secondUserId);
            })->orWhere(function (Builder $query) use ($firstUserId, $secondUserId): void {
                $query->where('blocker_user_id', $secondUserId)
                    ->where('blocked_user_id', $firstUserId);
            });
        });
    }

    /**
     * @param  Builder<UserBlock>  $query
     * @return Builder<UserBlock>
     */
    public function scopeOtherUserIdsFor(Builder $query, int $userId): Builder
    {
        return $query
            ->where(function (Builder $query) use ($userId): void {
                $query->where('blocker_user_id', $userId)
                    ->orWhere('blocked_user_id', $userId);
            })
            ->selectRaw(
                'CASE WHEN blocker_user_id = ? THEN blocked_user_id ELSE blocker_user_id END',
                [$userId],
            );
    }

    public static function blocksEitherWay(int $firstUserId, int $secondUserId): bool
    {
        return static::query()
            ->between($firstUserId, $secondUserId)
            ->exists();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id');
    }
}
