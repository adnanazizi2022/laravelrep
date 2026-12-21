<?php

namespace App\Services;

use App\Enums\PhotoAccessStatus;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProfilePhotoAccessService
{
    public function __construct(
        private readonly ProfileEligibility $eligibility,
    ) {}

    public function request(User $requester, User $owner): ProfilePhotoAccessRequest
    {
        if ($requester->is($owner)) {
            throw ValidationException::withMessages([
                'photo_access' => [__('validation.profile_photos.self_request')],
            ]);
        }

        return DB::transaction(function () use ($requester, $owner): ProfilePhotoAccessRequest {
            $lockedUsers = User::query()
                ->whereIn('id', [$requester->getKey(), $owner->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedRequester = $lockedUsers->firstWhere('id', $requester->getKey());
            $lockedOwner = $lockedUsers->firstWhere('id', $owner->getKey());

            if (! $lockedRequester instanceof User || ! $lockedOwner instanceof User) {
                abort(404);
            }

            if ($lockedRequester->isSuspended() || $lockedOwner->isSuspended()
                || $lockedRequester->isDeletionPending() || $lockedOwner->isDeletionPending()) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.suspended')],
                ]);
            }

            if (UserBlock::blocksEitherWay(
                (int) $lockedRequester->getKey(),
                (int) $lockedOwner->getKey(),
            )) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.blocked')],
                ]);
            }

            if (! $this->eligibility->isEligible($lockedRequester)) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.requester_ineligible')],
                ]);
            }

            if (! $this->eligibility->isEligible($lockedOwner)) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.owner_ineligible')],
                ]);
            }

            $accessRequest = ProfilePhotoAccessRequest::query()
                ->where('owner_user_id', $owner->getKey())
                ->where('requester_user_id', $requester->getKey())
                ->lockForUpdate()
                ->first();

            if ($accessRequest === null) {
                $accessRequest = new ProfilePhotoAccessRequest;
                $accessRequest->owner_user_id = $lockedOwner->getKey();
                $accessRequest->requester_user_id = $lockedRequester->getKey();
            } elseif (in_array($accessRequest->status, [
                PhotoAccessStatus::Pending,
                PhotoAccessStatus::Approved,
            ], true)) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.duplicate_request')],
                ]);
            }

            $accessRequest->status = PhotoAccessStatus::Pending;
            $accessRequest->responded_at = null;
            $accessRequest->revoked_at = null;
            $accessRequest->save();

            return $accessRequest;
        }, attempts: 3);
    }

    public function respond(
        User $owner,
        ProfilePhotoAccessRequest $accessRequest,
        PhotoAccessStatus $status,
    ): ProfilePhotoAccessRequest {
        return DB::transaction(function () use ($owner, $accessRequest, $status): ProfilePhotoAccessRequest {
            $userIds = [
                (int) $accessRequest->owner_user_id,
                (int) $accessRequest->requester_user_id,
            ];
            sort($userIds);
            User::query()
                ->whereKey($userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $lockedRequest = ProfilePhotoAccessRequest::query()
                ->whereKey($accessRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($owner)->authorize('manage', $lockedRequest);

            if ($lockedRequest->status !== PhotoAccessStatus::Pending
                || ! in_array($status, [PhotoAccessStatus::Approved, PhotoAccessStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.transition')],
                ]);
            }

            if ($status === PhotoAccessStatus::Approved
                && UserBlock::blocksEitherWay(
                    (int) $lockedRequest->owner_user_id,
                    (int) $lockedRequest->requester_user_id,
                )) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.blocked')],
                ]);
            }

            $lockedRequest->status = $status;
            $lockedRequest->responded_at = Carbon::now();
            $lockedRequest->save();

            return $lockedRequest;
        }, attempts: 3);
    }

    public function revoke(
        User $owner,
        ProfilePhotoAccessRequest $accessRequest,
    ): ProfilePhotoAccessRequest {
        return DB::transaction(function () use ($owner, $accessRequest): ProfilePhotoAccessRequest {
            $lockedRequest = ProfilePhotoAccessRequest::query()
                ->whereKey($accessRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($owner)->authorize('manage', $lockedRequest);

            if ($lockedRequest->status !== PhotoAccessStatus::Approved) {
                throw ValidationException::withMessages([
                    'photo_access' => [__('validation.profile_photos.transition')],
                ]);
            }

            $lockedRequest->status = PhotoAccessStatus::Revoked;
            $lockedRequest->revoked_at = Carbon::now();
            $lockedRequest->save();

            return $lockedRequest;
        }, attempts: 3);
    }
}
