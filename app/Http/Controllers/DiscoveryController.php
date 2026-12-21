<?php

namespace App\Http\Controllers;

use App\Enums\InterestStatus;
use App\Enums\PhotoAccessStatus;
use App\Http\Requests\DiscoveryRequest;
use App\Models\Interest;
use App\Models\Profile;
use App\Models\ProfilePhoto;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\UserBlock;
use App\Services\ProfileEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DiscoveryController extends Controller
{
    public function __invoke(
        DiscoveryRequest $request,
        ProfileEligibility $eligibility,
    ): Response {
        $filters = array_filter(
            $request->validated(),
            fn (mixed $value): bool => $value !== null && $value !== '',
        );
        $today = Carbon::today();
        $minimumMarriageAge = (int) config('profile.minimum_marriage_age');

        $profiles = Profile::query()
            ->select([
                'user_id',
                'full_name',
                'gender',
                'date_of_birth',
                'country',
                'city',
                'education',
                'marital_status',
            ])
            ->where('user_id', '<>', $request->user()->getKey())
            ->whereNotIn(
                'user_id',
                UserBlock::query()->otherUserIdsFor((int) $request->user()->getKey()),
            )
            ->whereDate(
                'date_of_birth',
                '<=',
                $today->copy()->subYears($minimumMarriageAge)->toDateString(),
            )
            ->whereHas('user', fn (Builder $query) => $query
                ->whereNotNull('email_verified_at')
                ->notSuspended())
            ->when(
                isset($filters['min_age']),
                fn (Builder $query) => $query->whereDate(
                    'date_of_birth',
                    '<=',
                    $today->copy()->subYears((int) $filters['min_age'])->toDateString(),
                ),
            )
            ->when(
                isset($filters['max_age']),
                fn (Builder $query) => $query->whereDate(
                    'date_of_birth',
                    '>',
                    $today->copy()->subYears((int) $filters['max_age'] + 1)->toDateString(),
                ),
            )
            ->when(
                isset($filters['country']),
                fn (Builder $query) => $query->where('country', $filters['country']),
            )
            ->when(
                isset($filters['city']),
                fn (Builder $query) => $query->where('city', $filters['city']),
            )
            ->when(
                isset($filters['education']),
                fn (Builder $query) => $query->where('education', $filters['education']),
            )
            ->when(
                isset($filters['marital_status']),
                fn (Builder $query) => $query->where('marital_status', $filters['marital_status']),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->appends($filters);

        $profileUserIds = $profiles->getCollection()->pluck('user_id');
        $photoAccessStatuses = ProfilePhotoAccessRequest::query()
            ->where('requester_user_id', $request->user()->getKey())
            ->whereIn('owner_user_id', $profileUserIds)
            ->get(['owner_user_id', 'status'])
            ->keyBy('owner_user_id');
        $incomingPhotoAccessRequests = ProfilePhotoAccessRequest::query()
            ->where('owner_user_id', $request->user()->getKey())
            ->whereIn('requester_user_id', $profileUserIds)
            ->get(['id', 'requester_user_id', 'status'])
            ->keyBy('requester_user_id');
        $authorizedPhotoOwnerIds = $photoAccessStatuses
            ->filter(fn (ProfilePhotoAccessRequest $accessRequest): bool => $accessRequest->status === PhotoAccessStatus::Approved)
            ->keys();
        $primaryPhotos = ProfilePhoto::query()
            ->whereIn('user_id', $authorizedPhotoOwnerIds)
            ->where('is_primary', true)
            ->get(['id', 'user_id'])
            ->keyBy('user_id');
        $interestRecords = Interest::query()
            ->where(function (Builder $query) use ($request, $profileUserIds): void {
                $query->where('sender_user_id', $request->user()->getKey())
                    ->whereIn('recipient_user_id', $profileUserIds);
            })
            ->orWhere(function (Builder $query) use ($request, $profileUserIds): void {
                $query->whereIn('sender_user_id', $profileUserIds)
                    ->where('recipient_user_id', $request->user()->getKey());
            })
            ->get(['sender_user_id', 'recipient_user_id', 'status'])
            ->keyBy(fn (Interest $interest): string => $interest->sender_user_id.':'.$interest->recipient_user_id);

        $canRequestPhotoAccess = $eligibility->isEligible($request->user());

        $profiles->through(function (Profile $profile) use (
            $canRequestPhotoAccess,
            $incomingPhotoAccessRequests,
            $interestRecords,
            $photoAccessStatuses,
            $primaryPhotos,
            $request,
        ): array {
            $primaryPhoto = $primaryPhotos->get($profile->user_id);
            $accessRequest = $photoAccessStatuses->get($profile->user_id);
            $incomingPhotoAccessRequest = $incomingPhotoAccessRequests->get($profile->user_id);
            $incomingPhotoAccessRequestIsPending = $incomingPhotoAccessRequest?->status === PhotoAccessStatus::Pending;

            return [
                'user_id' => $profile->user_id,
                'full_name' => $profile->full_name,
                'gender' => $profile->gender,
                'age' => Carbon::parse($profile->date_of_birth)->age,
                'country' => $profile->country,
                'city' => $profile->city,
                'education' => $profile->education,
                'marital_status' => $profile->marital_status,
                'primary_photo_url' => $primaryPhoto === null
                    ? null
                    : route('profile-photos.show', [
                        'owner' => $profile->user_id,
                        'photo' => $primaryPhoto->getKey(),
                    ]),
                'photo_access_status' => $accessRequest?->status->value,
                'incoming_photo_access_request_id' => $incomingPhotoAccessRequestIsPending
                    ? $incomingPhotoAccessRequest->getKey()
                    : null,
                'incoming_photo_access_status' => $incomingPhotoAccessRequest?->status->value,
                'can_request_photo_access' => $canRequestPhotoAccess
                && $incomingPhotoAccessRequest?->status !== PhotoAccessStatus::Pending
                && ! in_array($accessRequest?->status, [
                    PhotoAccessStatus::Pending,
                    PhotoAccessStatus::Approved,
                ], true),
                'interest_status' => $interestRecords->get(
                    $request->user()->getKey().':'.$profile->user_id,
                )?->status->value,
                'incoming_active' => in_array(
                    $interestRecords->get($profile->user_id.':'.$request->user()->getKey())?->status,
                    [InterestStatus::Pending, InterestStatus::Accepted],
                    true,
                ),
                'can_send_interest' => ! $interestRecords->has(
                    $request->user()->getKey().':'.$profile->user_id,
                ) && ! in_array(
                    $interestRecords->get($profile->user_id.':'.$request->user()->getKey())?->status,
                    [InterestStatus::Pending, InterestStatus::Accepted],
                    true,
                ),
            ];
        });

        return Inertia::render('discovery/index', [
            'profiles' => $profiles,
            'filters' => [
                'min_age' => $filters['min_age'] ?? '',
                'max_age' => $filters['max_age'] ?? '',
                'country' => $filters['country'] ?? '',
                'city' => $filters['city'] ?? '',
                'education' => $filters['education'] ?? '',
                'marital_status' => $filters['marital_status'] ?? '',
            ],
            'minimumMarriageAge' => $minimumMarriageAge,
        ]);
    }
}
