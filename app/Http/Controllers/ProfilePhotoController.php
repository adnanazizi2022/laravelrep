<?php

namespace App\Http\Controllers;

use App\Enums\PhotoAccessStatus;
use App\Http\Requests\StoreProfilePhotoRequest;
use App\Models\ProfilePhoto;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;
use App\Services\ProfileEligibility;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class ProfilePhotoController extends Controller
{
    public function index(Request $request, ProfileEligibility $eligibility): InertiaResponse
    {
        $owner = $request->user();
        $photos = ProfilePhoto::query()
            ->where('user_id', $owner->getKey())
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get()
            ->map(fn (ProfilePhoto $photo): array => [
                'id' => $photo->getKey(),
                'is_primary' => $photo->is_primary,
                'url' => route('profile-photos.show', [
                    'owner' => $owner->getKey(),
                    'photo' => $photo->getKey(),
                ]),
            ])
            ->values();

        $accessRequests = ProfilePhotoAccessRequest::query()
            ->with('requester:id,name')
            ->where('owner_user_id', $owner->getKey())
            ->whereIn('status', [
                PhotoAccessStatus::Pending->value,
                PhotoAccessStatus::Approved->value,
            ])
            ->latest('created_at')
            ->get()
            ->map(fn (ProfilePhotoAccessRequest $accessRequest): array => [
                'id' => $accessRequest->getKey(),
                'status' => $accessRequest->status->value,
                'created_at' => $accessRequest->created_at?->toISOString(),
                'requester' => [
                    'id' => $accessRequest->requester->getKey(),
                    'name' => $accessRequest->requester->name,
                ],
            ])
            ->values();

        return Inertia::render('profile/photos', [
            'photos' => $photos,
            'accessRequests' => $accessRequests,
            'eligible' => $eligibility->isEligible($owner),
            'maxPhotos' => (int) config('profile.photos.max_per_user'),
        ]);
    }

    public function store(
        StoreProfilePhotoRequest $request,
        ProfilePhotoService $photos,
    ): RedirectResponse {
        $photos->upload($request->user(), $request->file('photo'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.uploaded'),
        ]);

        return to_route('member-profile.photos.index');
    }

    public function setPrimary(
        Request $request,
        ProfilePhoto $profilePhoto,
        ProfilePhotoService $photos,
    ): RedirectResponse {
        Gate::authorize('update', $profilePhoto);
        $photos->setPrimary($request->user(), $profilePhoto);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.primary_updated'),
        ]);

        return to_route('member-profile.photos.index');
    }

    public function destroy(
        Request $request,
        ProfilePhoto $profilePhoto,
        ProfilePhotoService $photos,
    ): RedirectResponse {
        Gate::authorize('delete', $profilePhoto);
        $photos->delete($request->user(), $profilePhoto);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.deleted'),
        ]);

        return to_route('member-profile.photos.index');
    }

    public function show(User $owner, ProfilePhoto $photo): Response
    {
        abort_unless($photo->user_id === $owner->getKey(), 404);
        Gate::authorize('view', $photo);

        $contents = Storage::disk('profile_photos')->get($photo->path);

        return response($contents, 200, [
            'Content-Type' => 'image/webp',
            'Content-Disposition' => 'inline; filename="profile-photo.webp"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
