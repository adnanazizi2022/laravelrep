import { Head, Link } from '@inertiajs/react';
import { Archive, MessageCircle, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { messagingRequest } from '@/lib/messaging-api';
import { useLanguage } from '@/lib/language';
import { index as conversationsIndex } from '@/routes/messaging/conversations';
import { conversationPage } from '@/routes/messaging';

type ConversationSummary = {
    id: number;
    archived: boolean;
    unread: boolean;
    last_read_message_id: number | null;
    my_block_id: number | null;
    last_message: {
        preview: string;
        created_at: string | null;
    } | null;
    other_participant: {
        id: number | null;
        display_name: string | null;
    };
};

type ConversationPage = {
    data: ConversationSummary[];
    current_page: number;
    last_page: number;
    next_page_url: string | null;
};

export default function MessagingIndex() {
    const { messages, locale, direction } = useLanguage();
    const labels = messages.messaging;
    const [page, setPage] = useState<ConversationPage | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(false);
    const [retryUrl, setRetryUrl] = useState(conversationsIndex().url);
    const requestInFlightRef = useRef(false);

    const load = useCallback(async (url: string) => {
        if (requestInFlightRef.current) {
            return;
        }

        requestInFlightRef.current = true;
        setLoading(true);
        setError(false);
        setRetryUrl(url);

        try {
            setPage(await messagingRequest<ConversationPage>(url));
        } catch {
            setError(true);
        } finally {
            requestInFlightRef.current = false;
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load(conversationsIndex().url);
    }, [load]);

    function formatTimestamp(value: string | null) {
        if (!value) {
            return '';
        }

        return new Date(value).toLocaleString(locale, {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    }

    return (
        <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 sm:p-6">
            <Head title={labels.title} />
            <header className="flex items-start justify-between gap-4 rounded-3xl border border-primary/10 bg-card px-6 py-7 shadow-sm sm:px-8">
                <div className="space-y-1">
                    <p className="text-sm font-semibold tracking-wide text-primary">
                        {messages.navigation.brand}
                    </p>
                    <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                        {labels.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {labels.description}
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label={labels.retry}
                    disabled={loading}
                    onClick={() => void load(retryUrl)}
                >
                    <RefreshCw aria-hidden="true" />
                </Button>
            </header>

            {loading && !page ? (
                <div
                    className="py-16 text-center text-muted-foreground"
                    role="status"
                >
                    {labels.loading}
                </div>
            ) : error && !page ? (
                <Card>
                    <CardContent className="flex flex-col items-center gap-4 py-12 text-center">
                        <p role="alert">{labels.loadError}</p>
                        <Button onClick={() => void load(retryUrl)}>
                            {labels.retry}
                        </Button>
                    </CardContent>
                </Card>
            ) : page?.data.length ? (
                <>
                    {error && (
                        <p className="text-sm text-destructive" role="alert">
                            {labels.loadError}
                        </p>
                    )}
                    <div className="space-y-3" aria-busy={loading}>
                        {page.data.map((conversation) => (
                            <Link
                                key={conversation.id}
                                href={conversationPage(conversation.id)}
                                className="block rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                aria-label={`${labels.open}: ${conversation.other_participant.display_name ?? messages.interests.noProfileName}`}
                            >
                                <Card className="transition-[border-color,box-shadow] hover:border-primary/25 hover:shadow-md">
                                    <CardContent className="flex items-center gap-4 p-4">
                                        <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                            <MessageCircle aria-hidden="true" />
                                        </div>
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                                <h2 className="truncate font-semibold">
                                                    {conversation
                                                        .other_participant
                                                        .display_name ??
                                                        messages.interests
                                                            .noProfileName}
                                                </h2>
                                                <span className="text-xs text-muted-foreground">
                                                    {formatTimestamp(
                                                        conversation
                                                            .last_message
                                                            ?.created_at ??
                                                            null,
                                                    )}
                                                </span>
                                            </div>
                                            <p
                                                className="truncate text-sm text-muted-foreground"
                                                dir="auto"
                                            >
                                                {conversation.last_message
                                                    ?.preview ??
                                                    labels.noPreview}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {conversation.archived && (
                                                    <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                                                        <Archive
                                                            className="size-3"
                                                            aria-hidden="true"
                                                        />
                                                        {labels.archived}
                                                    </span>
                                                )}
                                                {conversation.unread && (
                                                    <span className="rounded-full bg-primary px-2 py-0.5 text-xs text-primary-foreground">
                                                        {labels.unread}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                        <span
                                            className="sr-only"
                                            dir={direction}
                                        >
                                            {labels.open}
                                        </span>
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                    {page.next_page_url && (
                        <div className="flex justify-center">
                            <Button
                                variant="outline"
                                disabled={loading}
                                onClick={() => {
                                    if (page.next_page_url) {
                                        void load(page.next_page_url);
                                    }
                                }}
                            >
                                {loading
                                    ? labels.loading
                                    : messages.discovery.nextPage}
                            </Button>
                        </div>
                    )}
                </>
            ) : (
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
                        <MessageCircle
                            className="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="text-lg font-semibold">
                            {labels.emptyTitle}
                        </h2>
                        <p className="max-w-md text-sm text-muted-foreground">
                            {labels.emptyDescription}
                        </p>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
