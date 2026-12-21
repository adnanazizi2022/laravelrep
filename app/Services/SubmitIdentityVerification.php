<?php

namespace App\Services;

use App\Enums\IdentityDocumentType;
use App\Enums\IdentityVerificationAnalysisStatus;
use App\Enums\IdentityVerificationStatus;
use App\Jobs\AnalyzeIdentityVerificationDocument;
use App\Models\IdentityVerificationAnalysis;
use App\Models\IdentityVerificationDocument;
use App\Models\IdentityVerificationRequest;
use App\Models\User;
use App\Support\IdentityDocumentFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SubmitIdentityVerification
{
    /**
     * @param  list<array{type: string, file: UploadedFile}>  $documents
     */
    public function execute(User $user, array $documents): IdentityVerificationRequest
    {
        $prepared = [];
        $reservations = [];
        $disk = Storage::disk('identity_documents');
        $orphanCleanup = app(OrphanFileCleanupService::class);
        $ocrEnabled = (bool) config('services.identity_ocr.enabled')
            && is_string(config('services.identity_ocr.token'))
            && trim(config('services.identity_ocr.token')) !== '';

        try {
            [$prepared, $reservations] = DB::transaction(function () use ($user, $documents, $orphanCleanup): array {
                $prepared = [];
                $reservations = [];
                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                Gate::forUser($lockedUser)->authorize('create', IdentityVerificationRequest::class);

                foreach ($documents as $document) {
                    $type = IdentityDocumentType::tryFrom($document['type']);
                    $file = $document['file'];
                    $fileInfo = IdentityDocumentFile::inspect($file);
                    $size = $file->getSize();

                    if ($type === null || $fileInfo === null || ! is_int($size)) {
                        throw ValidationException::withMessages([
                            'documents' => [__('validation.identity_verification.invalid_document')],
                        ]);
                    }

                    $path = Str::uuid().'.'.$fileInfo['extension'];
                    $prepared[] = [
                        'path' => $path,
                        'type' => $type,
                        'mime' => $fileInfo['mime_type'],
                        'size' => $size,
                        'file' => $file,
                    ];
                }

                $reservationData = $prepared;
                usort($reservationData, fn (array $left, array $right): int => strcmp($left['path'], $right['path']));
                foreach ($reservationData as $documentData) {
                    $token = $orphanCleanup->reserveUpload('identity_documents', $documentData['path'], (int) $lockedUser->getKey());
                    if ($token === null) {
                        throw new RuntimeException('An identity document upload could not be registered.');
                    }

                    $reservations[] = ['path' => $documentData['path'], 'token' => $token];
                }

                return [$prepared, $reservations];
            }, attempts: 3);

            // Upload bytes only after each path has a durable reservation, and
            // outside the DB transaction so a crash leaves reconciliation data.
            foreach ($prepared as $documentData) {
                app(StorageInventoryService::class)->assertStorageHealthy('identity_documents');
                if (! $disk->put($documentData['path'], $documentData['file']->getContent(), ['visibility' => 'private'])) {
                    throw new RuntimeException('An identity document could not be stored privately.');
                }
                app(StorageInventoryService::class)->assertStorageHealthy('identity_documents', $documentData['path']);
            }

            return DB::transaction(function () use ($user, $prepared, $reservations, $ocrEnabled, $orphanCleanup): IdentityVerificationRequest {
                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                Gate::forUser($lockedUser)->authorize('create', IdentityVerificationRequest::class);

                $hasActiveRequest = IdentityVerificationRequest::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereIn('status', [
                        IdentityVerificationStatus::Submitted->value,
                        IdentityVerificationStatus::UnderReview->value,
                    ])
                    ->exists();

                if ($hasActiveRequest) {
                    throw ValidationException::withMessages([
                        'documents' => [__('validation.identity_verification.active_request')],
                    ]);
                }

                foreach ($reservations as $reservation) {
                    if (! $orphanCleanup->completeReservation(
                        'identity_documents',
                        $reservation['path'],
                        $reservation['token'],
                        (int) $lockedUser->getKey(),
                    )) {
                        throw new RuntimeException('An identity document upload registration was lost.');
                    }
                }

                $request = new IdentityVerificationRequest;
                $request->user_id = $lockedUser->getKey();
                $request->status = IdentityVerificationStatus::Submitted;
                $request->submitted_at = now();
                $request->save();

                foreach ($prepared as $documentData) {
                    $document = new IdentityVerificationDocument;
                    $document->verification_request_id = $request->getKey();
                    $document->document_type = $documentData['type'];
                    $document->storage_path = $documentData['path'];
                    $document->mime_type = $documentData['mime'];
                    $document->size_bytes = $documentData['size'];
                    $document->save();

                    if ($ocrEnabled) {
                        $analysis = new IdentityVerificationAnalysis;
                        $analysis->verification_document_id = $document->getKey();
                        $analysis->status = IdentityVerificationAnalysisStatus::Pending;
                        $analysis->save();

                        AnalyzeIdentityVerificationDocument::dispatch($analysis->getKey())->afterCommit();
                    }
                }

                return $request->load('documents');
            }, attempts: 3);
        } catch (Throwable $exception) {
            foreach ($reservations as $reservation) {
                $orphanCleanup->activateReservation(
                    'identity_documents',
                    $reservation['path'],
                    $reservation['token'],
                    (int) $user->getKey(),
                );
            }

            throw $exception;
        }
    }
}
