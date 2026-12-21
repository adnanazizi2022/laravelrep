<?php

namespace App\Services;

use App\Models\ProfilePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfilePhotoService
{
    public function __construct(
        private readonly ProfileEligibility $eligibility,
    ) {}

    public function upload(User $owner, UploadedFile $file): ProfilePhoto
    {
        if (! $this->eligibility->isEligible($owner)) {
            throw ValidationException::withMessages([
                'photo' => [__('validation.profile_photos.ineligible')],
            ]);
        }

        $contents = $this->normalize($file);
        $path = $owner->getKey().'/'.Str::uuid().'.webp';
        $disk = Storage::disk('profile_photos');
        $cleanup = app(OrphanFileCleanupService::class);

        $reservationToken = DB::transaction(function () use ($owner, $path, $cleanup): string {
            $lockedOwner = User::query()
                ->whereKey($owner->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOwner->isDeletionPending() || ! $this->eligibility->isEligible($lockedOwner)) {
                throw ValidationException::withMessages([
                    'photo' => [
                        $lockedOwner->isDeletionPending()
                            ? __('validation.account_deletion.in_progress')
                            : __('validation.profile_photos.ineligible'),
                    ],
                ]);
            }

            $token = $cleanup->reserveUpload('profile_photos', $path, (int) $lockedOwner->getKey());
            if ($token === null) {
                throw new RuntimeException('The private profile photo upload could not be registered.');
            }

            return $token;
        }, attempts: 3);

        try {
            app(StorageInventoryService::class)->assertStorageHealthy('profile_photos');
            if (! $disk->put($path, $contents, ['visibility' => 'private'])) {
                throw new RuntimeException('The private profile photo could not be stored.');
            }
            app(StorageInventoryService::class)->assertStorageHealthy('profile_photos', $path);

            return DB::transaction(function () use ($owner, $path, $cleanup, $reservationToken): ProfilePhoto {
                $lockedOwner = User::query()
                    ->whereKey($owner->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedOwner->isDeletionPending()) {
                    throw ValidationException::withMessages([
                        'photo' => [__('validation.account_deletion.in_progress')],
                    ]);
                }

                if (! $this->eligibility->isEligible($lockedOwner)) {
                    throw ValidationException::withMessages([
                        'photo' => [__('validation.profile_photos.ineligible')],
                    ]);
                }

                $count = ProfilePhoto::query()->where('user_id', $owner->getKey())->count();

                if ($count >= (int) config('profile.photos.max_per_user')) {
                    throw ValidationException::withMessages([
                        'photo' => [__('validation.profile_photos.limit')],
                    ]);
                }

                if (! $cleanup->completeReservation('profile_photos', $path, $reservationToken, (int) $lockedOwner->getKey())) {
                    throw new RuntimeException('The private profile photo upload registration was lost.');
                }

                $photo = new ProfilePhoto;
                $photo->user_id = $owner->getKey();
                $photo->path = $path;
                $photo->mime_type = 'image/webp';
                $photo->is_primary = $count === 0;
                $photo->save();

                return $photo;
            }, attempts: 3);
        } catch (Throwable $exception) {
            // If the DB commit succeeded, the reservation was removed atomically
            // with the Photo row; this token-scoped update then safely does nothing.
            $cleanup->activateReservation('profile_photos', $path, $reservationToken, (int) $owner->getKey());

            throw $exception;
        }
    }

    public function setPrimary(User $owner, ProfilePhoto $photo): ProfilePhoto
    {
        return DB::transaction(function () use ($owner, $photo): ProfilePhoto {
            User::query()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail(['id']);
            $ownedPhoto = ProfilePhoto::query()
                ->whereKey($photo->getKey())
                ->where('user_id', $owner->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($owner)->authorize('update', $ownedPhoto);

            ProfilePhoto::query()
                ->where('user_id', $owner->getKey())
                ->update(['is_primary' => false]);
            $ownedPhoto->is_primary = true;
            $ownedPhoto->save();

            return $ownedPhoto;
        }, attempts: 3);
    }

    public function delete(User $owner, ProfilePhoto $photo): void
    {
        DB::transaction(function () use ($owner, $photo): void {
            User::query()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail(['id']);
            $coordination = app(StorageCoordinationService::class)->lock();
            if ($coordination->active_deletion_run_id !== null) {
                throw new RuntimeException('Profile photo changes are paused by account deletion coordination.');
            }
            $path = (string) $photo->path;
            $cleanup = app(OrphanFileCleanupService::class);
            if (! $cleanup->enqueueWithinTransaction('profile_photos', $path, null, (int) $owner->getKey())) {
                throw new RuntimeException('The private profile photo cleanup could not be queued.');
            }
            $ownedPhoto = ProfilePhoto::query()
                ->whereKey($photo->getKey())
                ->where('user_id', $owner->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($owner)->authorize('delete', $ownedPhoto);
            $wasPrimary = $ownedPhoto->is_primary;
            $ownedPhoto->delete();

            if ($wasPrimary) {
                $replacement = ProfilePhoto::query()
                    ->where('user_id', $owner->getKey())
                    ->orderBy('id')
                    ->first();

                if ($replacement !== null) {
                    $replacement->is_primary = true;
                    $replacement->save();
                }
            }

        }, attempts: 3);
    }

    private function normalize(UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw new RuntimeException('The GD WebP image functions are required for private profile photos.');
        }

        $imageInfo = getimagesize($file->getRealPath());
        $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
        $maximumDimension = (int) config('profile.photos.max_dimension');
        $maximumPixels = (int) config('profile.photos.max_pixels');

        if ($imageInfo === false
            || ! in_array($imageInfo[2], $allowedTypes, true)
            || $imageInfo[0] > $maximumDimension
            || $imageInfo[1] > $maximumDimension
            || $maximumPixels < $imageInfo[0] * $imageInfo[1]) {
            throw ValidationException::withMessages([
                'photo' => [__('validation.profile_photos.invalid_image')],
            ]);
        }

        $uploadedContents = file_get_contents($file->getRealPath());

        if ($uploadedContents === false) {
            throw new RuntimeException('The uploaded profile photo could not be read.');
        }

        $source = @imagecreatefromstring($uploadedContents);

        if ($source === false) {
            throw ValidationException::withMessages([
                'photo' => [__('validation.profile_photos.invalid_image')],
            ]);
        }

        $maxDimension = (int) config('profile.photos.normalized_max_dimension');
        $scale = min(1, $maxDimension / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $normalized = imagecreatetruecolor($width, $height);
        imagealphablending($normalized, false);
        imagesavealpha($normalized, true);
        $transparent = imagecolorallocatealpha($normalized, 0, 0, 0, 127);

        if ($transparent === false) {
            throw new RuntimeException('The normalized profile photo canvas could not be initialized.');
        }

        imagefill($normalized, 0, 0, $transparent);
        imagecopyresampled(
            $normalized,
            $source,
            0,
            0,
            0,
            0,
            $width,
            $height,
            imagesx($source),
            imagesy($source),
        );

        ob_start();
        $encoded = imagewebp($normalized, null, 84);
        $contents = ob_get_clean();
        imagedestroy($source);
        imagedestroy($normalized);

        if (! $encoded || ! is_string($contents) || $contents === '') {
            throw new RuntimeException('The uploaded profile photo could not be normalized.');
        }

        return $contents;
    }
}
