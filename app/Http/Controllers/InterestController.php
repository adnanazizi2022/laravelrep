<?php

namespace App\Http\Controllers;

use App\Enums\InterestStatus;
use App\Http\Requests\SendInterestRequest;
use App\Models\Interest;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ProfileEligibility;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InterestController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->getKey();
        $memberProfile = fn (Relation $relation) => $relation
            ->getQuery()
            ->select(['user_id', 'full_name']);

        $sent = Interest::query()
            ->select(['id', 'sender_user_id', 'recipient_user_id', 'status', 'responded_at', 'created_at'])
            ->where('sender_user_id', $userId)
            ->with(['recipient' => fn (Relation $relation) => $relation
                ->getQuery()
                ->select('id')
                ->with(['profile' => $memberProfile])])
            ->latest()
            ->paginate(12, ['*'], 'sent_page')
            ->through(fn (Interest $interest): array => $this->interestData(
                $interest,
                $interest->recipient?->profile?->full_name,
            ));

        $received = Interest::query()
            ->select(['id', 'sender_user_id', 'recipient_user_id', 'status', 'responded_at', 'created_at'])
            ->where('recipient_user_id', $userId)
            ->with(['sender' => fn (Relation $relation) => $relation
                ->getQuery()
                ->select('id')
                ->with(['profile' => $memberProfile])])
            ->latest()
            ->paginate(12, ['*'], 'received_page')
            ->through(fn (Interest $interest): array => $this->interestData(
                $interest,
                $interest->sender?->profile?->full_name,
            ));

        return Inertia::render('interests/index', [
            'sent' => $sent,
            'received' => $received,
        ]);
    }

    public function store(
        SendInterestRequest $request,
        User $recipient,
        ProfileEligibility $eligibility,
    ): RedirectResponse {
        $sender = $request->user();

        if ($sender->is($recipient)) {
            throw ValidationException::withMessages([
                'interest' => __('validation.interests.self'),
            ]);
        }

        Gate::authorize('send', [Interest::class, $recipient]);

        DB::transaction(function () use ($sender, $recipient, $eligibility): void {
            $lockedUsers = User::query()
                ->whereKey([$sender->getKey(), $recipient->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedSender = $lockedUsers->firstWhere('id', $sender->getKey());
            $lockedRecipient = $lockedUsers->firstWhere('id', $recipient->getKey());

            if (! $lockedSender instanceof User || ! $lockedRecipient instanceof User) {
                abort(404);
            }

            if (UserBlock::blocksEitherWay($lockedSender->getKey(), $lockedRecipient->getKey())) {
                throw ValidationException::withMessages([
                    'interest' => __('validation.interests.blocked'),
                ]);
            }

            if ($lockedSender->isSuspended() || $lockedRecipient->isSuspended()
                || $lockedSender->isDeletionPending() || $lockedRecipient->isDeletionPending()) {
                throw ValidationException::withMessages([
                    'interest' => __('validation.interests.suspended'),
                ]);
            }

            $this->ensureEligibleProfile($lockedSender, $eligibility, 'sender');
            $this->ensureEligibleProfile($lockedRecipient, $eligibility, 'recipient');

            $existing = Interest::query()
                ->where('sender_user_id', $sender->getKey())
                ->where('recipient_user_id', $recipient->getKey())
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'interest' => __('validation.interests.duplicate'),
                ]);
            }

            $opposite = Interest::query()
                ->where('sender_user_id', $recipient->getKey())
                ->where('recipient_user_id', $sender->getKey())
                ->whereIn('status', [InterestStatus::Pending, InterestStatus::Accepted])
                ->exists();

            if ($opposite) {
                throw ValidationException::withMessages([
                    'interest' => __('validation.interests.opposite_pending'),
                ]);
            }

            $interest = new Interest;
            $interest->sender_user_id = $sender->getKey();
            $interest->recipient_user_id = $recipient->getKey();
            $interest->status = InterestStatus::Pending;
            $interest->save();
        }, attempts: 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.interests.sent'),
        ]);

        return back();
    }

    public function accept(Interest $interest): RedirectResponse
    {
        return $this->respond($interest, InterestStatus::Accepted);
    }

    public function reject(Interest $interest): RedirectResponse
    {
        return $this->respond($interest, InterestStatus::Rejected);
    }

    public function withdraw(Interest $interest): RedirectResponse
    {
        $this->changePendingInterest($interest, 'withdraw', InterestStatus::Withdrawn);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('validation.interests.withdrawn'),
        ]);

        return to_route('interests.index');
    }

    private function respond(
        Interest $interest,
        InterestStatus $status,
    ): RedirectResponse {
        $ability = $status === InterestStatus::Accepted ? 'accept' : 'reject';
        $this->changePendingInterest($interest, $ability, $status);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(
                $status === InterestStatus::Accepted
                    ? 'validation.interests.accepted'
                    : 'validation.interests.rejected',
            ),
        ]);

        return to_route('interests.index');
    }

    private function changePendingInterest(
        Interest $interest,
        string $ability,
        InterestStatus $status,
    ): void {
        Gate::authorize('view', $interest);

        DB::transaction(function () use ($interest, $ability, $status): void {
            $lockedInterest = Interest::query()
                ->whereKey($interest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('view', $lockedInterest);

            if ($lockedInterest->status !== InterestStatus::Pending) {
                throw ValidationException::withMessages([
                    'interest' => __('validation.interests.transition'),
                ]);
            }

            Gate::authorize($ability, $lockedInterest);

            $lockedInterest->status = $status;
            $lockedInterest->responded_at = Carbon::now();
            $lockedInterest->save();
        }, attempts: 3);
    }

    private function ensureEligibleProfile(
        User $user,
        ProfileEligibility $eligibility,
        string $role,
    ): void {
        if (! $eligibility->isEligible($user)) {
            throw ValidationException::withMessages([
                'interest' => __(
                    $role === 'sender'
                        ? 'validation.interests.sender_ineligible'
                        : 'validation.interests.recipient_ineligible',
                ),
            ]);
        }
    }

    /**
     * @return array{id: int, status: string, created_at: string|null, responded_at: string|null, member: array{full_name: string|null}}
     */
    private function interestData(Interest $interest, ?string $fullName): array
    {
        return [
            'id' => $interest->getKey(),
            'status' => $interest->status->value,
            'created_at' => $interest->created_at?->toISOString(),
            'responded_at' => $interest->responded_at?->toISOString(),
            'member' => [
                'full_name' => $fullName,
            ],
        ];
    }
}
