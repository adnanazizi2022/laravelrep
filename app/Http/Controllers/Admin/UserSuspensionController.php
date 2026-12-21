<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReactivateUserRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Models\User;
use App\Services\Admin\ReactivateUser;
use App\Services\Admin\SuspendUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class UserSuspensionController extends Controller
{
    public function suspend(
        SuspendUserRequest $request,
        User $user,
        SuspendUser $suspension,
    ): JsonResponse {
        $data = $request->validated();
        $result = $suspension->execute(
            $request->user(),
            $user,
            $data['reason'],
            isset($data['expires_at']) ? CarbonImmutable::parse($data['expires_at']) : null,
        );

        return response()->json([
            'data' => $this->userSummary($result['user']),
            'audit' => ['id' => $result['audit']->getKey(), 'action' => $result['audit']->action],
        ]);
    }

    public function reactivate(
        ReactivateUserRequest $request,
        User $user,
        ReactivateUser $reactivation,
    ): JsonResponse {
        $data = $request->validated();
        $result = $reactivation->execute($request->user(), $user, $data['reason']);

        return response()->json([
            'data' => $this->userSummary($result['user']),
            'audit' => ['id' => $result['audit']->getKey(), 'action' => $result['audit']->action],
        ]);
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, email_verified: bool, account_status: string, suspended_at: string|null, suspension_expires_at: string|null, suspension_reason: string|null}
     */
    private function userSummary(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'email_verified' => $user->hasVerifiedEmail(),
            'account_status' => $user->isSuspended() ? 'suspended' : 'active',
            'suspended_at' => $user->suspended_at?->toISOString(),
            'suspension_expires_at' => $user->suspension_expires_at?->toISOString(),
            'suspension_reason' => $user->suspension_reason,
        ];
    }
}
