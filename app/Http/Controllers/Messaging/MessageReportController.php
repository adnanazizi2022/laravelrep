<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\MessageReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageReportRequest;
use App\Models\Conversation;
use App\Models\MessageReport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MessageReportController extends Controller
{
    public function store(
        StoreMessageReportRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('view', $conversation);
        $data = $request->validated();
        $report = new MessageReport;
        $report->conversation_id = $conversation->getKey();
        $report->message_id = $data['message_id'] ?? null;
        $report->reporter_user_id = $request->user()->getKey();
        $report->reason = $data['reason'];
        $report->details = $data['details'] ?? null;
        $report->status = MessageReportStatus::Pending;

        $other = $conversation->otherParticipant($request->user());

        if ($other === null) {
            throw new AuthorizationException;
        }

        $report->reported_user_id = $other->getKey();
        Gate::authorize('create', $report);
        $report->save();

        return response()->json(['data' => ['submitted' => true]], 201);
    }
}
