<?php

namespace App\Http\Controllers;

use App\Enums\FamilyInvitationStatus;
use App\Http\Requests\StoreFamilyInvitationRequest;
use App\Models\FamilyInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FamilyInvitationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $sent = FamilyInvitation::query()
            ->select([
                'id',
                'owner_user_id',
                'invited_user_id',
                'relationship_type',
                'status',
                'permissions',
                'created_at',
                'responded_at',
                'revoked_at',
            ])
            ->where('owner_user_id', $user->getKey())
            ->latest()
            ->paginate(12, ['*'], 'sent_page')
            ->through(fn (FamilyInvitation $invitation): array => $this->invitationData($invitation));

        $received = FamilyInvitation::query()
            ->select([
                'id',
                'owner_user_id',
                'invited_user_id',
                'relationship_type',
                'status',
                'permissions',
                'created_at',
                'responded_at',
                'revoked_at',
            ])
            ->where(function (Builder $query) use ($user): void {
                $query->where('invited_user_id', $user->getKey())
                    ->orWhere(function (Builder $query) use ($user): void {
                        $query->whereNull('invited_user_id')
                            ->where('status', FamilyInvitationStatus::Pending->value)
                            ->whereRaw('LOWER(invited_email) = ?', [
                                mb_strtolower($user->email),
                            ]);
                    });
            })
            ->latest()
            ->paginate(12, ['*'], 'received_page')
            ->through(fn (FamilyInvitation $invitation): array => $this->invitationData($invitation));

        return Inertia::render('family/index', [
            'sent' => $sent,
            'received' => $received,
        ]);
    }

    public function store(StoreFamilyInvitationRequest $request): RedirectResponse
    {
        $owner = $request->user();
        $data = $request->validated();
        $email = mb_strtolower($data['email']);

        if (hash_equals(mb_strtolower($owner->email), $email)) {
            throw ValidationException::withMessages([
                'email' => __('validation.family.self'),
            ]);
        }

        DB::transaction(function () use ($owner, $data, $email): void {
            User::query()
                ->whereKey($owner->getKey())
                ->lockForUpdate()
                ->firstOrFail(['id']);

            $cutoff = Carbon::today()
                ->subYears((int) config('profile.minimum_marriage_age'))
                ->toDateString();

            if (! $owner->hasVerifiedEmail()
                || ! $owner->profile()->whereDate('date_of_birth', '<=', $cutoff)->exists()) {
                throw ValidationException::withMessages([
                    'family' => __('validation.family.owner_ineligible'),
                ]);
            }

            $existingAccount = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first(['id']);

            $existing = FamilyInvitation::query()
                ->where('owner_user_id', $owner->getKey())
                ->whereIn('status', [
                    FamilyInvitationStatus::Pending,
                    FamilyInvitationStatus::Accepted,
                ])
                ->where(function (Builder $query) use ($email, $existingAccount): void {
                    $query->where('invited_email', $email);

                    if ($existingAccount !== null) {
                        $query->orWhere('invited_user_id', $existingAccount->getKey());
                    }
                })
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'email' => __('validation.family.duplicate'),
                ]);
            }

            $invitation = new FamilyInvitation;
            $invitation->owner_user_id = $owner->getKey();
            $invitation->invited_email = $email;
            $invitation->relationship_type = $data['relationship_type'];
            $invitation->status = FamilyInvitationStatus::Pending;
            $invitation->permissions = array_values($data['permissions'] ?? []);
            $invitation->save();
        }, attempts: 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.family.sent'),
        ]);

        return to_route('family.index');
    }

    public function accept(Request $request, FamilyInvitation $familyInvitation): RedirectResponse
    {
        $this->respond($request, $familyInvitation, FamilyInvitationStatus::Accepted);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.family.accepted'),
        ]);

        return to_route('family.index');
    }

    public function reject(Request $request, FamilyInvitation $familyInvitation): RedirectResponse
    {
        $this->respond($request, $familyInvitation, FamilyInvitationStatus::Rejected);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.family.rejected'),
        ]);

        return to_route('family.index');
    }

    public function revoke(FamilyInvitation $familyInvitation): RedirectResponse
    {
        Gate::authorize('view', $familyInvitation);

        DB::transaction(function () use ($familyInvitation): void {
            $invitation = FamilyInvitation::query()
                ->whereKey($familyInvitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('revoke', $invitation);

            $invitation->status = FamilyInvitationStatus::Revoked;
            $invitation->revoked_at = Carbon::now();
            $invitation->invited_email = null;
            $invitation->save();
        }, attempts: 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.family.revoked'),
        ]);

        return to_route('family.index');
    }

    public function leave(FamilyInvitation $familyInvitation): RedirectResponse
    {
        Gate::authorize('view', $familyInvitation);

        DB::transaction(function () use ($familyInvitation): void {
            $invitation = FamilyInvitation::query()
                ->whereKey($familyInvitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('leave', $invitation);

            $invitation->status = FamilyInvitationStatus::Revoked;
            $invitation->revoked_at = Carbon::now();
            $invitation->save();
        }, attempts: 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.family.left'),
        ]);

        return to_route('family.index');
    }

    public function limitedProfile(FamilyInvitation $familyInvitation): Response
    {
        Gate::authorize('view', $familyInvitation);

        $invitation = FamilyInvitation::query()
            ->whereKey($familyInvitation->getKey())
            ->firstOrFail();
        Gate::authorize('viewProfile', $invitation);

        $profile = $invitation->owner()
            ->firstOrFail(['id'])
            ->profile()
            ->firstOrFail([
                'full_name',
                'gender',
                'date_of_birth',
                'country',
                'city',
                'education',
            ]);

        return Inertia::render('family/limited-profile', [
            'profile' => [
                'full_name' => $profile->full_name,
                'gender' => $profile->gender,
                'age' => Carbon::parse($profile->date_of_birth)->age,
                'country' => $profile->country,
                'city' => $profile->city,
                'education' => $profile->education,
            ],
        ]);
    }

    private function respond(
        Request $request,
        FamilyInvitation $familyInvitation,
        FamilyInvitationStatus $status,
    ): void {
        Gate::authorize('view', $familyInvitation);

        DB::transaction(function () use ($request, $familyInvitation, $status): void {
            $invitation = FamilyInvitation::query()
                ->whereKey($familyInvitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($invitation->status !== FamilyInvitationStatus::Pending) {
                throw ValidationException::withMessages([
                    'family' => __('validation.family.transition'),
                ]);
            }

            Gate::authorize('respond', $invitation);

            if ($invitation->invited_user_id !== null
                || ! is_string($invitation->invited_email)
                || ! hash_equals(
                    mb_strtolower($invitation->invited_email),
                    mb_strtolower($request->user()->email),
                )) {
                throw ValidationException::withMessages([
                    'family' => __('validation.family.transition'),
                ]);
            }

            $cutoff = Carbon::today()
                ->subYears((int) config('profile.minimum_marriage_age'))
                ->toDateString();

            if (! $request->user()->hasVerifiedEmail()
                || ! $request->user()->profile()->whereDate('date_of_birth', '<=', $cutoff)->exists()) {
                throw ValidationException::withMessages([
                    'family' => __('validation.family.invitee_ineligible'),
                ]);
            }

            $invitation->invited_user_id = $request->user()->getKey();
            $invitation->invited_email = null;
            $invitation->status = $status;
            $invitation->responded_at = Carbon::now();
            $invitation->save();
        }, attempts: 3);
    }

    /**
     * @return array{id: int, relationship_type: string, status: string, permissions: array<int, string>, created_at: string|null, responded_at: string|null, revoked_at: string|null}
     */
    private function invitationData(FamilyInvitation $invitation): array
    {
        return [
            'id' => $invitation->getKey(),
            'relationship_type' => $invitation->relationship_type,
            'status' => $invitation->status->value,
            'permissions' => $invitation->permissions,
            'created_at' => $invitation->created_at?->toISOString(),
            'responded_at' => $invitation->responded_at?->toISOString(),
            'revoked_at' => $invitation->revoked_at?->toISOString(),
        ];
    }
}
