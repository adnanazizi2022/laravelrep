<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(): Response
    {
        $now = CarbonImmutable::now();
        $stats = DB::table('users')
            ->selectRaw('COUNT(*) AS total_users')
            ->selectRaw('COALESCE(SUM(CASE WHEN email_verified_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS verified_users')
            ->selectRaw('COALESCE(SUM(CASE WHEN email_verified_at IS NULL THEN 1 ELSE 0 END), 0) AS unverified_users')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN suspended_at IS NOT NULL AND (suspension_expires_at IS NULL OR suspension_expires_at > ?) THEN 1 ELSE 0 END), 0) AS suspended_users',
                [$now],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN role = ? THEN 1 ELSE 0 END), 0) AS admin_count',
                [UserRole::Admin->value],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN role = ? THEN 1 ELSE 0 END), 0) AS moderator_count',
                [UserRole::Moderator->value],
            )
            ->first();

        $totalUsers = (int) $stats->total_users;
        $suspendedUsers = (int) $stats->suspended_users;

        return Inertia::render('admin/index', [
            'stats' => [
                'total_users' => $totalUsers,
                'verified_users' => (int) $stats->verified_users,
                'unverified_users' => (int) $stats->unverified_users,
                'active_users' => $totalUsers - $suspendedUsers,
                'suspended_users' => $suspendedUsers,
                'admins' => (int) $stats->admin_count,
                'moderators' => (int) $stats->moderator_count,
            ],
        ]);
    }
}
