<?php

namespace App\Http\Controllers;

use App\Enums\PhotoAccessStatus;
use App\Http\Requests\StoreProfilePhotoAccessRequest;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;
use App\Services\ProfilePhotoAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ProfilePhotoAccessRequestController extends Controller
{
    public function store(
        StoreProfilePhotoAccessRequest $request,
        User $owner,
        ProfilePhotoAccessService $access,
    ): RedirectResponse {
        $access->request($request->user(), $owner);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.request_sent'),
        ]);

        return back();
    }

    public function approve(
        Request $request,
        ProfilePhotoAccessRequest $accessRequest,
        ProfilePhotoAccessService $access,
    ): RedirectResponse {
        Gate::authorize('manage', $accessRequest);
        $access->respond($request->user(), $accessRequest, PhotoAccessStatus::Approved);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.approved'),
        ]);

        return to_route('member-profile.photos.index');
    }

    public function reject(
        Request $request,
        ProfilePhotoAccessRequest $accessRequest,
        ProfilePhotoAccessService $access,
    ): RedirectResponse {
        Gate::authorize('manage', $accessRequest);
        $access->respond($request->user(), $accessRequest, PhotoAccessStatus::Rejected);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.rejected'),
        ]);

        return to_route('member-profile.photos.index');
    }

    public function revoke(
        Request $request,
        ProfilePhotoAccessRequest $accessRequest,
        ProfilePhotoAccessService $access,
    ): RedirectResponse {
        Gate::authorize('manage', $accessRequest);
        $access->revoke($request->user(), $accessRequest);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.profile_photos.revoked'),
        ]);

        return to_route('member-profile.photos.index');
    }
}
