<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeUserRoleRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Services\Admin\ChangeUserRole;
use App\Services\Admin\UpdateUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'role' => ['sometimes', 'nullable', Rule::in(array_column(UserRole::cases(), 'value'))],
            'verification' => ['sometimes', 'nullable', Rule::in(['verified', 'unverified'])],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'suspended'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $now = now();
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $role = is_string($filters['role'] ?? null) ? $filters['role'] : '';
        $verification = is_string($filters['verification'] ?? null) ? $filters['verification'] : '';
        $status = is_string($filters['status'] ?? null) ? $filters['status'] : '';

        $query = $this->userQuery();

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('users.name', 'like', '%'.$search.'%')
                    ->orWhere('users.email', 'like', '%'.$search.'%');
            });
        }

        if ($role !== '') {
            $query->where('users.role', $role);
        }

        if ($verification === 'verified') {
            $query->whereNotNull('users.email_verified_at');
        } elseif ($verification === 'unverified') {
            $query->whereNull('users.email_verified_at');
        }

        if ($status === 'suspended') {
            $query->whereNotNull('users.suspended_at')
                ->where(function (Builder $query) use ($now): void {
                    $query->whereNull('users.suspension_expires_at')
                        ->orWhere('users.suspension_expires_at', '>', $now);
                });
        } elseif ($status === 'active') {
            $query->where(function (Builder $query) use ($now): void {
                $query->whereNull('users.suspended_at')
                    ->orWhere(function (Builder $query) use ($now): void {
                        $query->whereNotNull('users.suspension_expires_at')
                            ->where('users.suspension_expires_at', '<=', $now);
                    });
            });
        }

        $queryFilters = array_filter([
            'search' => $search,
            'role' => $role,
            'verification' => $verification,
            'status' => $status,
        ], static fn (string $value): bool => $value !== '');

        $users = $query
            ->orderByDesc('users.id')
            ->paginate(self::PER_PAGE)
            ->appends($queryFilters)
            ->through(fn (User $user): array => $this->listDto(
                $user,
                $request->user()?->is($user) ?? false,
            ));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'verification' => $verification,
                'status' => $status,
            ],
        ]);
    }

    public function show(Request $request, string $user): Response
    {
        $record = $this->userQuery()
            ->where('users.id', $user)
            ->firstOrFail();

        return Inertia::render('admin/users/show', [
            'user' => $this->detailDto($record),
            'isSelf' => $request->user()?->is($record) ?? false,
        ]);
    }

    public function edit(User $user): Response
    {
        $record = $this->userQuery()->where('users.id', $user->getKey())->firstOrFail();

        return Inertia::render('admin/users/edit', [
            'user' => $this->editDto($record),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $updater): RedirectResponse
    {
        $result = $updater->execute($request->user(), $user, $request->adminData());

        if ($result['email_changed']) {
            $result['user']->sendEmailVerificationNotification();
        }

        return redirect()
            ->route('admin.users.edit', $user)
            ->with('success', 'User details updated.');
    }

    public function changeRole(
        ChangeUserRoleRequest $request,
        User $user,
        ChangeUserRole $roleChanger,
    ): JsonResponse {
        $data = $request->validated();
        $result = $roleChanger->execute(
            $request->user(),
            $user,
            UserRole::from($data['role']),
            $data['reason'],
        );

        return response()->json([
            'data' => [
                'id' => $result['user']->getKey(),
                'role' => $result['user']->role->value,
            ],
            'audit' => [
                'id' => $result['audit']->getKey(),
                'action' => $result['audit']->action,
            ],
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function userQuery(): Builder
    {
        return User::query()
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.role',
                'users.email_verified_at',
                'users.created_at',
                'users.suspended_at',
                'users.suspension_expires_at',
                'users.suspension_reason',
            ])
            ->with('profile:id,user_id,gender,city,country');
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, gender: string|null, city: string|null, country: string|null, email_verified: bool, account_status: string, registered_at: string|null, is_self: bool}
     */
    private function listDto(User $user, bool $isSelf): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'gender' => $user->profile?->gender,
            'city' => $user->profile?->city,
            'country' => $user->profile?->country,
            'email_verified' => $user->hasVerifiedEmail(),
            'account_status' => $user->isSuspended() ? 'suspended' : 'active',
            'registered_at' => $user->created_at?->toISOString(),
            'is_self' => $isSelf,
        ];
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, gender: string|null, city: string|null, country: string|null, email_verified: bool, account_status: string, registered_at: string|null, suspended_at: string|null, suspension_expires_at: string|null, suspension_reason: string|null}
     */
    private function detailDto(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'gender' => $user->profile?->gender,
            'city' => $user->profile?->city,
            'country' => $user->profile?->country,
            'email_verified' => $user->hasVerifiedEmail(),
            'account_status' => $user->isSuspended() ? 'suspended' : 'active',
            'registered_at' => $user->created_at?->toISOString(),
            'suspended_at' => $user->suspended_at?->toISOString(),
            'suspension_expires_at' => $user->suspension_expires_at?->toISOString(),
            'suspension_reason' => $user->suspended_at === null ? null : $user->suspension_reason,
        ];
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, gender: string|null, city: string|null, country: string|null, has_profile: bool, email_verified: bool}
     */
    private function editDto(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'gender' => $user->profile?->gender,
            'city' => $user->profile?->city,
            'country' => $user->profile?->country,
            'has_profile' => $user->profile !== null,
            'email_verified' => $user->hasVerifiedEmail(),
        ];
    }
}
