import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Expand,
    GraduationCap,
    Heart,
    Image as ImageIcon,
    LockKeyhole,
    MapPin,
    Search,
    UserRound,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLanguage } from '@/lib/language';
import { index as discovery } from '@/routes/discovery';
import { store as sendInterest } from '@/routes/interests';
import {
    approve as approvePhotoAccess,
    reject as rejectPhotoAccess,
} from '@/routes/profile-photo-access-requests';
import { store as requestPhotoAccess } from '@/routes/profile-photo-access-requests';

type DiscoveryFilters = {
    min_age: string;
    max_age: string;
    country: string;
    city: string;
    education: string;
    marital_status: string;
};

type DiscoveryProfile = {
    user_id: number;
    full_name: string;
    gender: 'female' | 'male' | 'other';
    age: number;
    country: string;
    city: string;
    education: string | null;
    marital_status: 'never_married' | 'divorced' | 'widowed';
    interest_status: 'pending' | 'accepted' | 'rejected' | 'withdrawn' | null;
    incoming_active: boolean;
    can_send_interest: boolean;
    primary_photo_url: string | null;
    photo_access_status: 'pending' | 'approved' | 'rejected' | 'revoked' | null;
    incoming_photo_access_request_id: number | null;
    incoming_photo_access_status:
        | 'pending'
        | 'approved'
        | 'rejected'
        | 'revoked'
        | null;
    can_request_photo_access: boolean;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type DiscoveryPageProps = {
    profiles: {
        data: DiscoveryProfile[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: DiscoveryFilters;
    minimumMarriageAge: number;
};

export default function DiscoveryIndex({
    profiles,
    filters,
    minimumMarriageAge,
}: DiscoveryPageProps) {
    const { messages, direction } = useLanguage();
    const text = messages.discovery;
    const interestText = messages.interests;
    const profileText = messages.profile;
    const form = useForm<DiscoveryFilters>(filters);
    const [processingRecipient, setProcessingRecipient] = useState<
        number | null
    >(null);
    const [processingPhotoRequest, setProcessingPhotoRequest] = useState<
        number | null
    >(null);
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;

    const statusLabels = {
        never_married: profileText.neverMarried,
        divorced: profileText.divorced,
        widowed: profileText.widowed,
    };
    const genderLabels = {
        female: profileText.female,
        male: profileText.male,
        other: profileText.other,
    };
    const interestStatusLabels = {
        pending: interestText.pending,
        accepted: interestText.accepted,
        rejected: interestText.rejected,
        withdrawn: interestText.withdrawn,
    };
    const photoStatusLabels = {
        pending: text.photoAccessPending,
        approved: text.photoAccessApproved,
        rejected: text.photoAccessRejected,
        revoked: text.photoAccessRevoked,
    };

    function send(profile: DiscoveryProfile) {
        setProcessingRecipient(profile.user_id);
        router.post(
            sendInterest({ recipient: profile.user_id }).url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingRecipient(null),
            },
        );
    }

    function requestPhotos(profile: DiscoveryProfile) {
        setProcessingPhotoRequest(profile.user_id);
        router.post(
            requestPhotoAccess({ owner: profile.user_id }).url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingPhotoRequest(null),
            },
        );
    }

    function respondToPhotoRequest(
        profile: DiscoveryProfile,
        action: 'approve' | 'reject',
    ) {
        const requestId = profile.incoming_photo_access_request_id;
        if (requestId === null) {
            return;
        }

        setProcessingPhotoRequest(profile.user_id);
        const route =
            action === 'approve' ? approvePhotoAccess : rejectPhotoAccess;
        router.patch(
            route({ accessRequest: requestId }).url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingPhotoRequest(null),
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.get(discovery().url, {
            preserveScroll: true,
            preserveState: true,
        });
    }

    function format(text: string, values: Record<string, string | number>) {
        return Object.entries(values).reduce(
            (result, [key, value]) => result.replace(`{${key}}`, String(value)),
            text,
        );
    }

    return (
        <>
            <Head title={text.title} />
            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-7 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
                <header className="space-y-3 rounded-3xl border border-primary/10 bg-card px-6 py-7 shadow-sm sm:px-8">
                    <p className="text-sm font-semibold tracking-wide text-primary">
                        {messages.navigation.brand}
                    </p>
                    <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                        {text.title}
                    </h1>
                    <p className="text-muted-foreground">{text.description}</p>
                    <p className="text-sm text-muted-foreground">
                        {text.privacyNote}
                    </p>
                    <InputError message={errors.interest} />
                </header>

                <Card className="overflow-hidden">
                    <CardHeader className="border-b border-border/70 bg-muted/25 py-5">
                        <h2 className="text-lg font-semibold">
                            {text.filters}
                        </h2>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-5">
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div className="space-y-2">
                                    <label
                                        htmlFor="min_age"
                                        className="text-sm font-medium"
                                    >
                                        {text.minimumAge}
                                    </label>
                                    <Input
                                        id="min_age"
                                        name="min_age"
                                        type="number"
                                        min={minimumMarriageAge}
                                        max={120}
                                        value={form.data.min_age}
                                        onChange={(event) =>
                                            form.setData(
                                                'min_age',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.min_age,
                                        )}
                                        aria-describedby={
                                            form.errors.min_age
                                                ? 'min-age-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="min-age-error"
                                        message={form.errors.min_age}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="max_age"
                                        className="text-sm font-medium"
                                    >
                                        {text.maximumAge}
                                    </label>
                                    <Input
                                        id="max_age"
                                        name="max_age"
                                        type="number"
                                        min={minimumMarriageAge}
                                        max={120}
                                        value={form.data.max_age}
                                        onChange={(event) =>
                                            form.setData(
                                                'max_age',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.max_age,
                                        )}
                                        aria-describedby={
                                            form.errors.max_age
                                                ? 'max-age-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="max-age-error"
                                        message={form.errors.max_age}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="country"
                                        className="text-sm font-medium"
                                    >
                                        {text.country}
                                    </label>
                                    <Input
                                        id="country"
                                        name="country"
                                        maxLength={100}
                                        value={form.data.country}
                                        onChange={(event) =>
                                            form.setData(
                                                'country',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.country,
                                        )}
                                    />
                                    <InputError message={form.errors.country} />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="city"
                                        className="text-sm font-medium"
                                    >
                                        {text.city}
                                    </label>
                                    <Input
                                        id="city"
                                        name="city"
                                        maxLength={100}
                                        value={form.data.city}
                                        onChange={(event) =>
                                            form.setData(
                                                'city',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(form.errors.city)}
                                    />
                                    <InputError message={form.errors.city} />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="education"
                                        className="text-sm font-medium"
                                    >
                                        {text.education}
                                    </label>
                                    <Input
                                        id="education"
                                        name="education"
                                        maxLength={150}
                                        value={form.data.education}
                                        onChange={(event) =>
                                            form.setData(
                                                'education',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.education,
                                        )}
                                    />
                                    <InputError
                                        message={form.errors.education}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="marital_status"
                                        className="text-sm font-medium"
                                    >
                                        {text.maritalStatus}
                                    </label>
                                    <Select
                                        value={
                                            form.data.marital_status || 'any'
                                        }
                                        onValueChange={(value) =>
                                            form.setData(
                                                'marital_status',
                                                value === 'any' ? '' : value,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="marital_status"
                                            className="w-full"
                                            aria-invalid={Boolean(
                                                form.errors.marital_status,
                                            )}
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="any">
                                                {text.anyValue}
                                            </SelectItem>
                                            <SelectItem value="never_married">
                                                {profileText.neverMarried}
                                            </SelectItem>
                                            <SelectItem value="divorced">
                                                {profileText.divorced}
                                            </SelectItem>
                                            <SelectItem value="widowed">
                                                {profileText.widowed}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={form.errors.marital_status}
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap gap-3">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Search aria-hidden="true" />
                                    {form.processing
                                        ? text.searching
                                        : text.search}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={discovery()}>{text.reset}</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <section
                    aria-labelledby="discovery-results"
                    className="space-y-4"
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2
                            id="discovery-results"
                            className="text-xl font-semibold"
                        >
                            {text.results}
                        </h2>
                        <p
                            aria-live="polite"
                            className="text-sm text-muted-foreground"
                        >
                            {format(text.resultCount, {
                                count: profiles.total,
                            })}
                        </p>
                    </div>

                    {profiles.data.length > 0 ? (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {profiles.data.map((profile) => (
                                <Card
                                    key={profile.user_id}
                                    className="h-full overflow-hidden transition-[border-color,box-shadow] hover:border-primary/25 hover:shadow-md"
                                >
                                    <div className="relative flex h-52 items-center justify-center overflow-hidden bg-muted/70">
                                        {profile.primary_photo_url ? (
                                            <>
                                                <img
                                                    src={
                                                        profile.primary_photo_url
                                                    }
                                                    alt={profile.full_name}
                                                    className="size-full object-cover"
                                                    loading="lazy"
                                                />
                                                <Dialog>
                                                    <DialogTrigger asChild>
                                                        <Button
                                                            type="button"
                                                            variant="secondary"
                                                            size="icon"
                                                            aria-label={
                                                                text.viewFullScreen
                                                            }
                                                            className="absolute end-3 top-3 z-10 shadow-md"
                                                        >
                                                            <Expand aria-hidden="true" />
                                                        </Button>
                                                    </DialogTrigger>
                                                    <DialogContent
                                                        closeLabel={
                                                            messages.common
                                                                .close
                                                        }
                                                        className="h-dvh w-screen max-w-none rounded-none border-0 p-4 sm:p-8"
                                                    >
                                                        <DialogTitle className="text-center">
                                                            {profile.full_name}
                                                        </DialogTitle>
                                                        <div className="flex min-h-0 items-center justify-center">
                                                            <img
                                                                src={
                                                                    profile.primary_photo_url
                                                                }
                                                                alt={
                                                                    profile.full_name
                                                                }
                                                                className="max-h-[calc(100dvh-7rem)] max-w-full object-contain"
                                                            />
                                                        </div>
                                                    </DialogContent>
                                                </Dialog>
                                            </>
                                        ) : (
                                            <div className="flex size-20 items-center justify-center rounded-3xl border border-border/70 bg-card text-muted-foreground shadow-sm">
                                                {profile.photo_access_status ===
                                                'approved' ? (
                                                    <ImageIcon
                                                        className="size-8"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <LockKeyhole
                                                        className="size-8"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                            </div>
                                        )}
                                        <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/50 to-transparent px-5 pt-10 pb-4 text-sm font-medium text-white">
                                            {profile.primary_photo_url
                                                ? text.photoAccessApproved
                                                : text.photoAccessDescription}
                                        </span>
                                    </div>
                                    <CardHeader className="gap-3">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <h3 className="text-lg font-semibold break-words">
                                                {profile.full_name}
                                            </h3>
                                            <div className="flex flex-wrap gap-2">
                                                <Badge variant="secondary">
                                                    {
                                                        genderLabels[
                                                            profile.gender
                                                        ]
                                                    }
                                                </Badge>
                                                <Badge variant="outline">
                                                    {
                                                        statusLabels[
                                                            profile
                                                                .marital_status
                                                        ]
                                                    }
                                                </Badge>
                                            </div>
                                        </div>
                                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                            <span className="size-1.5 rounded-full bg-primary/70" />
                                            {format(text.age, {
                                                age: profile.age,
                                            })}
                                        </p>
                                    </CardHeader>
                                    <CardContent className="flex flex-1 flex-col gap-3">
                                        <p className="flex items-start gap-2 text-sm">
                                            <MapPin
                                                aria-hidden="true"
                                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                            />
                                            <span>
                                                {profile.city},{' '}
                                                {profile.country}
                                            </span>
                                        </p>
                                        {profile.education && (
                                            <p className="flex items-start gap-2 text-sm">
                                                <GraduationCap
                                                    aria-hidden="true"
                                                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                />
                                                <span>{profile.education}</span>
                                            </p>
                                        )}
                                        {profile.interest_status ? (
                                            <Badge variant="secondary">
                                                {
                                                    interestStatusLabels[
                                                        profile.interest_status
                                                    ]
                                                }
                                            </Badge>
                                        ) : profile.incoming_active ? (
                                            <p className="text-sm text-muted-foreground">
                                                {text.interestAlreadyExists}
                                            </p>
                                        ) : profile.can_send_interest ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={
                                                    processingRecipient !== null
                                                }
                                                onClick={() => send(profile)}
                                            >
                                                <Heart aria-hidden="true" />
                                                {processingRecipient ===
                                                profile.user_id
                                                    ? text.sendingInterest
                                                    : text.sendInterest}
                                            </Button>
                                        ) : null}
                                        {profile.incoming_photo_access_request_id !==
                                            null && (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={
                                                        processingPhotoRequest !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        respondToPhotoRequest(
                                                            profile,
                                                            'approve',
                                                        )
                                                    }
                                                >
                                                    <Check aria-hidden="true" />
                                                    {processingPhotoRequest ===
                                                    profile.user_id
                                                        ? profileText.approvingRequest
                                                        : profileText.approve}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        processingPhotoRequest !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        respondToPhotoRequest(
                                                            profile,
                                                            'reject',
                                                        )
                                                    }
                                                >
                                                    <X aria-hidden="true" />
                                                    {processingPhotoRequest ===
                                                    profile.user_id
                                                        ? profileText.rejectingRequest
                                                        : profileText.reject}
                                                </Button>
                                            </div>
                                        )}
                                        {profile.incoming_photo_access_status &&
                                            profile.incoming_photo_access_status !==
                                                'pending' && (
                                                <Badge
                                                    variant="outline"
                                                    className="w-fit"
                                                >
                                                    {
                                                        photoStatusLabels[
                                                            profile
                                                                .incoming_photo_access_status
                                                        ]
                                                    }
                                                </Badge>
                                            )}
                                        {profile.photo_access_status && (
                                            <Badge
                                                variant={
                                                    profile.photo_access_status ===
                                                    'pending'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                                className="w-fit"
                                            >
                                                {
                                                    photoStatusLabels[
                                                        profile
                                                            .photo_access_status
                                                    ]
                                                }
                                            </Badge>
                                        )}
                                        {profile.incoming_photo_access_request_id ===
                                            null &&
                                            profile.can_request_photo_access &&
                                            profile.photo_access_status !==
                                                'approved' &&
                                            profile.photo_access_status !==
                                                'pending' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="mt-auto w-full"
                                                    disabled={
                                                        processingPhotoRequest !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        requestPhotos(profile)
                                                    }
                                                >
                                                    <UserRound aria-hidden="true" />
                                                    {processingPhotoRequest ===
                                                    profile.user_id
                                                        ? text.requestingPhotoAccess
                                                        : text.requestPhotoAccess}
                                                </Button>
                                            )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    ) : (
                        <Card>
                            <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                                <Search
                                    aria-hidden="true"
                                    className="size-8 text-muted-foreground"
                                />
                                <h3 className="text-lg font-semibold">
                                    {text.emptyTitle}
                                </h3>
                                <p className="max-w-lg text-sm text-muted-foreground">
                                    {text.emptyDescription}
                                </p>
                                <Button variant="outline" asChild>
                                    <Link href={discovery()}>{text.reset}</Link>
                                </Button>
                            </CardContent>
                        </Card>
                    )}

                    {profiles.last_page > 1 && (
                        <nav
                            aria-label={text.results}
                            className="flex flex-col items-center justify-between gap-3 sm:flex-row"
                        >
                            <p className="text-sm text-muted-foreground">
                                {format(text.pageOf, {
                                    current: profiles.current_page,
                                    total: profiles.last_page,
                                })}
                            </p>
                            <div className="flex flex-wrap items-center justify-center gap-1">
                                {profiles.links.map((link, index) => {
                                    const previous = index === 0;
                                    const next =
                                        index === profiles.links.length - 1;
                                    const label = previous
                                        ? text.previousPage
                                        : next
                                          ? text.nextPage
                                          : link.label.includes('...')
                                            ? '…'
                                            : link.label;
                                    const Icon = previous
                                        ? direction === 'rtl'
                                            ? ChevronRight
                                            : ChevronLeft
                                        : direction === 'rtl'
                                          ? ChevronLeft
                                          : ChevronRight;

                                    return link.url ? (
                                        <Link
                                            key={`${link.label}-${index}`}
                                            href={link.url}
                                            preserveScroll
                                            aria-label={
                                                previous || next
                                                    ? label
                                                    : undefined
                                            }
                                            aria-current={
                                                link.active ? 'page' : undefined
                                            }
                                            className={`inline-flex size-9 items-center justify-center rounded-md border text-sm transition-colors hover:bg-accent hover:text-accent-foreground ${
                                                link.active
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-input'
                                            }`}
                                        >
                                            {previous || next ? (
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ) : (
                                                label
                                            )}
                                        </Link>
                                    ) : (
                                        <span
                                            key={`${link.label}-${index}`}
                                            aria-hidden="true"
                                            className="inline-flex size-9 items-center justify-center rounded-md border border-input text-sm text-muted-foreground opacity-50"
                                        >
                                            {previous || next ? (
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            ) : (
                                                label
                                            )}
                                        </span>
                                    );
                                })}
                            </div>
                        </nav>
                    )}
                </section>
            </main>
        </>
    );
}
