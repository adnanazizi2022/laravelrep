import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Check,
    ImagePlus,
    Images,
    Star,
    Trash2,
    UserRound,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useLanguage } from '@/lib/language';
import { show as profileShow } from '@/routes/member-profile';
import {
    approve as approveAccessRequest,
    reject as rejectAccessRequest,
    revoke as revokeAccessRequest,
} from '@/routes/profile-photo-access-requests';
import {
    destroy as deletePhoto,
    primary as setPrimaryPhoto,
    store as uploadPhoto,
} from '@/routes/member-profile/photos';

type ProfilePhoto = {
    id: number;
    is_primary: boolean;
    url: string;
};

type PhotoAccessStatus = 'pending' | 'approved' | 'rejected' | 'revoked';

type PhotoAccessRequest = {
    id: number;
    status: PhotoAccessStatus;
    created_at: string | null;
    requester: {
        id: number;
        name: string;
    };
};

type Props = {
    photos: ProfilePhoto[];
    accessRequests: PhotoAccessRequest[];
    eligible: boolean;
    maxPhotos: number;
};

export default function ProfilePhotos({
    photos,
    accessRequests,
    eligible,
    maxPhotos,
}: Props) {
    const { messages, locale } = useLanguage();
    const text = messages.profile;
    const discoveryText = messages.discovery;
    const form = useForm<{ photo: File | null }>({ photo: null });
    const [processingAction, setProcessingAction] = useState<string | null>(
        null,
    );

    const statusLabels: Record<PhotoAccessStatus, string> = {
        pending: discoveryText.photoAccessPending,
        approved: discoveryText.photoAccessApproved,
        rejected: discoveryText.photoAccessRejected,
        revoked: discoveryText.photoAccessRevoked,
    };

    function submitUpload(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(uploadPhoto().url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function updateAccessRequest(
        request: PhotoAccessRequest,
        action: 'approve' | 'reject' | 'revoke',
    ) {
        const key = `${action}:${request.id}`;
        setProcessingAction(key);
        const options = {
            preserveScroll: true,
            onFinish: () => setProcessingAction(null),
        };

        if (action === 'approve') {
            router.patch(
                approveAccessRequest({
                    accessRequest: request.id,
                }).url,
                {},
                options,
            );
        } else if (action === 'reject') {
            router.patch(
                rejectAccessRequest({
                    accessRequest: request.id,
                }).url,
                {},
                options,
            );
        } else {
            router.delete(
                revokeAccessRequest({
                    accessRequest: request.id,
                }).url,
                options,
            );
        }
    }

    function removePhoto(photo: ProfilePhoto) {
        if (!window.confirm(text.confirmRemove)) {
            return;
        }

        const key = `remove:${photo.id}`;
        setProcessingAction(key);
        router.delete(deletePhoto({ profilePhoto: photo.id }).url, {
            preserveScroll: true,
            onFinish: () => setProcessingAction(null),
        });
    }

    function makePrimary(photo: ProfilePhoto) {
        const key = `primary:${photo.id}`;
        setProcessingAction(key);
        router.patch(
            setPrimaryPhoto({ profilePhoto: photo.id }).url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingAction(null),
            },
        );
    }

    return (
        <>
            <Head title={text.photosTitle} />
            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
                <header className="flex flex-col gap-4 rounded-3xl border border-primary/10 bg-card px-6 py-7 shadow-sm sm:flex-row sm:items-end sm:justify-between sm:px-8">
                    <div className="space-y-3">
                        <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Images aria-hidden="true" />
                        </div>
                        <div className="space-y-2">
                            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                                {text.photosTitle}
                            </h1>
                            <p className="max-w-2xl text-muted-foreground">
                                {text.photosDescription}
                            </p>
                        </div>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={profileShow()}>{text.showTitle}</Link>
                    </Button>
                </header>

                {!eligible && (
                    <div
                        role="status"
                        className="space-y-1 rounded-2xl border border-border/70 bg-muted/50 px-5 py-4 text-sm text-muted-foreground"
                    >
                        <p className="font-medium text-foreground">
                            {text.notEligible}
                        </p>
                        <p>{text.eligibleOnly}</p>
                    </div>
                )}

                <Card className="overflow-hidden">
                    <CardHeader className="border-b border-border/70 bg-muted/25">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-xl font-semibold">
                                {text.photosTitle}
                            </h2>
                            <Badge variant="outline">
                                {photos.length} / {maxPhotos}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {text.photoLimit.replace(
                                '{count}',
                                String(maxPhotos),
                            )}
                        </p>
                    </CardHeader>
                    <CardContent className="space-y-6 pt-6">
                        <form
                            onSubmit={submitUpload}
                            className="flex flex-col gap-3 rounded-2xl bg-muted/50 p-4 sm:flex-row sm:items-end"
                        >
                            <div className="min-w-0 flex-1 space-y-2">
                                <label
                                    htmlFor="profile-photo"
                                    className="text-sm font-medium"
                                >
                                    {text.choosePhoto}
                                </label>
                                <Input
                                    id="profile-photo"
                                    type="file"
                                    accept="image/*"
                                    onChange={(event) =>
                                        form.setData(
                                            'photo',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                    disabled={
                                        !eligible ||
                                        photos.length >= maxPhotos ||
                                        form.processing
                                    }
                                    aria-invalid={Boolean(form.errors.photo)}
                                />
                                <InputError message={form.errors.photo} />
                            </div>
                            <Button
                                type="submit"
                                disabled={
                                    !eligible ||
                                    !form.data.photo ||
                                    photos.length >= maxPhotos ||
                                    form.processing
                                }
                            >
                                <ImagePlus aria-hidden="true" />
                                {form.processing
                                    ? text.uploadingPhoto
                                    : text.uploadPhoto}
                            </Button>
                        </form>

                        {photos.length > 0 ? (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {photos.map((photo) => (
                                    <article
                                        key={photo.id}
                                        className="overflow-hidden rounded-2xl border border-border/70 bg-card"
                                    >
                                        <div className="relative aspect-[4/3] bg-muted">
                                            <img
                                                src={photo.url}
                                                alt={
                                                    photo.is_primary
                                                        ? text.primaryPhoto
                                                        : text.photosTitle
                                                }
                                                className="size-full object-cover"
                                                loading="lazy"
                                            />
                                            {photo.is_primary && (
                                                <Badge className="absolute start-3 top-3 gap-1">
                                                    <Star
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                    {text.primaryPhoto}
                                                </Badge>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap gap-2 p-3">
                                            {!photo.is_primary && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        !eligible ||
                                                        processingAction !==
                                                            null
                                                    }
                                                    onClick={() =>
                                                        makePrimary(photo)
                                                    }
                                                >
                                                    <Star aria-hidden="true" />
                                                    {processingAction ===
                                                    `primary:${photo.id}`
                                                        ? text.settingPrimary
                                                        : text.setPrimary}
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    processingAction !== null
                                                }
                                                onClick={() =>
                                                    removePhoto(photo)
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                                {processingAction ===
                                                `remove:${photo.id}`
                                                    ? text.removingPhoto
                                                    : text.removePhoto}
                                            </Button>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-border px-5 py-12 text-center">
                                <span className="flex size-12 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                                    <UserRound
                                        className="size-6"
                                        aria-hidden="true"
                                    />
                                </span>
                                <p className="text-sm text-muted-foreground">
                                    {text.noPhotos}
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <section className="space-y-4">
                    <div className="flex items-center gap-3">
                        <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <UserRound aria-hidden="true" />
                        </span>
                        <h2 className="text-xl font-semibold">
                            {text.accessRequests}
                        </h2>
                    </div>
                    {accessRequests.length ? (
                        <div className="grid gap-4 md:grid-cols-2">
                            {accessRequests.map((request) => (
                                <Card key={request.id}>
                                    <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                                        <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                                            <UserRound aria-hidden="true" />
                                        </div>
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <p className="font-medium break-words">
                                                {text.requestFrom.replace(
                                                    '{name}',
                                                    request.requester.name,
                                                )}
                                            </p>
                                            {request.created_at && (
                                                <time
                                                    dateTime={
                                                        request.created_at
                                                    }
                                                    className="block text-sm text-muted-foreground"
                                                >
                                                    {new Date(
                                                        request.created_at,
                                                    ).toLocaleDateString(
                                                        locale,
                                                    )}
                                                </time>
                                            )}
                                        </div>
                                        <Badge
                                            variant={
                                                request.status === 'pending'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {statusLabels[request.status]}
                                        </Badge>
                                        {eligible &&
                                            request.status === 'pending' && (
                                                <div className="flex gap-2">
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            processingAction !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            updateAccessRequest(
                                                                request,
                                                                'approve',
                                                            )
                                                        }
                                                    >
                                                        <Check aria-hidden="true" />
                                                        {processingAction ===
                                                        `approve:${request.id}`
                                                            ? text.approvingRequest
                                                            : text.approve}
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            processingAction !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            updateAccessRequest(
                                                                request,
                                                                'reject',
                                                            )
                                                        }
                                                    >
                                                        <X aria-hidden="true" />
                                                        {processingAction ===
                                                        `reject:${request.id}`
                                                            ? text.rejectingRequest
                                                            : text.reject}
                                                    </Button>
                                                </div>
                                            )}
                                        {eligible &&
                                            request.status === 'approved' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        processingAction !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        updateAccessRequest(
                                                            request,
                                                            'revoke',
                                                        )
                                                    }
                                                >
                                                    {processingAction ===
                                                    `revoke:${request.id}`
                                                        ? text.revokingAccess
                                                        : text.revoke}
                                                </Button>
                                            )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    ) : (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {text.noAccessRequests}
                            </CardContent>
                        </Card>
                    )}
                </section>
            </main>
        </>
    );
}
