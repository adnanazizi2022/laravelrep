<?php

namespace App\Console\Commands;

use App\Models\AccountDeletionRun;
use App\Services\AccountDeletionProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessAccountDeletionWork extends Command
{
    protected $signature = 'account-deletion:work';

    protected $description = 'Process due account deletion and private-file cleanup work.';

    public function handle(AccountDeletionProcessor $processor): int
    {
        $processed = $processor->processDueWork();

        DB::table('account_deletion_audits')->where('expires_at', '<=', now())->delete();

        $expiredRunIds = AccountDeletionRun::query()
            ->where('status', 'completed')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereDoesntHave('fileCleanups')
            ->pluck('id');

        if ($expiredRunIds->isNotEmpty()) {
            AccountDeletionRun::query()->whereIn('id', $expiredRunIds)->delete();
        }

        $this->info(sprintf(
            'Account deletion work: %d relational runs, %d file tasks processed.',
            $processed['relational_runs'],
            $processed['file_tasks'],
        ));

        return self::SUCCESS;
    }
}
