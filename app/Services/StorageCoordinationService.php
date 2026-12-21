<?php

namespace App\Services;

use App\Models\StorageCoordination;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class StorageCoordinationService
{
    /**
     * Lock contract: owner paths use User -> Coordination -> Orphan -> Account cleanup -> Run.
     * Ownerless paths use Coordination -> Orphan and never acquire User afterwards.
     * Coordination is held only in the surrounding DB transaction; storage I/O is external.
     */
    /** Caller must already hold User when the operation is owner-scoped. */
    public function lock(): StorageCoordination
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Storage coordination must be locked inside a database transaction.');
        }

        return StorageCoordination::query()->whereKey(1)->lockForUpdate()->firstOrFail();
    }
}
