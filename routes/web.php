<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AccountDeletionMonitorController;
use App\Http\Controllers\Admin\IdentityVerificationController as AdminIdentityVerificationController;
use App\Http\Controllers\Admin\UserSuspensionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\FamilyInvitationController;
use App\Http\Controllers\IdentityVerificationController;
use App\Http\Controllers\InterestController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Messaging\ConversationController as MessagingConversationController;
use App\Http\Controllers\Messaging\MessageController as MessagingMessageController;
use App\Http\Controllers\Messaging\MessageReactionController;
use App\Http\Controllers\Messaging\MessageReportController;
use App\Http\Controllers\Messaging\MessagingPageController;
use App\Http\Controllers\Messaging\TypingController;
use App\Http\Controllers\Messaging\UserBlockController;
use App\Http\Controllers\Moderation\MessageReportManagementController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\ProfilePhotoAccessRequestController;
use App\Http\Controllers\ProfilePhotoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::post('language', LocaleController::class)
    ->middleware('throttle:10,1')
    ->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])
        ->middleware('throttle:notifications')
        ->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('throttle:notifications')
        ->name('notifications.unread-count');
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->middleware('throttle:notifications')
        ->name('notifications.read-all');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->middleware('throttle:notifications')
        ->name('notifications.read');

    Route::prefix('moderation/reports')
        ->name('moderation.reports.')
        ->middleware(['can:moderator', 'throttle:moderation-reports'])
        ->controller(MessageReportManagementController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{messageReport}', 'show')->name('show');
            Route::patch('/{messageReport}/status', 'updateStatus')->name('status.update');
        });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('can:admin')
        ->group(function () {
            Route::get('/', AdminDashboardController::class)->name('index');
            Route::get('account-deletions', AccountDeletionMonitorController::class)
                ->name('account-deletions.index');
            Route::get('identity-verifications', [AdminIdentityVerificationController::class, 'index'])
                ->name('identity-verifications.index');
            Route::get('identity-verifications/{verificationRequest}', [AdminIdentityVerificationController::class, 'show'])
                ->name('identity-verifications.show');
            Route::get('identity-verifications/{verificationRequest}/documents/{document}', [AdminIdentityVerificationController::class, 'document'])
                ->name('identity-verifications.documents.show');
            Route::patch('identity-verifications/{verificationRequest}/decision', [AdminIdentityVerificationController::class, 'decide'])
                ->name('identity-verifications.decision');
            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
            Route::patch('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
            Route::patch('users/{user}/role', [AdminUserController::class, 'changeRole'])->name('users.role.update');
            Route::get('users/{user}', [AdminUserController::class, 'show'])->name('users.show');
            Route::post('users/{user}/suspension', [UserSuspensionController::class, 'suspend'])
                ->name('users.suspend');
            Route::post('users/{user}/reactivation', [UserSuspensionController::class, 'reactivate'])
                ->name('users.reactivate');
        });

    Route::get('identity-verifications', [IdentityVerificationController::class, 'index'])
        ->name('identity-verifications.index');
    Route::post('identity-verifications', [IdentityVerificationController::class, 'store'])
        ->middleware('throttle:identity-verification-uploads')
        ->name('identity-verifications.store');
    Route::get('identity-verifications/{verificationRequest}', [IdentityVerificationController::class, 'show'])
        ->name('identity-verifications.show');

    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('discovery', DiscoveryController::class)->name('discovery.index');
    Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
    Route::post('interests/{recipient}', [InterestController::class, 'store'])->name('interests.store');
    Route::patch('interests/{interest}/accept', [InterestController::class, 'accept'])->name('interests.accept');
    Route::patch('interests/{interest}/reject', [InterestController::class, 'reject'])->name('interests.reject');
    Route::delete('interests/{interest}', [InterestController::class, 'withdraw'])->name('interests.withdraw');
    Route::get('family', [FamilyInvitationController::class, 'index'])->name('family.index');
    Route::post('family/invitations', [FamilyInvitationController::class, 'store'])->name('family.invitations.store');
    Route::patch('family/invitations/{familyInvitation}/accept', [FamilyInvitationController::class, 'accept'])->name('family.invitations.accept');
    Route::patch('family/invitations/{familyInvitation}/reject', [FamilyInvitationController::class, 'reject'])->name('family.invitations.reject');
    Route::delete('family/invitations/{familyInvitation}', [FamilyInvitationController::class, 'revoke'])->name('family.invitations.revoke');
    Route::delete('family/relationships/{familyInvitation}', [FamilyInvitationController::class, 'leave'])->name('family.relationships.leave');
    Route::get('family/relationships/{familyInvitation}/profile', [FamilyInvitationController::class, 'limitedProfile'])->name('family.relationships.profile');
    Route::prefix('my-profile')->name('member-profile.')->controller(ProfileController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:profile-photo-uploads')->name('store');
        Route::get('/edit', 'edit')->name('edit');
        Route::patch('/', 'update')->name('update');
    });

    Route::prefix('my-profile/photos')->name('member-profile.photos.')->controller(ProfilePhotoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('/{profilePhoto}/primary', 'setPrimary')->name('primary');
        Route::delete('/{profilePhoto}', 'destroy')->name('destroy');
    });

    Route::get('members/{owner}/photos/{photo}', [ProfilePhotoController::class, 'show'])
        ->middleware('throttle:profile-photo-view')
        ->name('profile-photos.show');
    Route::post('members/{owner}/photo-access-requests', [ProfilePhotoAccessRequestController::class, 'store'])
        ->middleware('throttle:profile-photo-access')
        ->name('profile-photo-access-requests.store');
    Route::patch('my-profile/photo-access-requests/{accessRequest}/approve', [ProfilePhotoAccessRequestController::class, 'approve'])
        ->name('profile-photo-access-requests.approve');
    Route::patch('my-profile/photo-access-requests/{accessRequest}/reject', [ProfilePhotoAccessRequestController::class, 'reject'])
        ->name('profile-photo-access-requests.reject');
    Route::delete('my-profile/photo-access-requests/{accessRequest}', [ProfilePhotoAccessRequestController::class, 'revoke'])
        ->name('profile-photo-access-requests.revoke');

    Route::prefix('messaging')->name('messaging.')->group(function () {
        Route::get('/', [MessagingPageController::class, 'index'])
            ->name('page');
        Route::get('conversations/{conversation}/view', [MessagingPageController::class, 'show'])
            ->name('conversation-page');
        Route::get('conversations', [MessagingConversationController::class, 'index'])
            ->name('conversations.index');
        Route::post('interests/{interest}/conversation', [MessagingConversationController::class, 'storeFromInterest'])
            ->name('conversations.from-interest');
        Route::get('conversations/{conversation}', [MessagingConversationController::class, 'show'])
            ->name('conversations.show');
        Route::patch('conversations/{conversation}/archive', [MessagingConversationController::class, 'archive'])
            ->name('conversations.archive');
        Route::patch('conversations/{conversation}/restore', [MessagingConversationController::class, 'restore'])
            ->name('conversations.restore');
        Route::patch('conversations/{conversation}/read-cursor', [MessagingConversationController::class, 'updateReadCursor'])
            ->name('conversations.read-cursor');
        Route::post('conversations/{conversation}/typing', [TypingController::class, 'update'])
            ->middleware('throttle:typing-update')
            ->name('conversations.typing');
        Route::get('conversations/{conversation}/messages', [MessagingMessageController::class, 'index'])
            ->name('messages.index');
        Route::post('conversations/{conversation}/messages', [MessagingMessageController::class, 'store'])
            ->middleware('throttle:message-send')
            ->name('messages.store');
        Route::post('conversations/{conversation}/messages/{message}/reactions', [MessageReactionController::class, 'store'])
            ->middleware('throttle:message-reaction')
            ->name('messages.reactions.store');
        Route::delete('conversations/{conversation}/messages/{message}/reactions', [MessageReactionController::class, 'destroy'])
            ->middleware('throttle:message-reaction')
            ->name('messages.reactions.destroy');
        Route::post('conversations/{conversation}/reports', [MessageReportController::class, 'store'])
            ->name('reports.store');
        Route::get('blocks', [UserBlockController::class, 'index'])
            ->name('blocks.index');
        Route::post('blocks/{blocked}', [UserBlockController::class, 'store'])
            ->name('blocks.store');
        Route::delete('blocks/{userBlock}', [UserBlockController::class, 'destroy'])
            ->name('blocks.destroy');
    });
});

require __DIR__.'/settings.php';
