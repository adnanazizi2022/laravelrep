import { router } from '@inertiajs/react';
import { Bell, CheckCheck, LoaderCircle, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { messagingRequest } from '@/lib/messaging-api';
import { useLanguage } from '@/lib/language';
import { conversationPage } from '@/routes/messaging';

const notificationListUrl = '/notifications?per_page=10';
const unreadCountUrl = '/notifications/unread-count';
const readAllUrl = '/notifications/read-all';
const pollInterval = 30_000;

type NewMessageNotificationItem = {
    id: string;
    conversation_id: number;
    message_id: number;
    event_type: 'new_message';
    read_at: string | null;
    created_at: string | null;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null;
}

function isNotification(value: unknown): value is NewMessageNotificationItem {
    return (
        isRecord(value) &&
        typeof value.id === 'string' &&
        /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(
            value.id,
        ) &&
        typeof value.conversation_id === 'number' &&
        Number.isSafeInteger(value.conversation_id) &&
        value.conversation_id > 0 &&
        typeof value.message_id === 'number' &&
        Number.isSafeInteger(value.message_id) &&
        value.message_id > 0 &&
        value.event_type === 'new_message' &&
        (value.read_at === null || typeof value.read_at === 'string') &&
        (value.created_at === null || typeof value.created_at === 'string')
    );
}

function parseNotificationList(payload: unknown): NewMessageNotificationItem[] {
    if (!isRecord(payload) || !Array.isArray(payload.data)) {
        throw new Error('Invalid notification response.');
    }

    if (!payload.data.every(isNotification)) {
        throw new Error('Invalid notification item.');
    }

    return payload.data.map((item) => ({
        id: item.id,
        conversation_id: item.conversation_id,
        message_id: item.message_id,
        event_type: item.event_type,
        read_at: item.read_at,
        created_at: item.created_at,
    }));
}

function parseUnreadCount(payload: unknown): number {
    if (
        !isRecord(payload) ||
        !isRecord(payload.data) ||
        typeof payload.data.unread_count !== 'number' ||
        !Number.isSafeInteger(payload.data.unread_count) ||
        payload.data.unread_count < 0
    ) {
        throw new Error('Invalid unread notification count.');
    }

    return payload.data.unread_count;
}

function formatRelativeTime(value: string | null, locale: string): string {
    if (!value) {
        return '';
    }

    const timestamp = Date.parse(value);

    if (!Number.isFinite(timestamp)) {
        return '';
    }

    const seconds = Math.round((timestamp - Date.now()) / 1000);
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['year', 60 * 60 * 24 * 365],
        ['month', 60 * 60 * 24 * 30],
        ['day', 60 * 60 * 24],
        ['hour', 60 * 60],
        ['minute', 60],
        ['second', 1],
    ];
    const [unit, secondsPerUnit] =
        units.find(([, size]) => Math.abs(seconds) >= size) ?? units[5];

    return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(
        Math.round(seconds / secondsPerUnit),
        unit,
    );
}

export function NotificationCenter() {
    const { direction, locale, messages } = useLanguage();
    const labels = messages.notifications;
    const [open, setOpen] = useState(false);
    const [notifications, setNotifications] = useState<
        NewMessageNotificationItem[]
    >([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [hasLoaded, setHasLoaded] = useState(false);
    const [loading, setLoading] = useState(false);
    const hasLoadedRef = useRef(false);
    const [error, setError] = useState(false);
    const [markingAll, setMarkingAll] = useState(false);
    const [pendingIds, setPendingIds] = useState<Set<string>>(() => new Set());
    const mountedRef = useRef(false);
    const inFlightRef = useRef(false);
    const refreshQueuedRef = useRef(false);
    const controllerRef = useRef<AbortController | null>(null);
    const pendingIdsRef = useRef(new Set<string>());
    const refreshRef = useRef<() => Promise<void>>(async () => {});

    const refresh = useCallback(async () => {
        if (!mountedRef.current) {
            return;
        }

        if (inFlightRef.current) {
            refreshQueuedRef.current = true;

            return;
        }

        inFlightRef.current = true;
        const controller = new AbortController();
        controllerRef.current = controller;

        if (!hasLoadedRef.current) {
            setLoading(true);
        }

        try {
            const [listPayload, countPayload] = await Promise.all([
                messagingRequest<unknown>(
                    notificationListUrl,
                    'GET',
                    undefined,
                    controller.signal,
                ),
                messagingRequest<unknown>(
                    unreadCountUrl,
                    'GET',
                    undefined,
                    controller.signal,
                ),
            ]);

            if (!controller.signal.aborted) {
                setNotifications(parseNotificationList(listPayload));
                setUnreadCount(parseUnreadCount(countPayload));
                setError(false);
                hasLoadedRef.current = true;
            }
        } catch {
            if (!controller.signal.aborted) {
                setError(true);
            }
        } finally {
            inFlightRef.current = false;

            if (controllerRef.current === controller) {
                controllerRef.current = null;
            }

            if (!controller.signal.aborted) {
                setHasLoaded(true);
                setLoading(false);
                hasLoadedRef.current = true;
            }

            if (
                refreshQueuedRef.current &&
                mountedRef.current &&
                document.visibilityState === 'visible'
            ) {
                refreshQueuedRef.current = false;
                window.setTimeout(() => void refreshRef.current(), 0);
            }
        }
    }, []);

    useEffect(() => {
        refreshRef.current = refresh;
    }, [refresh]);

    useEffect(() => {
        mountedRef.current = true;
        if (document.visibilityState === 'visible') {
            void refresh();
        }

        const poll = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void refreshRef.current();
            }
        }, pollInterval);
        const handleVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                void refreshRef.current();
            }
        };

        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            mountedRef.current = false;
            window.clearInterval(poll);
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
            controllerRef.current?.abort();
        };
    }, [refresh]);

    const handleOpenChange = (nextOpen: boolean) => {
        setOpen(nextOpen);

        if (nextOpen && document.visibilityState === 'visible') {
            void refreshRef.current();
        }
    };

    const markNotificationRead = async (
        notification: NewMessageNotificationItem,
    ) => {
        if (pendingIdsRef.current.has(notification.id)) {
            return;
        }

        pendingIdsRef.current.add(notification.id);
        setPendingIds(new Set(pendingIdsRef.current));

        try {
            await messagingRequest(
                `/notifications/${encodeURIComponent(notification.id)}/read`,
                'PATCH',
            );
            setNotifications((current) =>
                current.map((item) =>
                    item.id === notification.id
                        ? {
                              ...item,
                              read_at: item.read_at ?? new Date().toISOString(),
                          }
                        : item,
                ),
            );

            if (notification.read_at === null) {
                setUnreadCount((current) => Math.max(0, current - 1));
            }

            setError(false);
            setOpen(false);
            router.visit(
                conversationPage({
                    conversation: notification.conversation_id,
                }).url,
            );
        } catch {
            setError(true);
        } finally {
            pendingIdsRef.current.delete(notification.id);
            setPendingIds(new Set(pendingIdsRef.current));
        }
    };

    const markAllRead = async () => {
        if (markingAll || unreadCount === 0) {
            return;
        }

        setMarkingAll(true);

        try {
            await messagingRequest(readAllUrl, 'PATCH');
            const readAt = new Date().toISOString();
            setNotifications((current) =>
                current.map((item) => ({
                    ...item,
                    read_at: item.read_at ?? readAt,
                })),
            );
            setUnreadCount(0);
            setError(false);
        } catch {
            setError(true);
        } finally {
            setMarkingAll(false);
        }
    };

    const retry = () => {
        void refreshRef.current();
    };

    return (
        <DropdownMenu
            dir={direction}
            open={open}
            onOpenChange={handleOpenChange}
        >
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative rounded-xl"
                    aria-label={
                        unreadCount > 0
                            ? `${labels.bell}. ${labels.unreadCount.replace('{count}', String(unreadCount))}`
                            : labels.bell
                    }
                    aria-haspopup="menu"
                    aria-expanded={open}
                >
                    <Bell aria-hidden="true" />
                    {unreadCount > 0 && (
                        <span
                            aria-hidden="true"
                            className="absolute -end-1 -top-1 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-destructive-foreground"
                        >
                            {unreadCount > 99 ? '99+' : unreadCount}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align={direction === 'rtl' ? 'start' : 'end'}
                className="max-h-[min(32rem,calc(100vh-6rem))] w-[min(24rem,calc(100vw-2rem))] overflow-y-auto rounded-2xl border-border/80 p-2 shadow-xl"
            >
                <DropdownMenuGroup className="flex items-center justify-between gap-3 rounded-xl bg-muted/60 px-3 py-2">
                    <DropdownMenuLabel className="p-0">
                        {labels.title}
                    </DropdownMenuLabel>
                    <DropdownMenuItem
                        disabled={unreadCount === 0 || markingAll}
                        onSelect={(event) => {
                            event.preventDefault();
                            void markAllRead();
                        }}
                        className="h-8 cursor-pointer px-2 text-xs"
                    >
                        {markingAll ? (
                            <LoaderCircle
                                aria-hidden="true"
                                className="animate-spin"
                            />
                        ) : (
                            <CheckCheck aria-hidden="true" />
                        )}
                        {labels.markAllRead}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                {error && (
                    <DropdownMenuItem
                        onSelect={(event) => {
                            event.preventDefault();
                            retry();
                        }}
                        className="whitespace-normal text-error"
                    >
                        <span role="alert">{labels.error}</span>
                        <span className="ms-auto flex items-center gap-1 text-xs whitespace-nowrap">
                            <RefreshCw aria-hidden="true" />
                            {labels.retry}
                        </span>
                    </DropdownMenuItem>
                )}
                {loading && !hasLoaded ? (
                    <div
                        className="flex items-center justify-center gap-2 px-3 py-8 text-sm text-muted-foreground"
                        role="status"
                    >
                        <LoaderCircle
                            aria-hidden="true"
                            className="animate-spin"
                        />
                        {labels.loading}
                    </div>
                ) : notifications.length === 0 && !error ? (
                    <p className="px-3 py-8 text-center text-sm text-muted-foreground">
                        {labels.empty}
                    </p>
                ) : (
                    notifications.map((notification) => {
                        const timestamp = formatRelativeTime(
                            notification.created_at,
                            locale,
                        );
                        const isUnread = notification.read_at === null;

                        return (
                            <DropdownMenuItem
                                key={notification.id}
                                disabled={pendingIds.has(notification.id)}
                                onSelect={(event) => {
                                    event.preventDefault();
                                    void markNotificationRead(notification);
                                }}
                                className={`items-start gap-3 rounded-xl px-3 py-3 whitespace-normal ${
                                    isUnread ? 'bg-primary/[0.06]' : ''
                                }`}
                                aria-label={`${labels.newMessage}${timestamp ? ` ${timestamp}` : ''}`}
                            >
                                <span
                                    aria-hidden="true"
                                    className={`mt-1.5 size-2 shrink-0 rounded-full ${
                                        isUnread
                                            ? 'bg-primary'
                                            : 'bg-muted-foreground/30'
                                    }`}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm">
                                        {labels.newMessage}
                                    </span>
                                    {timestamp && (
                                        <time
                                            className="mt-1 block text-xs text-muted-foreground"
                                            dateTime={
                                                notification.created_at ??
                                                undefined
                                            }
                                        >
                                            {timestamp}
                                        </time>
                                    )}
                                </span>
                                {pendingIds.has(notification.id) && (
                                    <LoaderCircle
                                        aria-hidden="true"
                                        className="animate-spin"
                                    />
                                )}
                            </DropdownMenuItem>
                        );
                    })
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
