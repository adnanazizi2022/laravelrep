<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserBlockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $blocks = UserBlock::query()
            ->where('blocker_user_id', $request->user()->getKey())
            ->with([
                'blocked:id',
                'blocked.profile:id,user_id,full_name',
            ])
            ->latest()
            ->paginate(20)
            ->through(fn (UserBlock $block): array => [
                'id' => $block->getKey(),
                'display_name' => $block->blocked?->profile?->full_name,
                'created_at' => $block->created_at?->toISOString(),
            ]);

        return response()->json($blocks);
    }

    public function store(Request $request, User $blocked): JsonResponse
    {
        Gate::authorize('create', [UserBlock::class, $blocked]);

        $block = DB::transaction(function () use ($request, $blocked): UserBlock {
            $userIds = [$request->user()->getKey(), $blocked->getKey()];
            sort($userIds);
            User::query()
                ->whereKey($userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            Gate::authorize('create', [UserBlock::class, $blocked]);

            $existing = UserBlock::query()
                ->where('blocker_user_id', $request->user()->getKey())
                ->where('blocked_user_id', $blocked->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $block = new UserBlock;
            $block->blocker_user_id = $request->user()->getKey();
            $block->blocked_user_id = $blocked->getKey();
            $block->save();

            return $block;
        }, attempts: 3);

        return response()->json(['data' => ['id' => $block->getKey()]], 201);
    }

    public function destroy(Request $request, UserBlock $userBlock): JsonResponse
    {
        Gate::authorize('delete', $userBlock);

        DB::transaction(function () use ($request, $userBlock): void {
            $userIds = [$request->user()->getKey(), $userBlock->blocked_user_id];
            sort($userIds);
            User::query()
                ->whereKey($userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $lockedBlock = UserBlock::query()
                ->whereKey($userBlock->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::authorize('delete', $lockedBlock);
            $lockedBlock->delete();
        }, attempts: 3);

        return response()->json(['data' => ['unblocked' => true]]);
    }
}
