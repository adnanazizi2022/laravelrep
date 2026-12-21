<?php

namespace App\Services;

use App\Enums\IdentityVerificationOutcome;
use App\Enums\IdentityVerificationStatus;
use App\Models\IdentityVerificationDecision;
use App\Models\IdentityVerificationRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RecordIdentityVerificationDecision
{
    /**
     * @return array{request: IdentityVerificationRequest, decision: IdentityVerificationDecision}
     */
    public function execute(
        User $admin,
        IdentityVerificationRequest $verificationRequest,
        IdentityVerificationOutcome $outcome,
        ?string $reason,
    ): array {
        return DB::transaction(function () use (
            $admin,
            $verificationRequest,
            $outcome,
            $reason,
        ): array {
            $lockedAdmin = User::query()
                ->whereKey($admin->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($lockedAdmin)->authorize('admin');

            $lockedRequest = IdentityVerificationRequest::query()
                ->whereKey($verificationRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($lockedAdmin)->authorize('decide', $lockedRequest);

            $normalizedReason = is_string($reason) ? trim($reason) : null;

            if ($outcome === IdentityVerificationOutcome::Rejected
                && ($normalizedReason === null || $normalizedReason === '')) {
                throw ValidationException::withMessages([
                    'reason' => [__('validation.identity_verification.rejection_reason')],
                ]);
            }

            $decision = new IdentityVerificationDecision;
            $decision->verification_request_id = $lockedRequest->getKey();
            $decision->admin_user_id = $lockedAdmin->getKey();
            $decision->decision = $outcome;
            $decision->reason = $normalizedReason;
            $decision->decided_at = now();
            $decision->save();

            $lockedRequest->status = $outcome === IdentityVerificationOutcome::Approved
                ? IdentityVerificationStatus::Approved
                : IdentityVerificationStatus::Rejected;
            $lockedRequest->decided_at = $decision->decided_at;
            $lockedRequest->save();

            return ['request' => $lockedRequest, 'decision' => $decision];
        }, attempts: 3);
    }
}
