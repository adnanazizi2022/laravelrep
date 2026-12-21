<?php

namespace App\Services;

use App\Enums\MessageReportStatus;
use App\Models\MessageReport;
use App\Models\MessageReportAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateMessageReportStatus
{
    /**
     * @return array{report: MessageReport, audit: MessageReportAudit}
     */
    public function execute(
        User $moderator,
        MessageReport $report,
        MessageReportStatus $status,
        ?string $note,
    ): array {
        return DB::transaction(function () use ($moderator, $report, $status, $note): array {
            $lockedReport = MessageReport::query()
                ->lockForUpdate()
                ->whereKey($report->getKey())
                ->firstOrFail();

            Gate::forUser($moderator)->authorize('update', $lockedReport);

            $previousStatus = $lockedReport->status;

            if (! $previousStatus->canTransitionTo($status)) {
                throw ValidationException::withMessages([
                    'status' => ['The requested report status transition is not allowed.'],
                ]);
            }

            $lockedReport->status = $status;
            $lockedReport->save();

            $audit = new MessageReportAudit;
            $audit->message_report_id = $lockedReport->getKey();
            $audit->moderator_user_id = $moderator->getKey();
            $audit->previous_status = $previousStatus;
            $audit->new_status = $status;
            $audit->moderator_note = $note;
            $audit->save();
            $lockedReport->refresh();

            return ['report' => $lockedReport, 'audit' => $audit];
        });
    }
}
