<?php

namespace App\Jobs;

use App\Enums\IdentityVerificationAnalysisStatus;
use App\Models\IdentityVerificationAnalysis;
use App\Models\User;
use App\Services\IdentityOcrClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class AnalyzeIdentityVerificationDocument implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $analysisId)
    {
        $this->onQueue('identity-analysis');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(IdentityOcrClient $client): void
    {
        $analysis = IdentityVerificationAnalysis::query()
            ->with('document.verificationRequest')
            ->find($this->analysisId);

        if ($analysis === null || $analysis->status === IdentityVerificationAnalysisStatus::Completed) {
            return;
        }

        try {
            DB::transaction(function () use ($analysis, $client): void {
                $userId = $analysis->document?->verificationRequest?->user_id;
                $user = $userId === null
                    ? null
                    : User::query()->whereKey($userId)->lockForUpdate()->first();

                if ($user === null || $user->isDeletionPending()) {
                    return;
                }

                $analysis->status = IdentityVerificationAnalysisStatus::Processing;
                $analysis->attempts++;
                $analysis->failure_code = null;
                $analysis->save();

                $analysis->result = $client->analyze($analysis->document);
                $analysis->status = IdentityVerificationAnalysisStatus::Completed;
                $analysis->analyzed_at = now();
                $analysis->failure_code = null;
                $analysis->save();
            }, attempts: 1);
        } catch (Throwable $exception) {
            $analysis->status = IdentityVerificationAnalysisStatus::Pending;
            $analysis->failure_code = 'ocr_service_unavailable';
            $analysis->save();

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        IdentityVerificationAnalysis::query()
            ->whereKey($this->analysisId)
            ->update([
                'status' => IdentityVerificationAnalysisStatus::Failed->value,
                'failure_code' => 'ocr_service_unavailable',
                'updated_at' => now(),
            ]);
    }
}
