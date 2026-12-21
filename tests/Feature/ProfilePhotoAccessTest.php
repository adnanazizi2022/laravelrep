<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRun;
use App\Enums\FamilyInvitationStatus;
use App\Enums\InterestStatus;
use App\Enums\PhotoAccessStatus;
use App\Enums\UserRole;
use App\Models\FamilyInvitation;
use App\Models\Interest;
use App\Models\ProfilePhoto;
use App\Models\ProfilePhotoAccessRequest;
use App\Models\User;
use App\Services\AccountDeletionProcessor;
use App\Services\StorageInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfilePhotoAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTrustedPrivateDisk('profile_photos');
    }

    public function test_guests_and_unverified_users_cannot_manage_photos_or_request_access(): void
    {
        $this->get(route('member-profile.photos.index'))
            ->assertRedirect(route('login'));
        $owner = $this->eligibleUser('Owner');
        $photo = $this->upload($owner);
        $privatePhotoUrl = route('profile-photos.show', [$owner, $photo]);
        Auth::logout();

        $this->get($privatePhotoUrl)
            ->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertRedirect(route('verification.notice'));
        $this->get($privatePhotoUrl)
            ->assertRedirect(route('verification.notice'));
    }

    public function test_upload_validates_image_content_and_maximum_photo_count(): void
    {
        $owner = $this->eligibleUser('Owner');
        config(['profile.photos.max_per_user' => 1]);

        $this->actingAs($owner)
            ->from(route('member-profile.photos.index'))
            ->post(route('member-profile.photos.store'), [
                'photo' => UploadedFile::fake()->createWithContent('not-an-image.jpg', 'not an image'),
            ])
            ->assertSessionHasErrors('photo');

        $this->upload($owner);
        $this->actingAs($owner)
            ->from(route('member-profile.photos.index'))
            ->post(route('member-profile.photos.store'), [
                'photo' => UploadedFile::fake()->image('second.png'),
            ])
            ->assertSessionHasErrors('photo');

        $this->assertSame(1, $owner->profilePhotos()->count());
    }

    public function test_deleting_an_account_removes_its_private_photo_files(): void
    {
        $this->fakeTrustedPrivateDisk('identity_documents');
        $inventory = app(StorageInventoryService::class);
        $inventory->reconcile();
        $this->assertTrue($inventory->isReady());

        $owner = $this->eligibleUser('Owner');
        $photo = $this->upload($owner);

        $this->actingAs($owner)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));
        $this->assertGuest();

        $run = AccountDeletionRun::query()->where('user_id', $owner->getKey())->firstOrFail();
        $processor = app(AccountDeletionProcessor::class);
        $processor->processDueWork();
        $processor->processDueWork();

        $run->refresh();
        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertSame('manual_review', $run->status, $run->last_error_code ?? 'No deletion error was recorded.');
            $this->assertDatabaseHas('account_deletion_file_cleanups', [
                'deletion_run_id' => $run->getKey(),
                'status' => 'failed',
                'last_error_code' => 'storage_unavailable',
            ]);
            $this->assertDatabaseHas('profile_photos', ['id' => $photo->getKey()]);
            $this->assertNotNull($owner->fresh());
            Storage::disk('profile_photos')->assertExists($photo->path);

            return;
        }

        $this->assertSame('completed', $run->status, $run->last_error_code ?? 'No deletion error was recorded.');

        $this->assertDatabaseMissing('profile_photos', ['id' => $photo->getKey()]);
        $this->assertNull($owner->fresh());
        Storage::disk('profile_photos')->assertMissing($photo->path);
    }

    public function test_photo_upload_rejects_ineligible_profiles_and_spoofed_ownership_fields(): void
    {
        $unprofiledUser = User::factory()->create();
        $owner = $this->eligibleUser('Owner');
        $anotherUser = $this->eligibleUser('Another user');

        $this->actingAs($unprofiledUser)
            ->from(route('member-profile.photos.index'))
            ->post(route('member-profile.photos.store'), [
                'photo' => UploadedFile::fake()->image('portrait.jpg'),
            ])
            ->assertSessionHasErrors('photo');

        $this->actingAs($owner)
            ->from(route('member-profile.photos.index'))
            ->post(route('member-profile.photos.store'), [
                'photo' => UploadedFile::fake()->image('portrait.jpg'),
                'user_id' => $anotherUser->getKey(),
                'is_primary' => false,
                'path' => '../public/photo.jpg',
            ])
            ->assertSessionHasErrors(['user_id', 'is_primary', 'path']);

        $this->assertSame(0, $owner->profilePhotos()->count());
        $this->assertSame(0, $anotherUser->profilePhotos()->count());
    }

    public function test_photo_schema_has_owner_constraints_and_access_pair_uniqueness(): void
    {
        $photoForeignKeys = Schema::getForeignKeys('profile_photos');
        $photoIndexes = Schema::getIndexes('profile_photos');
        $requestForeignKeys = Schema::getForeignKeys('profile_photo_access_requests');
        $requestIndexes = Schema::getIndexes('profile_photo_access_requests');
        $statusColumn = collect(Schema::getColumns('profile_photo_access_requests'))
            ->firstWhere('name', 'status');

        $this->assertCount(1, $photoForeignKeys);
        $this->assertContains(['user_id'], array_column($photoForeignKeys, 'columns'));
        $this->assertSame(
            'cascade',
            strtolower(collect($photoForeignKeys)->firstWhere('columns', ['user_id'])['on_delete']),
        );
        $this->assertContains(
            ['user_id', 'is_primary'],
            array_column($photoIndexes, 'columns'),
        );
        $this->assertContains(
            ['primary_user_id'],
            array_column($photoIndexes, 'columns'),
        );
        $this->assertCount(2, $requestForeignKeys);
        $this->assertContains(['owner_user_id'], array_column($requestForeignKeys, 'columns'));
        $this->assertContains(['requester_user_id'], array_column($requestForeignKeys, 'columns'));
        $this->assertSame(
            ['cascade', 'cascade'],
            collect($requestForeignKeys)->pluck('on_delete')->map(strtolower(...))->sort()->values()->all(),
        );
        $this->assertContains(
            ['owner_user_id', 'requester_user_id'],
            array_column($requestIndexes, 'columns'),
        );
        $this->assertSame('pending', trim($statusColumn['default'], "'"));
    }

    public function test_uploaded_photos_are_normalized_private_and_first_photo_is_primary(): void
    {
        $owner = $this->eligibleUser('Owner');
        $photo = $this->upload($owner);

        $this->assertSame('image/webp', $photo->mime_type);
        $this->assertTrue($photo->is_primary);
        $this->assertArrayNotHasKey('path', $photo->toArray());
        Storage::disk('profile_photos')->assertExists($photo->path);
        $this->assertStringStartsWith((string) $owner->getKey().'/', $photo->path);
        $this->assertStringEndsWith('.webp', $photo->path);
        $imageInfo = getimagesize(Storage::disk('profile_photos')->path($photo->path));
        $this->assertNotFalse($imageInfo);
        $this->assertSame('image/webp', $imageInfo['mime']);

        $this->actingAs($owner)
            ->get(route('member-profile.photos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('profile/photos')
                ->has('photos', 1)
                ->where('photos.0.id', $photo->getKey())
                ->where('photos.0.is_primary', true)
                ->missing('photos.0.path')
                ->missing('photos.0.mime_type'));
    }

    public function test_private_photo_is_available_to_owner_only_until_access_is_explicitly_approved(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $photo = $this->upload($owner);
        $url = route('profile-photos.show', [$owner, $photo]);

        $this->actingAs($viewer)->get($url)->assertForbidden();
        $ownerResponse = $this->actingAs($owner)->get($url);
        $ownerResponse->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', $ownerResponse->headers->get('Cache-Control'));
        $ownerPhotoContent = $ownerResponse->getContent();
        $this->assertIsString($ownerPhotoContent);
        $this->assertStringNotContainsString($photo->path, $ownerPhotoContent);

        $accessRequest = $this->requestAccess($viewer, $owner);
        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($viewer)->get($url)->assertOk();

        $this->actingAs($owner)
            ->delete(route('profile-photo-access-requests.revoke', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($viewer)->get($url)->assertForbidden();
    }

    public function test_discovery_shows_incoming_pending_request_controls_only_to_photo_owner(): void
    {
        $owner = $this->eligibleUser('Maryam');
        $requester = $this->eligibleUser('Ahmad');
        $photo = $this->upload($owner);
        $accessRequest = $this->requestAccess($requester, $owner);
        $photoUrl = route('profile-photos.show', [$owner, $photo]);

        $this->actingAs($owner)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $requester->getKey())
                ->where('profiles.data.0.photo_access_status', null)
                ->where('profiles.data.0.incoming_photo_access_request_id', $accessRequest->getKey())
                ->where('profiles.data.0.incoming_photo_access_status', PhotoAccessStatus::Pending->value)
                ->where('profiles.data.0.can_request_photo_access', false)
                ->where('profiles.data.0.primary_photo_url', null));

        $this->actingAs($requester)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', PhotoAccessStatus::Pending->value)
                ->where('profiles.data.0.incoming_photo_access_request_id', null)
                ->where('profiles.data.0.incoming_photo_access_status', null)
                ->where('profiles.data.0.can_request_photo_access', false)
                ->where('profiles.data.0.primary_photo_url', null));

        $this->actingAs($requester)->get($photoUrl)->assertForbidden();
        $this->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertForbidden();
        $this->patch(route('profile-photo-access-requests.reject', $accessRequest))
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($owner)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.incoming_photo_access_request_id', null)
                ->where('profiles.data.0.incoming_photo_access_status', PhotoAccessStatus::Approved->value)
                ->where('profiles.data.0.can_request_photo_access', true));

        $this->actingAs($requester)->get($photoUrl)->assertOk();
        $this->actingAs($requester)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', PhotoAccessStatus::Approved->value)
                ->where('profiles.data.0.incoming_photo_access_request_id', null)
                ->where('profiles.data.0.primary_photo_url', $photoUrl));

        $otherViewer = $this->eligibleUser('Other viewer');
        $this->actingAs($otherViewer)->get($photoUrl)->assertForbidden();
    }

    public function test_blocked_profiles_are_excluded_from_discovery_in_both_directions(): void
    {
        $blocker = $this->eligibleUser('Blocker');
        $blocked = $this->eligibleUser('Blocked');
        $unblocked = $this->eligibleUser('Unblocked');

        $this->actingAs($blocker)
            ->postJson(route('messaging.blocks.store', $blocked))
            ->assertCreated();

        $this->actingAs($blocker)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $unblocked->getKey()));

        $this->actingAs($blocked)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $unblocked->getKey()));
    }

    public function test_blocked_users_cannot_submit_new_photo_access_requests(): void
    {
        $owner = $this->eligibleUser('Owner');
        $requester = $this->eligibleUser('Requester');

        $this->actingAs($owner)
            ->postJson(route('messaging.blocks.store', $requester))
            ->assertCreated();

        $this->actingAs($requester)
            ->from(route('discovery.index'))
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertSessionHasErrors('photo_access');

        $this->assertDatabaseCount('profile_photo_access_requests', 0);
    }

    public function test_suspended_users_cannot_submit_new_photo_access_requests(): void
    {
        $owner = $this->eligibleUser('Active owner');
        $requester = $this->eligibleUser('Active requester');
        $suspendedOwner = $this->eligibleUser('Suspended owner');
        $suspendedRequester = $this->eligibleUser('Suspended requester');
        $suspendedOwner->forceFill(['suspended_at' => now()])->save();
        $suspendedRequester->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($requester)
            ->post(route('profile-photo-access-requests.store', $suspendedOwner))
            ->assertSessionHasErrors('photo_access');

        $this->actingAs($suspendedRequester)
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('profile_photo_access_requests', 0);
    }

    public function test_suspended_photo_owner_temporarily_loses_approved_photo_access_until_expiry(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $photo = $this->upload($owner);
        $accessRequest = $this->requestAccess($viewer, $owner);
        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));
        $photoUrl = route('profile-photos.show', [$owner, $photo]);
        $expiresAt = now()->addMinute();

        $owner->forceFill([
            'suspended_at' => now(),
            'suspension_expires_at' => $expiresAt,
        ])->save();

        $this->actingAs($viewer)->get($photoUrl)->assertForbidden();
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);

        $this->travelTo($expiresAt->copy()->addSecond());
        $this->actingAs($viewer)->get($photoUrl)->assertOk();
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);
        $this->travelBack();
    }

    public function test_reactivation_restores_approved_photo_access_without_changing_the_approval(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $photo = $this->upload($owner);
        $accessRequest = $this->requestAccess($viewer, $owner);
        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));
        $photoUrl = route('profile-photos.show', [$owner, $photo]);
        $owner->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($viewer)->get($photoUrl)->assertForbidden();
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)
            ->postJson(route('admin.users.reactivate', $owner), [
                'reason' => 'Review completed.',
            ])
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');

        $this->actingAs($viewer)->get($photoUrl)->assertOk();
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);
    }

    public function test_pending_photo_access_requests_cannot_be_approved_after_either_user_blocks(): void
    {
        foreach (['owner', 'requester'] as $blockerRole) {
            $owner = $this->eligibleUser('Owner '.$blockerRole);
            $requester = $this->eligibleUser('Requester '.$blockerRole);
            $accessRequest = $this->requestAccess($requester, $owner);
            $blocker = $blockerRole === 'owner' ? $owner : $requester;
            $blocked = $blockerRole === 'owner' ? $requester : $owner;

            $this->actingAs($blocker)
                ->postJson(route('messaging.blocks.store', $blocked))
                ->assertCreated();

            $this->actingAs($owner)
                ->from(route('member-profile.photos.index'))
                ->patch(route('profile-photo-access-requests.approve', $accessRequest))
                ->assertSessionHasErrors('photo_access');

            $this->assertSame(
                PhotoAccessStatus::Pending,
                $accessRequest->fresh()->status,
            );
        }
    }

    public function test_blocking_denies_previously_approved_photo_access_until_unblocked(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $photo = $this->upload($owner);
        $accessRequest = $this->requestAccess($viewer, $owner);
        $photoUrl = route('profile-photos.show', [$owner, $photo]);

        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($viewer)->get($photoUrl)->assertOk();

        $blockId = $this->actingAs($owner)
            ->postJson(route('messaging.blocks.store', $viewer))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($viewer)->get($photoUrl)->assertForbidden();
        $this->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 0));

        $this->actingAs($owner)
            ->deleteJson(route('messaging.blocks.destroy', $blockId))
            ->assertOk()
            ->assertJsonPath('data.unblocked', true);

        $this->actingAs($viewer)->get($photoUrl)->assertOk();
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);
    }

    public function test_photo_route_checks_owner_binding_and_photo_ownership(): void
    {
        $owner = $this->eligibleUser('Owner');
        $otherOwner = $this->eligibleUser('Other owner');
        $photo = $this->upload($owner);

        $this->actingAs($owner)
            ->get(route('profile-photos.show', [$otherOwner, $photo]))
            ->assertNotFound();
    }

    public function test_photo_access_is_independent_in_both_directions_and_full_size_delivery_is_authorized(): void
    {
        $ahmad = $this->eligibleUser('Ahmad');
        $maryam = $this->eligibleUser('Maryam');
        $ahmadPhoto = $this->upload($ahmad);
        $maryamPhoto = $this->upload($maryam);
        $ahmadPhotoUrl = route('profile-photos.show', [$ahmad, $ahmadPhoto]);
        $maryamPhotoUrl = route('profile-photos.show', [$maryam, $maryamPhoto]);

        $ahmadToMaryam = $this->requestAccess($ahmad, $maryam);
        $this->actingAs($maryam)
            ->patch(route('profile-photo-access-requests.approve', $ahmadToMaryam))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($ahmad)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', PhotoAccessStatus::Approved->value)
                ->where('profiles.data.0.primary_photo_url', $maryamPhotoUrl));
        $this->actingAs($ahmad)
            ->get($maryamPhotoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($maryam)->get($ahmadPhotoUrl)->assertForbidden();
        $this->actingAs($maryam)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', null)
                ->where('profiles.data.0.primary_photo_url', null)
                ->where('profiles.data.0.can_request_photo_access', true));

        $maryamToAhmad = $this->requestAccess($maryam, $ahmad);
        $this->assertSame($ahmad->getKey(), $maryamToAhmad->owner_user_id);
        $this->assertSame($maryam->getKey(), $maryamToAhmad->requester_user_id);
        $this->actingAs($ahmad)
            ->patch(route('profile-photo-access-requests.approve', $maryamToAhmad))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->actingAs($maryam)->get($ahmadPhotoUrl)->assertOk();
        $this->actingAs($maryam)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', PhotoAccessStatus::Approved->value)
                ->where('profiles.data.0.primary_photo_url', $ahmadPhotoUrl));
    }

    public function test_discovery_handles_profiles_without_uploaded_photos_without_exposing_a_photo_url(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');

        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('profiles.data', 1)
                ->where('profiles.data.0.user_id', $owner->getKey())
                ->where('profiles.data.0.primary_photo_url', null)
                ->where('profiles.data.0.photo_access_status', null));
    }

    public function test_owner_can_delete_photos_and_primary_selection_moves_to_remaining_photo(): void
    {
        $owner = $this->eligibleUser('Owner');
        $firstPhoto = $this->upload($owner);
        $secondPhoto = $this->upload($owner);

        $this->assertTrue($firstPhoto->fresh()->is_primary);

        $this->actingAs($owner)
            ->patch(route('member-profile.photos.primary', $secondPhoto))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->assertFalse($firstPhoto->fresh()->is_primary);
        $this->assertTrue($secondPhoto->fresh()->is_primary);

        $this->actingAs($owner)
            ->delete(route('member-profile.photos.destroy', $secondPhoto))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->assertTrue($firstPhoto->fresh()->is_primary);
        $cleanup = \Illuminate\Support\Facades\DB::table('orphan_file_cleanups')
            ->where('disk', 'profile_photos')
            ->where('relative_path', $secondPhoto->path)
            ->first();
        $this->assertNotNull($cleanup);
        $this->assertSame('pending', $cleanup->status);
        $this->assertSame($owner->getKey(), (int) $cleanup->owner_user_id);
        Storage::disk('profile_photos')->assertExists($secondPhoto->path);

        $otherUser = $this->eligibleUser('Other user');
        $this->actingAs($otherUser)
            ->delete(route('member-profile.photos.destroy', $firstPhoto))
            ->assertForbidden();
        $this->assertDatabaseHas('profile_photos', ['id' => $firstPhoto->getKey()]);
    }

    public function test_access_requests_require_eligible_profiles_and_prevent_duplicates(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');

        $this->actingAs($owner)
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertSessionHasErrors('photo_access');
        $this->actingAs($viewer)
            ->post(route('profile-photo-access-requests.store', $viewer))
            ->assertSessionHasErrors('photo_access');

        $this->actingAs($viewer)
            ->from(route('discovery.index'))
            ->post(route('profile-photo-access-requests.store', $owner), [
                'owner_user_id' => $viewer->getKey(),
                'requester_user_id' => $owner->getKey(),
                'status' => PhotoAccessStatus::Approved->value,
            ])
            ->assertSessionHasErrors([
                'owner_user_id',
                'requester_user_id',
                'status',
            ]);

        $this->actingAs($viewer)
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertRedirect();
        $this->actingAs($viewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.photo_access_status', PhotoAccessStatus::Pending->value)
                ->where('profiles.data.0.can_request_photo_access', false));
        $this->actingAs($viewer)
            ->from(route('discovery.index'))
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertSessionHasErrors('photo_access');

        $this->assertDatabaseCount('profile_photo_access_requests', 1);
    }

    public function test_owner_can_reject_a_request_and_requester_can_submit_a_new_request_later(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $photo = $this->upload($owner);
        $accessRequest = $this->requestAccess($viewer, $owner);
        $photoUrl = route('profile-photos.show', [$owner, $photo]);

        $this->actingAs($owner)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.incoming_photo_access_request_id', $accessRequest->getKey())
                ->where('profiles.data.0.incoming_photo_access_status', PhotoAccessStatus::Pending->value)
                ->where('profiles.data.0.can_request_photo_access', false));

        $this->actingAs($viewer)->get($photoUrl)->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.reject', $accessRequest))
            ->assertRedirect(route('member-profile.photos.index'));

        $this->assertSame(PhotoAccessStatus::Rejected, $accessRequest->fresh()->status);
        $this->actingAs($owner)
            ->get(route('discovery.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.incoming_photo_access_request_id', null)
                ->where('profiles.data.0.incoming_photo_access_status', PhotoAccessStatus::Rejected->value)
                ->where('profiles.data.0.can_request_photo_access', true));

        $this->actingAs($viewer)->get($photoUrl)->assertForbidden();
        $this->actingAs($viewer)
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertRedirect();

        $this->assertSame(1, ProfilePhotoAccessRequest::query()->count());
        $this->assertSame(PhotoAccessStatus::Pending, $accessRequest->fresh()->status);
    }

    public function test_access_request_ids_cannot_be_manipulated_and_only_owner_can_respond(): void
    {
        $owner = $this->eligibleUser('Owner');
        $viewer = $this->eligibleUser('Viewer');
        $otherUser = $this->eligibleUser('Other');
        $accessRequest = $this->requestAccess($viewer, $owner);

        $this->actingAs($viewer)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertForbidden();
        $this->patch(route('profile-photo-access-requests.reject', $accessRequest))
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest))
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('profile-photo-access-requests.approve', $accessRequest), [
                'requester_user_id' => $otherUser->getKey(),
                'owner_user_id' => $otherUser->getKey(),
                'status' => PhotoAccessStatus::Rejected->value,
            ])
            ->assertRedirect(route('member-profile.photos.index'));

        $this->assertSame($owner->getKey(), $accessRequest->fresh()->owner_user_id);
        $this->assertSame($viewer->getKey(), $accessRequest->fresh()->requester_user_id);
        $this->assertSame(PhotoAccessStatus::Approved, $accessRequest->fresh()->status);
    }

    public function test_accepted_interests_and_family_permissions_do_not_grant_photo_access(): void
    {
        $owner = $this->eligibleUser('Owner');
        $interestViewer = $this->eligibleUser('Interest viewer');
        $familyViewer = $this->eligibleUser('Family viewer');
        $photo = $this->upload($owner);

        $interest = new Interest;
        $interest->sender_user_id = $owner->getKey();
        $interest->recipient_user_id = $interestViewer->getKey();
        $interest->status = InterestStatus::Accepted;
        $interest->responded_at = Carbon::now();
        $interest->save();

        $invitation = new FamilyInvitation;
        $invitation->owner_user_id = $owner->getKey();
        $invitation->invited_user_id = $familyViewer->getKey();
        $invitation->relationship_type = 'sibling';
        $invitation->status = FamilyInvitationStatus::Accepted;
        $invitation->permissions = ['view_limited_profile'];
        $invitation->responded_at = Carbon::now();
        $invitation->save();

        $url = route('profile-photos.show', [$owner, $photo]);
        $this->actingAs($interestViewer)->get($url)->assertForbidden();
        $this->actingAs($familyViewer)->get($url)->assertForbidden();
        $this->assertDatabaseCount('profile_photo_access_requests', 0);

        $this->actingAs($interestViewer)
            ->get(route('discovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profiles.data.0.primary_photo_url', null));
    }

    private function upload(User $owner): ProfilePhoto
    {
        $this->actingAs($owner)
            ->post(route('member-profile.photos.store'), [
                'photo' => UploadedFile::fake()->image('portrait.jpg', 640, 480),
            ])
            ->assertRedirect(route('member-profile.photos.index'));

        return $owner->profilePhotos()->latest('id')->firstOrFail();
    }

    private function requestAccess(User $requester, User $owner): ProfilePhotoAccessRequest
    {
        $this->actingAs($requester)
            ->post(route('profile-photo-access-requests.store', $owner))
            ->assertRedirect();

        return ProfilePhotoAccessRequest::query()
            ->where('requester_user_id', $requester->getKey())
            ->where('owner_user_id', $owner->getKey())
            ->firstOrFail();
    }

    private function eligibleUser(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->profile()->create([
            'full_name' => $name,
            'gender' => 'female',
            'date_of_birth' => '1990-06-15',
            'country' => 'Afghanistan',
            'city' => 'Kabul',
            'education' => 'Bachelor degree',
            'occupation' => 'Teacher',
            'marital_status' => 'never_married',
            'bio' => 'Private introduction.',
        ]);

        return $user;
    }
}
