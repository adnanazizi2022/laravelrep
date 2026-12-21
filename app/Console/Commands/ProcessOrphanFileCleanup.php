<?php

namespace App\Console\Commands;

use App\Services\OrphanFileCleanupProcessor;
use Illuminate\Console\Command;

class ProcessOrphanFileCleanup extends Command
{
    protected $signature = 'orphan-file-cleanup:work';

    protected $description = 'Process due orphan private-file cleanup tasks.';

    public function handle(OrphanFileCleanupProcessor $processor): int
    {
        $result = $processor->processDueTasks();

        $this->info(sprintf(
            'Orphan file cleanup: %d processed, %d completed, %d failed, %d in manual review.',
            $result['processed'],
            $result['completed'],
            $result['failed'],
            $result['manual_review'],
        ));

        return self::SUCCESS;
    }
}
