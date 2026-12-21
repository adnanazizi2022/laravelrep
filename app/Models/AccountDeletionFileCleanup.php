<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([])]
class AccountDeletionFileCleanup extends Model
{
    protected $table = 'account_deletion_file_cleanups';

    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'immutable_datetime',
            'lease_expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AccountDeletionRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AccountDeletionRun::class, 'deletion_run_id');
    }
}
