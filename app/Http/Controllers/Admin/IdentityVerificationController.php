<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IdentityVerificationOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideIdentityVerificationRequest;
use App\Models\IdentityVerificationDocument;
use App\Models\IdentityVerificationRequest;
use App\Services\RecordIdentityVerificationDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class IdentityVerificationController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        $records = IdentityVerificationRequest::query()
            ->with([
                'user:id,name,email',
                'documents.analysis:id,verification_document_id,status,attempts,analyzed_at,failure_code',
            ])
            ->latest('created_at')
            ->paginate(20)
            ->through(fn (IdentityVerificationRequest $record): array => $this->adminRequestData($record));

        if (! $request->expectsJson()) {
            return Inertia::render('admin/identity-verifications/index', [
                'requests' => $records,
                'ocrEnabled' => $this->ocrEnabled(),
            ]);
        }

        return response()->json(['data' => $records]);
    }

    public function show(Request $request, IdentityVerificationRequest $verificationRequest): JsonResponse|InertiaResponse
    {
        $verificationRequest->load('user:id,name,email', 'documents.analysis', 'decision.admin:id,name');

        $data = $this->adminRequestData($verificationRequest, includeAnalysisResults: true);

        if (! $request->expectsJson()) {
            return Inertia::render('admin/identity-verifications/show', [
                'verificationRequest' => $data,
                'ocrEnabled' => $this->ocrEnabled(),
            ]);
        }

        return response()->json(['data' => $data]);
    }

    public function document(
        Request $request,
        IdentityVerificationRequest $verificationRequest,
        string $document,
    ): Response {
        Gate::authorize('viewDocument', $verificationRequest);

        $record = $verificationRequest->documents()->whereKey($document)->firstOrFail();
        Gate::authorize('viewContent', $record);

        $contents = Storage::disk('identity_documents')->get($record->storage_path);
        $extension = match ($record->mime_type) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
            default => abort(404),
        };

        $disposition = $request->boolean('preview') ? 'inline' : 'attachment';

        return response($contents, 200, [
            'Content-Type' => $record->mime_type,
            'Content-Disposition' => $disposition.'; filename="identity-document.'.$extension.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox; frame-ancestors 'self'",
        ]);
    }

    public function decide(
        DecideIdentityVerificationRequest $request,
        IdentityVerificationRequest $verificationRequest,
        RecordIdentityVerificationDecision $recorder,
    ): JsonResponse|RedirectResponse {
        $data = $request->validated();
        $result = $recorder->execute(
            $request->user(),
            $verificationRequest,
            IdentityVerificationOutcome::from($data['decision']),
            is_string($data['reason'] ?? null) ? $data['reason'] : null,
        );

        if ($request->header('X-Inertia')) {
            return redirect()->route('admin.identity-verifications.show', $result['request']);
        }

        return response()->json([
            'data' => [
                'id' => $result['request']->getKey(),
                'status' => $result['request']->status->value,
                'decided_at' => $result['request']->decided_at?->toISOString(),
            ],
            'audit' => [
                'id' => $result['decision']->getKey(),
                'admin_user_id' => $result['decision']->admin_user_id,
                'decision' => $result['decision']->decision->value,
                'reason' => $result['decision']->reason,
                'decided_at' => $result['decision']->decided_at->toISOString(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminRequestData(IdentityVerificationRequest $record, bool $includeAnalysisResults = false): array
    {
        return [
            'id' => $record->getKey(),
            'status' => $record->status->value,
            'submitted_at' => $record->submitted_at->toISOString(),
            'decided_at' => $record->decided_at?->toISOString(),
            'user' => [
                'id' => $record->user->getKey(),
                'name' => $record->user->name,
                'email' => $record->user->email,
            ],
            'documents' => array_values($record->documents->map(
                fn (IdentityVerificationDocument $document): array => [
                    'id' => (int) $document->getKey(),
                    'type' => $document->document_type->value,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                    'analysis' => $document->analysis === null ? null : [
                        'status' => $document->analysis->status->value,
                        'attempts' => $document->analysis->attempts,
                        'analyzed_at' => $document->analysis->analyzed_at?->toISOString(),
                        'failure_code' => $document->analysis->failure_code,
                        'result' => $includeAnalysisResults ? $document->analysis->result : null,
                    ],
                ],
            )->all()),
            'decision' => $record->decision === null ? null : [
                'id' => $record->decision->getKey(),
                'admin_user_id' => $record->decision->admin_user_id,
                'decision' => $record->decision->decision->value,
                'reason' => $record->decision->reason,
                'decided_at' => $record->decision->decided_at->toISOString(),
            ],
        ];
    }

    private function ocrEnabled(): bool
    {
        return (bool) config('services.identity_ocr.enabled')
            && is_string(config('services.identity_ocr.token'))
            && trim(config('services.identity_ocr.token')) !== '';
    }
}
