<?php

namespace App\Console\Commands;

use App\Services\OrphanFileReconciliationService;
use Illuminate\Console\Command;

class ReconcileOrphanFiles extends Command
{
    protected $signature = 'orphan-file-cleanup:reconcile';

    protected $description = 'Register old unreferenced private uploads for orphan cleanup.';

    public function handle(OrphanFileReconciliationService $reconciliation): int
    {
        $results = $reconciliation->reconcile();
        $hasErrors = false;

        foreach ($results as $disk => $result) {
            $this->info(sprintf(
                '%s: status=%s scanned=%d queued=%d referenced=%d existing=%d recent=%d',
                $disk,
                $result['status'],
                $result['scanned'],
                $result['queued'],
                $result['referenced'],
                $result['existing'],
                $result['recent'],
            ));

            $hasErrors = $hasErrors || $result['status'] !== 'ok';
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }
}
