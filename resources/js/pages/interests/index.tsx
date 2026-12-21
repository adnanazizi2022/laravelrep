import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Heart,
    MessageCircle,
    X,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';
import {
    accept as acceptInterest,
    reject as rejectInterest,
    withdraw as withdrawInterest,
} from '@/routes/interests';
import { fromInterest } from '@/routes/messaging/conversations';
import { conversationPage } from '@/routes/messaging';
import { messagingRequest } from '@/lib/messaging-api';
import { toast } from 'sonner';

type InterestStatus = 'pending' | 'accepted' | 'rejected' | 'withdrawn';
type Action = 'accept' | 'reject' | 'withdraw';

type InterestRequest = {
    id: number;
    status: InterestStatus;
    created_at: string | null;
    responded_at: string | null;
    member: {
        full_name: string | null;
    };
};

type PaginatedRequests = {
    data: InterestRequest[];
    links: {
        url: string | null;
        label: string;
        active: boolean;
    }[];
};

type InterestListProps = {
    requests: PaginatedRequests;
    title: string;
    emptyTitle: string;
    emptyDescription: string;
    direction: 'ltr' | 'rtl';
    locale: string;
    labels: {
        pending: string;
        accepted: string;
        rejected: string;
        withdrawn: string;
        accept: string;
        accepting: string;
        reject: string;
        rejecting: string;
        withdraw: string;
        withdrawing: string;
        requestedAt: string;
        noProfileName: string;
        previousPage: string;
        nextPage: string;
        openConversation: string;
        openingConversation: string;
    };
    actionFor: (id: number, action: Action) => void;
    openConversation: (id: number) => void;
    processingAction: string | null;
    received: boolean;
};

function InterestList({
    requests,
    title,
    emptyTitle,
    emptyDescription,
    direction,
    locale,
    labels,
    actionFor,
    openConversation,
    processingAction,
    received,
}: InterestListProps) {
    const statusLabels: Record<InterestStatus, string> = {
        pending: labels.pending,
        accepted: labels.accepted,
        rejected: labels.rejected,
        withdrawn: labels.withdrawn,
    };

    function format(text: string, values: Record<string, string | number>) {
        return Object.entries(values).reduce(
            (result, [key, value]) => result.replace(`{${key}}`, String(value)),
            text,
        );
    }

    return (
        <section
            aria-labelledby={received ? 'received-heading' : 'sent-heading'}
        >
            <h2
                id={received ? 'received-heading' : 'sent-heading'}
                className="mb-4 border-s-2 border-primary ps-4 text-xl font-semibold"
            >
                {title}
            </h2>
            {requests.data.length > 0 ? (
                <div className="space-y-4">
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
                                            <h3 className="text-lg font-semibold break-words">
                                                {request.member.full_name ??
                                                    labels.noProfileName}
                                            </h3>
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
                                        {request.created_at && (
                                            <p className="text-sm text-muted-foreground">
                                                {format(labels.requestedAt, {
                                                    date: new Date(
                                                        request.created_at,
                                                    ).toLocaleDateString(
                                                        locale,
                                                    ),
                                                })}
                                            </p>
                                        )}
                                    </CardHeader>
                                    {(request.status === 'pending' ||
                                        request.status === 'accepted') && (
                                        <CardContent className="flex flex-wrap gap-2">
                                            {request.status === 'accepted' ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        processingAction !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        openConversation(
                                                            request.id,
                                                        )
                                                    }
                                                >
                                                    <MessageCircle aria-hidden="true" />
                                                    {processingAction ===
                                                    `message:${request.id}`
                                                        ? labels.openingConversation
                                                        : labels.openConversation}
                                                </Button>
                                            ) : received ? (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            processingAction !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            actionFor(
                                                                request.id,
                                                                'accept',
                                                            )
                                                        }
                                                    >
                                                        <Check aria-hidden="true" />
                                                        {processingAction ===
                                                        actionKey('accept')
                                                            ? labels.accepting
                                                            : labels.accept}
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            processingAction !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            actionFor(
                                                                request.id,
                                                                'reject',
                                                            )
                                                        }
                                                    >
                                                        <X aria-hidden="true" />
                                                        {processingAction ===
                                                        actionKey('reject')
                                                            ? labels.rejecting
                                                            : labels.reject}
                                                    </Button>
                                                </>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        processingAction !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        actionFor(
                                                            request.id,
                                                            'withdraw',
                                                        )
                                                    }
                                                >
                                                    {processingAction ===
                                                    actionKey('withdraw')
                                                        ? labels.withdrawing
                                                        : labels.withdraw}
                                                </Button>
                                            )}
                                        </CardContent>
                                    )}
                                </Card>
                            );
                        })}
                    </div>
                    {requests.links.length > 3 && (
                        <nav
                            aria-label={title}
                            className="flex flex-wrap items-center justify-center gap-1"
                        >
                            {requests.links.map((link, index) => {
                                const previous = index === 0;
                                const next =
                                    index === requests.links.length - 1;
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
                                        aria-current={
                                            link.active ? 'page' : undefined
                                        }
                                        className={`inline-flex size-9 items-center justify-center rounded-xl border text-sm transition-colors hover:bg-accent hover:text-accent-foreground ${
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
                                        className="inline-flex size-9 items-center justify-center rounded-xl border border-input text-sm text-muted-foreground opacity-50"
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
                </div>
            ) : (
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                        <Heart
                            aria-hidden="true"
                            className="size-8 text-muted-foreground"
                        />
                        <h3 className="text-lg font-semibold">{emptyTitle}</h3>
                        <p className="max-w-lg text-sm text-muted-foreground">
                            {emptyDescription}
                        </p>
                    </CardContent>
                </Card>
            )}
        </section>
    );
}

export default function InterestsIndex({
    sent,
    received,
}: {
    sent: PaginatedRequests;
    received: PaginatedRequests;
}) {
    const { messages, direction, locale } = useLanguage();
    const text = messages.interests;
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;
    const [processingAction, setProcessingAction] = useState<string | null>(
        null,
    );

    function actionFor(id: number, action: Action) {
        const key = `${action}:${id}`;
        setProcessingAction(key);

        const options = {
            preserveScroll: true,
            onFinish: () => setProcessingAction(null),
        };

        if (action === 'accept') {
            router.patch(acceptInterest({ interest: id }).url, {}, options);
        } else if (action === 'reject') {
            router.patch(rejectInterest({ interest: id }).url, {}, options);
        } else {
            router.delete(withdrawInterest({ interest: id }).url, options);
        }
    }

    async function openConversation(interestId: number) {
        setProcessingAction(`message:${interestId}`);

        try {
            const response = await messagingRequest<{ data: { id: number } }>(
                fromInterest({ interest: interestId }).url,
                'POST',
            );
            router.visit(conversationPage(response.data.id), {
                onFinish: () => {
                    setProcessingAction(null);
                },
            });
        } catch {
            toast.error(messages.messaging.loadError);
            setProcessingAction(null);
        }
    }

    const labels = {
        ...text,
        openConversation: messages.discovery.openConversation,
        openingConversation: messages.discovery.openingConversation,
        previousPage: messages.discovery.previousPage,
        nextPage: messages.discovery.nextPage,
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
                    <InputError message={errors.interest} />
                </header>

                <InterestList
                    requests={received}
                    title={text.received}
                    emptyTitle={text.emptyReceivedTitle}
                    emptyDescription={text.emptyReceivedDescription}
                    direction={direction}
                    locale={locale}
                    labels={labels}
                    actionFor={actionFor}
                    openConversation={openConversation}
                    processingAction={processingAction}
                    received
                />
                <InterestList
                    requests={sent}
                    title={text.sent}
                    emptyTitle={text.emptySentTitle}
                    emptyDescription={text.emptySentDescription}
                    direction={direction}
                    locale={locale}
                    labels={labels}
                    actionFor={actionFor}
                    openConversation={openConversation}
                    processingAction={processingAction}
                    received={false}
                />
            </main>
        </>
    );
}
