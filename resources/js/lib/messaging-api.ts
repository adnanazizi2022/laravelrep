export class MessagingApiError extends Error {
    status: number;
    validationErrors: Record<string, string[]>;

    constructor(
        status: number,
        message: string,
        validationErrors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'MessagingApiError';
        this.status = status;
        this.validationErrors = validationErrors;
    }
}

function csrfToken(): string | undefined {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));

    return cookie
        ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))
        : undefined;
}

export async function messagingRequest<T>(
    url: string,
    method: 'GET' | 'POST' | 'PATCH' | 'DELETE' = 'GET',
    body?: Record<string, unknown>,
    signal?: AbortSignal,
): Promise<T> {
    const token = csrfToken();
    const response = await fetch(url, {
        method,
        cache: 'no-store',
        credentials: 'same-origin',
        signal,
        headers: {
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(token ? { 'X-XSRF-TOKEN': token } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });

    let payload: unknown;

    try {
        payload = await response.json();
    } catch {
        throw new MessagingApiError(response.status, '');
    }

    if (!response.ok) {
        const result =
            typeof payload === 'object' && payload !== null
                ? (payload as {
                      message?: unknown;
                      errors?: unknown;
                  })
                : {};
        const errors =
            typeof result.errors === 'object' && result.errors !== null
                ? (result.errors as Record<string, string[]>)
                : {};

        throw new MessagingApiError(
            response.status,
            typeof result.message === 'string' ? result.message : '',
            errors,
        );
    }

    return payload as T;
}
