<?php

namespace App\Http\Controllers\Moderation;

use App\Enums\MessageReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Moderation\ReportIndexRequest;
use App\Http\Requests\Moderation\UpdateReportStatusRequest;
use App\Models\Message;
use App\Models\MessageReport;
use App\Services\UpdateMessageReportStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MessageReportManagementController extends Controller
{
    public function index(ReportIndexRequest $request): JsonResponse
    {
        $query = MessageReport::query()
            ->with([
                'reporter:id,name',
                'reportedUser:id,name',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        $status = $request->statusFilter();

        if ($status !== null) {
            $query->where('status', $status->value);
        }

        $reports = $query->paginate($request->pageSize());

        return response()->json([
            'data' => $reports->getCollection()
                ->map(fn (MessageReport $report): array => $this->summary($report))
                ->values(),
            'meta' => [
                'current_page' => $reports->currentPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
                'last_page' => $reports->lastPage(),
            ],
        ]);
    }

    public function show(MessageReport $messageReport): JsonResponse
    {
        Gate::authorize('view', $messageReport);

        $report = MessageReport::query()
            ->with([
                'reporter:id,name',
                'reportedUser:id,name',
                'latestModerationAudit',
            ])
            ->whereKey($messageReport->getKey())
            ->firstOrFail();

        $reportedMessage = $report->message_id === null
            ? null
            : Message::query()
                ->whereKey($report->message_id)
                ->where('conversation_id', $report->conversation_id)
                ->first(['id', 'conversation_id', 'body', 'created_at']);

        return response()->json([
            'data' => [
                'id' => $report->getKey(),
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $report->status->value,
                'created_at' => $report->created_at?->toISOString(),
                'reporter' => [
                    'id' => $report->reporter->getKey(),
                    'name' => $report->reporter->name,
                ],
                'reported_user' => [
                    'id' => $report->reportedUser->getKey(),
                    'name' => $report->reportedUser->name,
                ],
                'reported_message' => $reportedMessage === null ? null : [
                    'id' => $reportedMessage->getKey(),
                    'body' => $reportedMessage->body,
                    'created_at' => $reportedMessage->created_at?->toISOString(),
                ],
                'moderator_note' => $report->latestModerationAudit?->moderator_note,
            ],
        ]);
    }

    public function updateStatus(
        UpdateReportStatusRequest $request,
        MessageReport $messageReport,
        UpdateMessageReportStatus $updateStatus,
    ): JsonResponse {
        $data = $request->validated();
        $result = $updateStatus->execute(
            $request->user(),
            $messageReport,
            MessageReportStatus::from($data['status']),
            $data['moderator_note'] ?? null,
        );
        $report = $result['report'];
        $audit = $result['audit'];

        return response()->json([
            'data' => [
                'id' => $report->getKey(),
                'status' => $report->status->value,
                'moderator_note' => $audit->moderator_note,
                'updated_at' => $report->updated_at?->toISOString(),
            ],
        ]);
    }

    /**
     * @return array{id: int, reason: string, status: string, created_at: string|null, reporter: array{id: int, name: string}, reported_user: array{id: int, name: string}}
     */
    private function summary(MessageReport $report): array
    {
        return [
            'id' => $report->getKey(),
            'reason' => $report->reason,
            'status' => $report->status->value,
            'created_at' => $report->created_at?->toISOString(),
            'reporter' => [
                'id' => $report->reporter->getKey(),
                'name' => $report->reporter->name,
            ],
            'reported_user' => [
                'id' => $report->reportedUser->getKey(),
                'name' => $report->reportedUser->name,
            ],
        ];
    }
}
