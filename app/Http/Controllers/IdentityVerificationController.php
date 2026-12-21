<?php

namespace App\Http\Controllers;

use App\Enums\IdentityVerificationStatus;
use App\Http\Requests\StoreIdentityVerificationRequest;
use App\Models\IdentityVerificationDocument;
use App\Models\IdentityVerificationRequest as IdentityVerificationRecord;
use App\Services\SubmitIdentityVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class IdentityVerificationController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        $records = IdentityVerificationRecord::query()
            ->where('user_id', $request->user()->getKey())
            ->with('documents', 'decision:id,verification_request_id,reason')
            ->latest('created_at')
            ->paginate(15)
            ->through(fn (IdentityVerificationRecord $record): array => $this->userRequestData($record));

        if (! $request->expectsJson()) {
            return Inertia::render('identity-verification/index', [
                'requests' => $records,
            ]);
        }

        return response()->json(['data' => $records]);
    }

    public function store(
        StoreIdentityVerificationRequest $request,
        SubmitIdentityVerification $submission,
    ): JsonResponse|RedirectResponse {
        $record = $submission->execute($request->user(), $request->documentData());

        if ($request->header('X-Inertia')) {
            return redirect()->route('identity-verifications.index');
        }

        return response()->json(['data' => $this->userRequestData($record)], 201);
    }

    public function show(Request $request, IdentityVerificationRecord $verificationRequest): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $verificationRequest);

        if ($verificationRequest->user_id !== $request->user()->getKey()) {
            abort(403);
        }

        $verificationRequest->load('documents', 'decision:id,verification_request_id,reason');

        foreach ($verificationRequest->documents as $document) {
            Gate::authorize('viewMetadata', $document);
        }

        $data = $this->userRequestData($verificationRequest);

        if (! $request->expectsJson()) {
            return Inertia::render('identity-verification/show', [
                'verificationRequest' => $data,
            ]);
        }

        return response()->json(['data' => $data]);
    }

    /**
     * @return array{id: int, status: string, submitted_at: string|null, decided_at: string|null, rejection_reason: string|null, documents: list<array{id: int, type: string, mime_type: string, size_bytes: int}>}
     */
    private function userRequestData(IdentityVerificationRecord $record): array
    {
        return [
            'id' => $record->getKey(),
            'status' => $record->status->value,
            'submitted_at' => $record->submitted_at->toISOString(),
            'decided_at' => $record->decided_at?->toISOString(),
            'rejection_reason' => $record->status === IdentityVerificationStatus::Rejected
                ? $record->decision?->reason
                : null,
            'documents' => array_values($record->documents->map(
                fn (IdentityVerificationDocument $document): array => [
                    'id' => (int) $document->getKey(),
                    'type' => $document->document_type->value,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                ],
            )->all()),
        ];
    }
}
