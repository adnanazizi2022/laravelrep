<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ProfileRequest;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        Gate::authorize('create', Profile::class);

        return Inertia::render('profile/create');
    }

    public function store(ProfileRequest $request): RedirectResponse
    {
        Gate::authorize('create', Profile::class);

        $request->user()->profile()->create($request->validated());

        return to_route('member-profile.show');
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $profile = $request->user()->profile()->first();

        if (! $profile) {
            return to_route('member-profile.create');
        }

        Gate::authorize('view', $profile);

        return Inertia::render('profile/show', [
            'profile' => $this->profileData($profile),
        ]);
    }

    public function edit(Request $request): Response|RedirectResponse
    {
        $profile = $request->user()->profile()->first();

        if (! $profile) {
            return to_route('member-profile.create');
        }

        Gate::authorize('update', $profile);

        return Inertia::render('profile/edit', [
            'profile' => $this->profileData($profile),
        ]);
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        $profile = $request->user()->profile()->first();

        abort_unless($profile !== null, 404);
        Gate::authorize('update', $profile);

        $profile->update($request->validated());

        return to_route('member-profile.show');
    }

    /**
     * @return array<string, mixed>
     */
    private function profileData(Profile $profile): array
    {
        return [
            ...$profile->only([
                'full_name',
                'gender',
                'date_of_birth',
                'country',
                'city',
                'education',
                'occupation',
                'marital_status',
                'bio',
            ]),
            'completion' => $profile->completionPercentage(),
        ];
    }
}
