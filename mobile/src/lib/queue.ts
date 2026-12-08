import { ApiError, type Api } from './api';
import type { KeyValueStore } from './storage';

/**
 * S16 Things done without signal wait here: finished lessons and quiz answers. They are sent in the
 * order they were done when the phone is back online. The server's answer replaces the guess the app
 * showed (a quiz is only passed when the server marks it).
 */

export interface QueuedAction {
    id: string;
    method: 'POST' | 'PUT';
    path: string;
    body: unknown;
    label: string;
    queuedAt: string;
}

export interface FlushResult {
    sent: { action: QueuedAction; response: unknown }[];
    rejected: { action: QueuedAction; error: ApiError }[];
    waiting: number;
}

const KEY = 'outbox';

export async function pending(store: KeyValueStore): Promise<QueuedAction[]> {
    const raw = await store.getItem(KEY);
    try {
        return raw === null ? [] : (JSON.parse(raw) as QueuedAction[]);
    } catch {
        return [];
    }
}

export async function enqueue(
    store: KeyValueStore,
    action: Omit<QueuedAction, 'id' | 'queuedAt'>,
    now: () => Date = () => new Date(),
): Promise<QueuedAction> {
    const list = await pending(store);
    const queued: QueuedAction = { ...action, id: `${now().getTime()}-${list.length}`, queuedAt: now().toISOString() };
    // The same action twice (a lesson finished twice offline) is sent once.
    const next = [...list.filter((a) => !(a.method === queued.method && a.path === queued.path)), queued];
    await store.setItem(KEY, JSON.stringify(next));
    return queued;
}

/**
 * Sends waiting actions in order. Stops at the first network failure (still offline) and keeps the
 * rest; an action the server refuses (for example a course that was unpublished) is dropped and
 * reported, so one bad action never blocks the others. A sign-out (401) keeps everything.
 */
export async function flush(api: Api, store: KeyValueStore): Promise<FlushResult> {
    const list = await pending(store);
    const result: FlushResult = { sent: [], rejected: [], waiting: 0 };
    const left: QueuedAction[] = [];
    for (let i = 0; i < list.length; i++) {
        const action = list[i];
        try {
            const response = action.method === 'POST' ? await api.post(action.path, action.body) : await api.put(action.path, action.body);
            result.sent.push({ action, response });
        } catch (error) {
            if (error instanceof ApiError && !error.offline && error.status !== 401 && error.status !== 429 && error.status < 500) {
                result.rejected.push({ action, error });
                continue;
            }
            left.push(...list.slice(i));
            break;
        }
    }
    await store.setItem(KEY, JSON.stringify(left));
    result.waiting = left.length;
    return result;
}
