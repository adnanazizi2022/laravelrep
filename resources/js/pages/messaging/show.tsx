import { Head, Link } from '@inertiajs/react';
import { Archive, ArrowLeft, Ban, LoaderCircle, Send } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    type FormEvent,
} from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { messagingRequest, MessagingApiError } from '@/lib/messaging-api';
import { useLanguage } from '@/lib/language';
import { index as conversationsIndex } from '@/routes/messaging/conversations';
import {
    index as messagesIndex,
    store as messageStore,
} from '@/routes/messaging/messages';
import {
    destroy as deleteMessageReaction,
    store as saveMessageReaction,
} from '@/routes/messaging/messages/reactions';
import { store as reportStore } from '@/routes/messaging/reports';
import {
    store as blockStore,
    destroy as blockDestroy,
} from '@/routes/messaging/blocks';
import {
    archive as archiveConversation,
    restore as restoreConversation,
    readCursor as updateReadCursor,
    show as conversationDetails,
    typing as updateConversationTyping,
} from '@/routes/messaging/conversations';
import { toast } from 'sonner';

const REACTION_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏'] as const;

type MessageReaction = {
    emoji: (typeof REACTION_EMOJIS)[number];
    count: number;
    reacted_by_me: boolean;
};

type MessageItem = {
    id: number;
    body: string;
    is_mine: boolean;
    read_status: 'sent' | 'read' | null;
    reactions: MessageReaction[];
    created_at: string | null;
};

type MessagePage = {
    data: MessageItem[];
    other_participant_typing: boolean;
    next_cursor: string | null;
    previous_cursor: string | null;
    has_more_pages: boolean;
};

type ConversationDetails = {
    id: number;
    archived: boolean;
    last_read_message_id: number | null;
    unread: boolean;
    my_block_id: number | null;
    other_participant: {
        id: number | null;
        display_name: string | null;
    };
};

export default function MessagingConversation({
    conversationId,
}: {
    conversationId: number;
}) {
    const { messages, locale, direction } = useLanguage();
    const labels = messages.messaging;
    const [conversation, setConversation] =
        useState<ConversationDetails | null>(null);
    const [items, setItems] = useState<MessageItem[]>([]);
    const [nextCursor, setNextCursor] = useState<string | null>(null);
    const [loading, setLoading] = useState(true);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [loadError, setLoadError] = useState(false);
    const [pollError, setPollError] = useState(false);
    const [typingError, setTypingError] = useState(false);
    const [reactionError, setReactionError] = useState(false);
    const [pendingReactionMessageIds, setPendingReactionMessageIds] = useState<
        Set<number>
    >(() => new Set());
    const [otherParticipantTyping, setOtherParticipantTyping] = useState(false);
    const [body, setBody] = useState('');
    const [validationError, setValidationError] = useState('');
    const [sending, setSending] = useState(false);
    const [actionBusy, setActionBusy] = useState(false);
    const [actionError, setActionError] = useState(false);
    const [reportOpen, setReportOpen] = useState(false);
    const [reportReason, setReportReason] = useState('');
    const [reportDetails, setReportDetails] = useState('');
    const [reportError, setReportError] = useState('');
    const [reporting, setReporting] = useState(false);
    const [reportMessageId, setReportMessageId] = useState<number | null>(null);
    const bottomRef = useRef<HTMLDivElement>(null);
    const messageListRef = useRef<HTMLDivElement>(null);
    const olderMessagesScrollRef = useRef<{
        scrollHeight: number;
        scrollTop: number;
    } | null>(null);
    const inFlightRef = useRef(false);
    const readCursorRef = useRef<number | null>(null);
    const typingRequestRef = useRef<Promise<void>>(Promise.resolve());
    const pendingReactionMessageIdsRef = useRef(new Set<number>());

    async function toggleReaction(message: MessageItem, emoji: string) {
        if (pendingReactionMessageIdsRef.current.has(message.id)) {
            return;
        }

        const selected = message.reactions.some(
            (reaction) => reaction.emoji === emoji && reaction.reacted_by_me,
        );
        pendingReactionMessageIdsRef.current.add(message.id);
        setPendingReactionMessageIds(
            new Set(pendingReactionMessageIdsRef.current),
        );
        setReactionError(false);

        try {
            const endpoint = selected
                ? deleteMessageReaction({
                      conversation: conversationId,
                      message: message.id,
                  }).url
                : saveMessageReaction({
                      conversation: conversationId,
                      message: message.id,
                  }).url;
            const response = await messagingRequest<{
                data: { reactions: MessageReaction[] };
            }>(
                endpoint,
                selected ? 'DELETE' : 'POST',
                selected ? undefined : { emoji },
            );

            setItems((current) =>
                current.map((item) =>
                    item.id === message.id
                        ? { ...item, reactions: response.data.reactions }
                        : item,
                ),
            );
        } catch {
            setReactionError(true);
        } finally {
            pendingReactionMessageIdsRef.current.delete(message.id);
            setPendingReactionMessageIds(
                new Set(pendingReactionMessageIdsRef.current),
            );
        }
    }

    const updateTyping = useCallback(
        (typing: boolean) => {
            typingRequestRef.current = typingRequestRef.current
                .catch(() => undefined)
                .then(async () => {
                    try {
                        await messagingRequest(
                            updateConversationTyping({
                                conversation: conversationId,
                            }).url,
                            'POST',
                            { typing },
                        );
                        setTypingError(false);
                    } catch {
                        setTypingError(true);
                    }
                });

            return typingRequestRef.current;
        },
        [conversationId],
    );

    const mergeMessages = useCallback((incoming: MessageItem[]) => {
        setItems((current) => {
            const byId = new Map(current.map((item) => [item.id, item]));

            incoming.forEach((item) => byId.set(item.id, item));

            return [...byId.values()].sort(
                (first, second) => first.id - second.id,
            );
        });
    }, []);

    const loadInitial = useCallback(
        async (signal?: AbortSignal) => {
            setLoading(true);
            setLoadError(false);
            inFlightRef.current = true;

            try {
                const [details, page] = await Promise.all([
                    messagingRequest<{ data: ConversationDetails }>(
                        conversationDetails({ conversation: conversationId })
                            .url,
                        'GET',
                        undefined,
                        signal,
                    ),
                    messagingRequest<MessagePage>(
                        messagesIndex({ conversation: conversationId }).url,
                        'GET',
                        undefined,
                        signal,
                    ),
                ]);
                setConversation(details.data);
                readCursorRef.current = details.data.last_read_message_id;
                setItems(page.data);
                setNextCursor(page.next_cursor);
                setOtherParticipantTyping(page.other_participant_typing);
            } catch (error) {
                if (
                    !(
                        error instanceof DOMException &&
                        error.name === 'AbortError'
                    )
                ) {
                    setLoadError(true);
                }
            } finally {
                inFlightRef.current = false;
                setLoading(false);
            }
        },
        [conversationId],
    );

    useEffect(() => {
        const abortController = new AbortController();
        void loadInitial(abortController.signal);

        return () => abortController.abort();
    }, [loadInitial]);

    useEffect(() => {
        const root = messageListRef.current;

        if (!root || typeof IntersectionObserver === 'undefined') {
            return;
        }

        let observer: IntersectionObserver | null = null;

        const observeVisibleMessages = () => {
            observer?.disconnect();

            if (
                document.visibilityState !== 'visible' ||
                !document.hasFocus()
            ) {
                return;
            }

            observer = new IntersectionObserver(
                (entries) => {
                    if (
                        document.visibilityState !== 'visible' ||
                        !document.hasFocus()
                    ) {
                        return;
                    }

                    const visibleIncomingIds = entries
                        .filter(
                            (entry) =>
                                entry.isIntersecting &&
                                entry.intersectionRatio >= 0.6,
                        )
                        .map((entry) =>
                            Number(
                                (entry.target as HTMLElement).dataset
                                    .incomingMessageId,
                            ),
                        )
                        .filter(Number.isSafeInteger);
                    const highestVisibleMessageId = Math.max(
                        ...visibleIncomingIds,
                    );

                    if (
                        !Number.isSafeInteger(highestVisibleMessageId) ||
                        highestVisibleMessageId <= (readCursorRef.current ?? 0)
                    ) {
                        return;
                    }

                    const previousCursor = readCursorRef.current;
                    readCursorRef.current = highestVisibleMessageId;

                    void messagingRequest<{
                        data: { last_read_message_id: number | null };
                    }>(
                        updateReadCursor({
                            conversation: conversationId,
                        }).url,
                        'PATCH',
                        { message_id: highestVisibleMessageId },
                    )
                        .then((response) => {
                            const confirmedCursor =
                                response.data.last_read_message_id;

                            if (confirmedCursor !== null) {
                                readCursorRef.current = Math.max(
                                    readCursorRef.current ?? 0,
                                    confirmedCursor,
                                );
                            }
                            setPollError(false);
                        })
                        .catch(() => {
                            if (
                                readCursorRef.current ===
                                highestVisibleMessageId
                            ) {
                                readCursorRef.current = previousCursor;
                            }
                            setPollError(true);
                        });
                },
                { root, threshold: 0.6 },
            );

            root.querySelectorAll<HTMLElement>(
                '[data-incoming-message-id]',
            ).forEach((message) => observer?.observe(message));
        };

        observeVisibleMessages();
        document.addEventListener('visibilitychange', observeVisibleMessages);
        window.addEventListener('focus', observeVisibleMessages);
        window.addEventListener('blur', observeVisibleMessages);

        return () => {
            observer?.disconnect();
            document.removeEventListener(
                'visibilitychange',
                observeVisibleMessages,
            );
            window.removeEventListener('focus', observeVisibleMessages);
            window.removeEventListener('blur', observeVisibleMessages);
        };
    }, [conversationId, items, loading]);

    const hasTypingContent = body.trim().length > 0;

    useEffect(() => {
        if (!hasTypingContent) {
            return;
        }

        void updateTyping(true);
        const timer = window.setInterval(() => {
            void updateTyping(true);
        }, 3000);

        return () => {
            window.clearInterval(timer);
            void updateTyping(false);
        };
    }, [hasTypingContent, updateTyping]);

    useEffect(() => {
        let cancelled = false;
        let pollController: AbortController | null = null;
        const poll = async () => {
            if (
                cancelled ||
                document.visibilityState !== 'visible' ||
                inFlightRef.current
            ) {
                return;
            }

            inFlightRef.current = true;
            pollController = new AbortController();

            try {
                const page = await messagingRequest<MessagePage>(
                    messagesIndex({ conversation: conversationId }).url,
                    'GET',
                    undefined,
                    pollController.signal,
                );

                if (cancelled) {
                    return;
                }

                mergeMessages(page.data);
                setOtherParticipantTyping(page.other_participant_typing);
                setPollError(false);
            } catch (error) {
                if (
                    !cancelled &&
                    !(
                        error instanceof DOMException &&
                        error.name === 'AbortError'
                    )
                ) {
                    setPollError(true);
                }
            } finally {
                pollController = null;
                inFlightRef.current = false;
            }
        };
        const timer = window.setInterval(() => void poll(), 5000);
        const onVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                void poll();
            } else {
                pollController?.abort();
            }
        };

        document.addEventListener('visibilitychange', onVisibilityChange);

        return () => {
            cancelled = true;
            pollController?.abort();
            window.clearInterval(timer);
            document.removeEventListener(
                'visibilitychange',
                onVisibilityChange,
            );
        };
    }, [conversationId, mergeMessages]);

    useLayoutEffect(() => {
        const container = messageListRef.current;
        const previousScroll = olderMessagesScrollRef.current;

        if (container && previousScroll) {
            container.scrollTop =
                previousScroll.scrollTop +
                container.scrollHeight -
                previousScroll.scrollHeight;
            olderMessagesScrollRef.current = null;
            return;
        }

        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [items.length]);

    async function loadOlder() {
        if (!nextCursor || loadingOlder || inFlightRef.current) {
            return;
        }

        setLoadingOlder(true);
        inFlightRef.current = true;

        try {
            const page = await messagingRequest<MessagePage>(
                messagesIndex(
                    { conversation: conversationId },
                    { query: { cursor: nextCursor } },
                ).url,
            );

            const existingIds = new Set(items.map((item) => item.id));
            const hasOlderMessages = page.data.some(
                (item) => !existingIds.has(item.id),
            );
            const container = messageListRef.current;

            if (hasOlderMessages && container) {
                olderMessagesScrollRef.current = {
                    scrollHeight: container.scrollHeight,
                    scrollTop: container.scrollTop,
                };
            }

            mergeMessages(page.data);
            setNextCursor(page.next_cursor);
        } catch {
            setPollError(true);
        } finally {
            inFlightRef.current = false;
            setLoadingOlder(false);
        }
    }

    async function sendMessage(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setValidationError('');
        const trimmed = body.trim();

        if (!trimmed) {
            setValidationError(labels.sendFailed);
            return;
        }

        if (Array.from(trimmed).length > 2000) {
            setValidationError(labels.messageTooLong);
            return;
        }

        void updateTyping(false);
        setSending(true);

        try {
            const response = await messagingRequest<{ data: MessageItem }>(
                messageStore({ conversation: conversationId }).url,
                'POST',
                { body: trimmed },
            );
            mergeMessages([response.data]);
            setOtherParticipantTyping(false);
            setBody('');
            setValidationError('');
        } catch (error) {
            setValidationError(
                error instanceof MessagingApiError &&
                    error.validationErrors.body?.length
                    ? error.validationErrors.body[0]
                    : labels.sendFailed,
            );
        } finally {
            setSending(false);
        }
    }

    async function toggleArchive() {
        if (!conversation || actionBusy) {
            return;
        }

        setActionError(false);
        const restoring = conversation.archived;
        if (
            !window.confirm(
                restoring ? labels.confirmRestore : labels.confirmArchive,
            )
        ) {
            return;
        }

        setActionBusy(true);
        try {
            await messagingRequest(
                (restoring ? restoreConversation : archiveConversation)({
                    conversation: conversationId,
                }).url,
                'PATCH',
            );
            setConversation({ ...conversation, archived: !restoring });
        } catch {
            setActionError(true);
        } finally {
            setActionBusy(false);
        }
    }

    async function toggleBlock() {
        if (
            !conversation ||
            conversation.other_participant.id === null ||
            actionBusy
        ) {
            return;
        }

        setActionError(false);
        const blocked = conversation.my_block_id !== null;
        if (
            !window.confirm(
                blocked ? labels.confirmUnblock : labels.confirmBlock,
            )
        ) {
            return;
        }

        setActionBusy(true);
        try {
            if (blocked) {
                await messagingRequest(
                    blockDestroy({
                        userBlock: conversation.my_block_id as number,
                    }).url,
                    'DELETE',
                );
                setConversation({ ...conversation, my_block_id: null });
            } else {
                const result = await messagingRequest<{ data: { id: number } }>(
                    blockStore({ blocked: conversation.other_participant.id })
                        .url,
                    'POST',
                );
                setConversation({
                    ...conversation,
                    my_block_id: result.data.id,
                });
            }
        } catch {
            setActionError(true);
        } finally {
            setActionBusy(false);
        }
    }

    async function submitReport(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setReportError('');

        if (!reportReason.trim()) {
            setReportError(labels.reasonRequired);
            return;
        }

        setReporting(true);
        try {
            await messagingRequest(
                reportStore({ conversation: conversationId }).url,
                'POST',
                {
                    reason: reportReason.trim(),
                    ...(reportMessageId !== null
                        ? { message_id: reportMessageId }
                        : {}),
                    ...(reportDetails.trim()
                        ? { details: reportDetails.trim() }
                        : {}),
                },
            );
            setReportOpen(false);
            setReportReason('');
            setReportDetails('');
            setReportMessageId(null);
            toast.success(labels.reportSuccess);
        } catch {
            setReportError(labels.reportError);
        } finally {
            setReporting(false);
        }
    }

    function formatTimestamp(value: string | null) {
        if (!value) {
            return '';
        }

        return new Date(value).toLocaleString(locale, {
            dateStyle: 'short',
            timeStyle: 'short',
        });
    }

    const otherName =
        conversation?.other_participant.display_name ??
        messages.interests.noProfileName;

    return (
        <div className="mx-auto flex h-[calc(100dvh-5rem)] w-full max-w-5xl flex-col gap-4 p-3 sm:h-[calc(100dvh-6rem)] sm:p-6">
            <Head title={otherName} />
            <header className="flex items-center gap-3 rounded-2xl border border-border/70 bg-card px-3 py-3 shadow-sm sm:px-4">
                <Button
                    asChild
                    variant="ghost"
                    size="icon"
                    aria-label={labels.back}
                >
                    <Link href={conversationsIndex()}>
                        <ArrowLeft
                            className={direction === 'rtl' ? 'rotate-180' : ''}
                            aria-hidden="true"
                        />
                    </Link>
                </Button>
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-lg font-semibold">
                        {otherName}
                    </h1>
                    {conversation?.archived && (
                        <p className="text-xs text-muted-foreground">
                            {labels.archived}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap justify-end gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label={
                            conversation?.archived
                                ? labels.restoreActionLabel
                                : labels.archiveActionLabel
                        }
                        disabled={!conversation || actionBusy}
                        onClick={() => void toggleArchive()}
                    >
                        <Archive aria-hidden="true" />
                        <span className="hidden sm:inline">
                            {conversation?.archived
                                ? labels.restore
                                : labels.archive}
                        </span>
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label={
                            conversation?.my_block_id
                                ? labels.unblockActionLabel
                                : labels.blockActionLabel
                        }
                        disabled={!conversation || actionBusy}
                        onClick={() => void toggleBlock()}
                    >
                        <Ban aria-hidden="true" />
                        <span className="hidden sm:inline">
                            {conversation?.my_block_id
                                ? labels.unblock
                                : labels.block}
                        </span>
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        disabled={!conversation}
                        onClick={() => {
                            setReportMessageId(null);
                            setReportOpen(true);
                        }}
                    >
                        {labels.report}
                    </Button>
                </div>
            </header>

            {conversation?.my_block_id !== null &&
                conversation?.my_block_id !== undefined && (
                    <p className="rounded-xl border border-border/70 bg-muted/70 px-4 py-3 text-sm text-muted-foreground">
                        {labels.blockedNote}
                    </p>
                )}

            {pollError && (
                <p className="text-sm text-destructive" role="status">
                    {labels.pollingError}
                </p>
            )}
            {actionError && (
                <p className="text-sm text-destructive" role="alert">
                    {labels.loadError}
                </p>
            )}

            {otherParticipantTyping && (
                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {labels.typing}
                </p>
            )}
            {typingError && (
                <p className="text-sm text-destructive" role="status">
                    {labels.typingError}
                </p>
            )}
            {reactionError && (
                <p className="text-sm text-destructive" role="status">
                    {labels.reactionError}
                </p>
            )}

            <Card className="flex min-h-0 flex-1 flex-col overflow-hidden shadow-md">
                <div
                    ref={messageListRef}
                    className="flex-1 space-y-4 overflow-y-auto bg-muted/15 p-3 sm:p-6"
                    aria-live="polite"
                    aria-busy={loading}
                >
                    {loading && items.length === 0 ? (
                        <div className="flex h-full items-center justify-center gap-2 text-sm text-muted-foreground">
                            <LoaderCircle
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            {labels.loading}
                        </div>
                    ) : loadError && items.length === 0 ? (
                        <div className="flex h-full flex-col items-center justify-center gap-3 text-center">
                            <p role="alert">{labels.loadError}</p>
                            <Button onClick={() => void loadInitial()}>
                                {labels.retry}
                            </Button>
                        </div>
                    ) : (
                        <>
                            {nextCursor && (
                                <div className="flex justify-center">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={loadingOlder}
                                        onClick={() => void loadOlder()}
                                    >
                                        {loadingOlder
                                            ? labels.loadingOlder
                                            : labels.loadOlder}
                                    </Button>
                                </div>
                            )}
                            {items.map((message) => (
                                <div
                                    key={message.id}
                                    data-incoming-message-id={
                                        message.is_mine ? undefined : message.id
                                    }
                                    className={`flex ${message.is_mine ? 'justify-end' : 'justify-start'}`}
                                >
                                    <div
                                        className={`max-w-[85%] rounded-2xl px-4 py-2 sm:max-w-[70%] ${
                                            message.is_mine
                                                ? `${direction === 'rtl' ? 'rounded-bl-md' : 'rounded-br-md'} bg-primary text-primary-foreground`
                                                : `${direction === 'rtl' ? 'rounded-br-md' : 'rounded-bl-md'} border border-border/60 bg-card shadow-sm`
                                        }`}
                                    >
                                        <p
                                            className="[overflow-wrap:anywhere] break-words whitespace-pre-wrap"
                                            dir="auto"
                                        >
                                            {message.body}
                                        </p>
                                        <div className="mt-1 flex items-center justify-end gap-1 text-[0.7rem] opacity-70">
                                            <time
                                                dateTime={
                                                    message.created_at ??
                                                    undefined
                                                }
                                            >
                                                {formatTimestamp(
                                                    message.created_at,
                                                )}
                                            </time>
                                            {message.is_mine && (
                                                <span
                                                    role="img"
                                                    aria-label={
                                                        message.read_status ===
                                                        'read'
                                                            ? labels.messageRead
                                                            : labels.messageSent
                                                    }
                                                    title={
                                                        message.read_status ===
                                                        'read'
                                                            ? labels.messageRead
                                                            : labels.messageSent
                                                    }
                                                    dir="ltr"
                                                    className={
                                                        message.read_status ===
                                                        'read'
                                                            ? 'font-semibold text-sky-500'
                                                            : ''
                                                    }
                                                >
                                                    {message.read_status ===
                                                    'read'
                                                        ? '✓✓'
                                                        : '✓'}
                                                </span>
                                            )}
                                        </div>
                                        <div
                                            className="mt-2 flex flex-wrap gap-1"
                                            role="group"
                                            aria-label={labels.reactionPicker}
                                        >
                                            {REACTION_EMOJIS.map((emoji) => {
                                                const reaction =
                                                    message.reactions.find(
                                                        (item) =>
                                                            item.emoji ===
                                                            emoji,
                                                    );
                                                const selected =
                                                    reaction?.reacted_by_me ??
                                                    false;

                                                return (
                                                    <button
                                                        key={emoji}
                                                        type="button"
                                                        disabled={pendingReactionMessageIds.has(
                                                            message.id,
                                                        )}
                                                        aria-label={`${selected ? labels.removeReaction : labels.addReaction} ${emoji}`}
                                                        aria-pressed={selected}
                                                        onClick={() =>
                                                            void toggleReaction(
                                                                message,
                                                                emoji,
                                                            )
                                                        }
                                                        className={`inline-flex min-h-8 items-center gap-1 rounded-full px-2 text-xs transition-colors disabled:cursor-not-allowed disabled:opacity-50 ${
                                                            selected
                                                                ? 'bg-background/30 ring-1 ring-current'
                                                                : 'opacity-80 hover:bg-background/20'
                                                        }`}
                                                    >
                                                        <span aria-hidden="true">
                                                            {emoji}
                                                        </span>
                                                        <span>
                                                            {reaction?.count ??
                                                                0}
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        {!message.is_mine && (
                                            <button
                                                type="button"
                                                className="mt-1 text-xs underline underline-offset-2 opacity-80 hover:opacity-100"
                                                onClick={() => {
                                                    setReportMessageId(
                                                        message.id,
                                                    );
                                                    setReportOpen(true);
                                                }}
                                            >
                                                {labels.report}
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                            <div ref={bottomRef} />
                        </>
                    )}
                </div>

                <form
                    className="border-t border-border/70 bg-card/95 p-3 sm:p-4"
                    onSubmit={(event) => void sendMessage(event)}
                >
                    <label className="sr-only" htmlFor="message-body">
                        {labels.composerLabel}
                    </label>
                    <div className="flex items-end gap-2">
                        <textarea
                            id="message-body"
                            value={body}
                            onChange={(event) => setBody(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' && !event.shiftKey) {
                                    event.preventDefault();
                                    event.currentTarget.form?.requestSubmit();
                                }
                            }}
                            placeholder={labels.placeholder}
                            maxLength={4000}
                            rows={2}
                            disabled={sending || loadError}
                            className="max-h-32 min-h-11 flex-1 resize-y rounded-xl border border-input bg-background px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-50 md:text-sm"
                            aria-invalid={Boolean(validationError)}
                            aria-describedby={
                                validationError ? 'message-error' : undefined
                            }
                            dir="auto"
                        />
                        <Button
                            type="submit"
                            size="icon"
                            aria-label={sending ? labels.sending : labels.send}
                            disabled={
                                sending ||
                                loadError ||
                                Array.from(body.trim()).length > 2000
                            }
                        >
                            {sending ? (
                                <LoaderCircle
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Send aria-hidden="true" />
                            )}
                        </Button>
                    </div>
                    <div className="mt-1 flex items-center justify-between gap-3">
                        <p
                            id="message-error"
                            className="text-sm text-destructive"
                        >
                            {validationError}
                        </p>
                        <span
                            className="text-xs text-muted-foreground"
                            aria-live="polite"
                        >
                            {Array.from(body).length}/2000
                        </span>
                    </div>
                </form>
            </Card>

            <Dialog open={reportOpen} onOpenChange={setReportOpen}>
                <DialogContent closeLabel={messages.common.close}>
                    <DialogHeader>
                        <DialogTitle>{labels.reportTitle}</DialogTitle>
                        <DialogDescription>
                            {otherName}
                            {reportMessageId !== null
                                ? ` · ${labels.reportReason}`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="space-y-4"
                        onSubmit={(event) => void submitReport(event)}
                    >
                        <div className="space-y-2">
                            <label
                                htmlFor="report-reason"
                                className="text-sm font-medium"
                            >
                                {labels.reportReason}
                            </label>
                            <Input
                                id="report-reason"
                                value={reportReason}
                                onChange={(event) =>
                                    setReportReason(event.target.value)
                                }
                                maxLength={100}
                                required
                            />
                        </div>
                        <div className="space-y-2">
                            <label
                                htmlFor="report-details"
                                className="text-sm font-medium"
                            >
                                {labels.reportDetails}
                            </label>
                            <textarea
                                id="report-details"
                                value={reportDetails}
                                onChange={(event) =>
                                    setReportDetails(event.target.value)
                                }
                                maxLength={2000}
                                rows={4}
                                className="w-full rounded-xl border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                            />
                        </div>
                        {reportError && (
                            <p
                                className="text-sm text-destructive"
                                role="alert"
                            >
                                {reportError}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={reporting}
                                onClick={() => setReportOpen(false)}
                            >
                                {labels.cancel}
                            </Button>
                            <Button type="submit" disabled={reporting}>
                                {reporting
                                    ? labels.submittingReport
                                    : labels.submitReport}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
