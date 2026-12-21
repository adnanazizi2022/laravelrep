<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AccountDeletionMonitorController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $runs = DB::table('account_deletion_runs')
            ->select([
                'id',
                'status',
                'cleanup_tasks_remaining',
                'attempt_count',
                'next_attempt_at',
                'last_error_code',
                'relational_deleted_at',
                'completed_at',
                'created_at',
                'updated_at',
            ])
            ->whereIn('status', ['requested', 'relational_pending', 'cleanup_pending', 'manual_review'])
            ->orderBy('created_at')
            ->limit(200)
            ->get();

        $cleanups = DB::table('account_deletion_file_cleanups')
            ->select('status', 'last_error_code', DB::raw('COUNT(*) as task_count'))
            ->groupBy('status', 'last_error_code')
            ->orderBy('status')
            ->get();

        return response()->json([
            'runs' => $runs,
            'file_cleanup_summary' => $cleanups,
        ]);
    }
}
