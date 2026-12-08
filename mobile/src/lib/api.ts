/**
 * S16 The app's client for the platform's /api/v1. Pure TypeScript (no React Native imports) so it
 * can be tested; the token and fetch are passed in.
 */

export interface ApiErrorBody {
    message?: string;
    reason?: string;
    errors?: Record<string, string[]>;
    [key: string]: unknown;
}

export class ApiError extends Error {
    constructor(
        public readonly status: number,
        public readonly body: ApiErrorBody,
    ) {
        super(body.message ?? `Request failed (${status})`);
    }

    /** A network failure (no signal), as opposed to the server saying no. */
    get offline(): boolean {
        return this.status === 0;
    }

    /** The first message for a field, for showing under an input. */
    field(name: string): string | undefined {
        return this.body.errors?.[name]?.[0];
    }
}

export interface ApiOptions {
    baseUrl: string;
    appVersion: string;
    getToken: () => Promise<string | null>;
    fetchImpl?: typeof fetch;
    /** Told when the server says the person must sign in again or update the app. */
    onSignedOut?: () => void;
    onUpdateRequired?: () => void;
}

export interface RequestOptions {
    method?: 'GET' | 'POST' | 'PUT' | 'DELETE';
    body?: unknown;
    etag?: string;
}

export interface ApiResponse<T> {
    status: number;
    data: T | null;
    etag: string | null;
}

export function createApi(options: ApiOptions) {
    const doFetch = options.fetchImpl ?? fetch;

    async function raw<T>(path: string, { method = 'GET', body, etag }: RequestOptions = {}): Promise<ApiResponse<T>> {
        const token = await options.getToken();
        const headers: Record<string, string> = { Accept: 'application/json', 'X-App-Version': options.appVersion };
        if (token) headers.Authorization = `Bearer ${token}`;
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (etag) headers['If-None-Match'] = etag;

        let response: Response;
        try {
            response = await doFetch(`${options.baseUrl.replace(/\/$/, '')}/api/v1${path}`, {
                method,
                headers,
                body: body === undefined ? undefined : JSON.stringify(body),
            });
        } catch {
            throw new ApiError(0, { message: 'No connection. We will try again when you are back online.', reason: 'offline' });
        }
        if (response.status === 304) {
            return { status: 304, data: null, etag: response.headers.get('ETag') };
        }
        const text = await response.text();
        let json: unknown = null;
        try {
            json = text === '' ? null : JSON.parse(text);
        } catch {
            json = null;
        }
        if (!response.ok) {
            const errorBody = (json ?? {}) as ApiErrorBody;
            if (response.status === 401) options.onSignedOut?.();
            if (response.status === 426) options.onUpdateRequired?.();
            throw new ApiError(response.status, errorBody);
        }

        return { status: response.status, data: json as T, etag: response.headers.get('ETag') };
    }

    return {
        raw,
        async get<T>(path: string): Promise<T> {
            return (await raw<T>(path)).data as T;
        },
        async post<T>(path: string, body: unknown = {}): Promise<T> {
            return (await raw<T>(path, { method: 'POST', body })).data as T;
        },
        async put<T>(path: string, body: unknown = {}): Promise<T> {
            return (await raw<T>(path, { method: 'PUT', body })).data as T;
        },
        async delete<T>(path: string): Promise<T> {
            return (await raw<T>(path, { method: 'DELETE' })).data as T;
        },
    };
}

export type Api = ReturnType<typeof createApi>;
