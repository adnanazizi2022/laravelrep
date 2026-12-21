<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

/**
 * Application-level immutability only; direct SQL or query-builder writes bypass
 * the Eloquent update/delete guards.
 *
 * @property int $id
 * @property int $actor_admin_id
 * @property int $target_user_id
 * @property string $action
 * @property string $reason
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property Carbon|null $created_at
 * @property-read User $actorAdmin
 * @property-read User $target
 */
#[Fillable([])]
class AdminActionAudit extends Model
{
    /**
     * @var list<string>
     */
    private const AUDITABLE_SNAPSHOT_FIELDS = [
        'name',
        'email',
        'email_verified_at',
        'role',
        'gender',
        'city',
        'country',
        'suspended_at',
        'suspension_expires_at',
        'suspension_reason',
        'suspended_by',
    ];

    public const UPDATED_AT = null;

    public const CREATED_AT = 'created_at';

    protected $table = 'admin_action_audits';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (AdminActionAudit $audit): void {
            $audit->assertSnapshotFieldsAreAllowed();
        });

        static::updating(static function (): never {
            throw new LogicException('Admin action audit entries are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Admin action audit entries are immutable.');
        });
    }

    private function assertSnapshotFieldsAreAllowed(): void
    {
        foreach ([$this->old_values, $this->new_values] as $snapshot) {
            if ($snapshot === null) {
                continue;
            }

            foreach ($snapshot as $field => $value) {
                if (! in_array($field, self::AUDITABLE_SNAPSHOT_FIELDS, true)
                    || (! is_scalar($value) && $value !== null)) {
                    throw new InvalidArgumentException(
                        'Admin action audit snapshots may contain scalar suspension fields only.',
                    );
                }
            }
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_admin_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
