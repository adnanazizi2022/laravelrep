import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Eye,
    UsersRound,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useLanguage } from '@/lib/language';
import {
    accept as acceptInvitation,
    reject as rejectInvitation,
    revoke as revokeInvitation,
    store as storeInvitation,
} from '@/routes/family/invitations';
import {
    leave as leaveRelationship,
    profile as limitedProfile,
} from '@/routes/family/relationships';

type FamilyStatus = 'pending' | 'accepted' | 'rejected' | 'revoked';
type Invitation = {
    id: number;
    relationship_type: 'parent' | 'sibling' | 'other';
    status: FamilyStatus;
    permissions: string[];
    created_at: string | null;
    responded_at: string | null;
    revoked_at: string | null;
};
type FamilyForm = {
    email: string;
    relationship_type: string;
    permissions: string[];
};
type PageLinks = {
    url: string | null;
    label: string;
    active: boolean;
}[];
type InvitationPage = {
    data: Invitation[];
    links: PageLinks;
};
type Action = 'accept' | 'reject' | 'revoke' | 'leave';

function InvitationList({
    requests,
    received,
    labels,
    direction,
    locale,
    processing,
    onAction,
}: {
    requests: InvitationPage;
    received: boolean;
    labels: Record<string, string>;
    direction: 'ltr' | 'rtl';
    locale: string;
    processing: string | null;
    onAction: (id: number, action: Action) => void;
}) {
    const statusLabels: Record<FamilyStatus, string> = {
        pending: labels.pending,
        accepted: labels.accepted,
        rejected: labels.rejected,
        revoked: labels.revoked,
    };
    const relationshipLabels = {
        parent: labels.parent,
        sibling: labels.sibling,
        other: labels.other,
    };

    return (
        <section className="space-y-4">
            {requests.data.length ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {requests.data.map((request) => {
                        const actionKey = (action: Action) =>
                            `${action}:${request.id}`;

                        return (
                            <Card
                                key={request.id}
                                className="h-full transition-[border-color,box-shadow] hover:border-primary/25 hover:shadow-md"
                            >
                                <CardHeader className="gap-3">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <h3 className="font-semibold">
                                                {
                                                    relationshipLabels[
                                                        request
                                                            .relationship_type
                                                    ]
                                                }
                                            </h3>
                                            <p className="text-sm text-muted-foreground">
                                                {request.created_at
                                                    ? new Date(
                                                          request.created_at,
                                                      ).toLocaleDateString(
                                                          locale,
                                                      )
                                                    : ''}
                                            </p>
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
                                    </div>
                                </CardHeader>
                                <CardContent className="mt-auto flex flex-wrap gap-2">
                                    {received &&
                                        request.status === 'pending' && (
                                            <>
                                                <Button
                                                    size="sm"
                                                    disabled={
                                                        processing !== null
                                                    }
                                                    onClick={() =>
                                                        onAction(
                                                            request.id,
                                                            'accept',
                                                        )
                                                    }
                                                >
                                                    <Check aria-hidden="true" />
                                                    {processing ===
                                                    actionKey('accept')
                                                        ? labels.accepting
                                                        : labels.accept}
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        processing !== null
                                                    }
                                                    onClick={() =>
                                                        onAction(
                                                            request.id,
                                                            'reject',
                                                        )
                                                    }
                                                >
                                                    <X aria-hidden="true" />
                                                    {processing ===
                                                    actionKey('reject')
                                                        ? labels.rejecting
                                                        : labels.reject}
                                                </Button>
                                            </>
                                        )}
                                    {!received &&
                                        (request.status === 'pending' ||
                                            request.status === 'accepted') && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing !== null}
                                                onClick={() =>
                                                    onAction(
                                                        request.id,
                                                        'revoke',
                                                    )
                                                }
                                            >
                                                {processing ===
                                                actionKey('revoke')
                                                    ? labels.revoking
                                                    : labels.revoke}
                                            </Button>
                                        )}
                                    {received &&
                                        request.status === 'accepted' && (
                                            <>
                                                {request.permissions.includes(
                                                    'view_limited_profile',
                                                ) && (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={
                                                                limitedProfile({
                                                                    familyInvitation:
                                                                        request.id,
                                                                }).url
                                                            }
                                                        >
                                                            <Eye aria-hidden="true" />
                                                            {
                                                                labels.viewLimitedProfile
                                                            }
                                                        </Link>
                                                    </Button>
                                                )}
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        processing !== null
                                                    }
                                                    onClick={() =>
                                                        onAction(
                                                            request.id,
                                                            'leave',
                                                        )
                                                    }
                                                >
                                                    {processing ===
                                                    actionKey('leave')
                                                        ? labels.leaving
                                                        : labels.leave}
                                                </Button>
                                            </>
                                        )}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            ) : null}
            {requests.data.length === 0 && (
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                        <UsersRound
                            aria-hidden="true"
                            className="size-8 text-muted-foreground"
                        />
                        <h3 className="text-lg font-semibold">
                            {received
                                ? labels.emptyReceivedTitle
                                : labels.emptySentTitle}
                        </h3>
                        <p className="max-w-lg text-sm text-muted-foreground">
                            {received
                                ? labels.emptyReceivedDescription
                                : labels.emptySentDescription}
                        </p>
                    </CardContent>
                </Card>
            )}
            {requests.links.length > 3 && (
                <nav
                    aria-label={received ? labels.received : labels.sent}
                    className="flex flex-wrap items-center justify-center gap-1"
                >
                    {requests.links.map((link, index) => {
                        const previous = index === 0;
                        const next = index === requests.links.length - 1;
                        const Icon = previous
                            ? direction === 'rtl'
                                ? ChevronRight
                                : ChevronLeft
                            : direction === 'rtl'
                              ? ChevronLeft
                              : ChevronRight;
                        const label = previous
                            ? labels.previousPage
                            : next
                              ? labels.nextPage
                              : link.label.includes('...')
                                ? '…'
                                : link.label;

                        return link.url ? (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url}
                                preserveScroll
                                aria-label={
                                    previous || next ? label : undefined
                                }
                                aria-current={link.active ? 'page' : undefined}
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
                </nav>
            )}
        </section>
    );
}

export default function FamilyIndex({
    sent,
    received,
}: {
    sent: InvitationPage;
    received: InvitationPage;
}) {
    const { messages, direction, locale } = useLanguage();
    const text = messages.family;
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;
    const form = useForm<FamilyForm>({
        email: '',
        relationship_type: 'parent',
        permissions: [],
    });
    const [processingAction, setProcessingAction] = useState<string | null>(
        null,
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeInvitation().url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function actionFor(id: number, action: Action) {
        const key = `${action}:${id}`;
        setProcessingAction(key);
        const options = {
            preserveScroll: true,
            onFinish: () => setProcessingAction(null),
        };

        if (action === 'accept') {
            router.patch(
                acceptInvitation({ familyInvitation: id }).url,
                {},
                options,
            );
        } else if (action === 'reject') {
            router.patch(
                rejectInvitation({ familyInvitation: id }).url,
                {},
                options,
            );
        } else if (action === 'revoke') {
            router.delete(
                revokeInvitation({ familyInvitation: id }).url,
                options,
            );
        } else {
            router.delete(
                leaveRelationship({ familyInvitation: id }).url,
                options,
            );
        }
    }

    const listLabels = {
        ...text,
    };

    return (
        <>
            <Head title={text.title} />
            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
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
                    <p className="text-sm text-muted-foreground">
                        {text.emailDeliveryNote}
                    </p>
                    <InputError message={errors.family} />
                </header>

                <Card>
                    <CardHeader>
                        <h2 className="text-xl font-semibold">
                            {text.inviteTitle}
                        </h2>
                        <CardDescription>
                            {text.inviteDescription}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-5">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <label
                                        htmlFor="family-email"
                                        className="text-sm font-medium"
                                    >
                                        {text.email}
                                    </label>
                                    <Input
                                        id="family-email"
                                        type="email"
                                        autoComplete="email"
                                        maxLength={254}
                                        required
                                        value={form.data.email}
                                        onChange={(event) =>
                                            form.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(errors.email)}
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="family-relationship"
                                        className="text-sm font-medium"
                                    >
                                        {text.relationship}
                                    </label>
                                    <select
                                        id="family-relationship"
                                        value={form.data.relationship_type}
                                        onChange={(event) =>
                                            form.setData(
                                                'relationship_type',
                                                event.target.value,
                                            )
                                        }
                                        className="flex h-10 w-full rounded-xl border border-input bg-card px-3 py-2 text-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                                    >
                                        <option value="parent">
                                            {text.parent}
                                        </option>
                                        <option value="sibling">
                                            {text.sibling}
                                        </option>
                                        <option value="other">
                                            {text.other}
                                        </option>
                                    </select>
                                    <InputError
                                        message={errors.relationship_type}
                                    />
                                </div>
                            </div>
                            <div className="rounded-2xl bg-muted/60 p-4">
                                <div className="space-y-2">
                                    <label className="flex items-start gap-3">
                                        <input
                                            type="checkbox"
                                            checked={form.data.permissions.includes(
                                                'view_limited_profile',
                                            )}
                                            onChange={(event) =>
                                                form.setData(
                                                    'permissions',
                                                    event.target.checked
                                                        ? [
                                                              'view_limited_profile',
                                                          ]
                                                        : [],
                                                )
                                            }
                                            className="mt-1 size-4 accent-primary"
                                        />
                                        <span className="text-sm font-medium">
                                            {text.permission}
                                        </span>
                                    </label>
                                    <p className="ps-7 text-sm text-muted-foreground">
                                        {text.permissionDescription}
                                    </p>
                                    <InputError
                                        message={
                                            errors.permissions ??
                                            errors['permissions.0']
                                        }
                                    />
                                </div>
                            </div>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? text.sending : text.send}
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <div className="space-y-8">
                    <section className="space-y-4">
                        <h2 className="text-xl font-semibold">
                            {text.received}
                        </h2>
                        <InvitationList
                            requests={received}
                            received
                            labels={listLabels}
                            direction={direction}
                            locale={locale}
                            processing={processingAction}
                            onAction={actionFor}
                        />
                    </section>
                    <section className="space-y-4">
                        <h2 className="text-xl font-semibold">{text.sent}</h2>
                        <InvitationList
                            requests={sent}
                            received={false}
                            labels={listLabels}
                            direction={direction}
                            locale={locale}
                            processing={processingAction}
                            onAction={actionFor}
                        />
                    </section>
                </div>
            </main>
        </>
    );
}
