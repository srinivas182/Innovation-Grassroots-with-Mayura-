import { ApiError, type Api } from './api';
import type { KeyValueStore } from './storage';

/**
 * S16 Offline reading: every screen's data is kept on the phone. Online, the screen shows the saved
 * copy at once and refreshes it; offline, the saved copy is all it shows, with when it was saved.
 * Courses use the server's version (ETag), so an unchanged course costs almost no data.
 */

export interface Cached<T> {
    data: T;
    savedAt: string;
    etag?: string | null;
}

const KEY = (path: string) => `cache:${path}`;

export async function readCache<T>(store: KeyValueStore, path: string): Promise<Cached<T> | null> {
    const raw = await store.getItem(KEY(path));
    if (raw === null) return null;
    try {
        return JSON.parse(raw) as Cached<T>;
    } catch {
        return null;
    }
}

export interface FetchResult<T> {
    data: T | null;
    savedAt: string | null;
    offline: boolean;
}

/** Fetches a path, saving it for offline use; falls back to the saved copy when there is no signal. */
export async function fetchCached<T>(api: Api, store: KeyValueStore, path: string, now: () => Date = () => new Date()): Promise<FetchResult<T>> {
    const saved = await readCache<T>(store, path);
    try {
        const response = await api.raw<T>(path, { etag: saved?.etag ?? undefined });
        if (response.status === 304 && saved) {
            const refreshed: Cached<T> = { ...saved, savedAt: now().toISOString() };
            await store.setItem(KEY(path), JSON.stringify(refreshed));
            return { data: saved.data, savedAt: refreshed.savedAt, offline: false };
        }
        const entry: Cached<T> = { data: response.data as T, savedAt: now().toISOString(), etag: response.etag };
        await store.setItem(KEY(path), JSON.stringify(entry));
        return { data: entry.data, savedAt: entry.savedAt, offline: false };
    } catch (error) {
        if (error instanceof ApiError && error.offline) {
            return { data: saved?.data ?? null, savedAt: saved?.savedAt ?? null, offline: true };
        }
        throw error;
    }
}

/** Removes everything saved for the person, used when they sign out. */
export async function clearCache(store: KeyValueStore, paths: string[]): Promise<void> {
    await Promise.all(paths.map((p) => store.removeItem(KEY(p))));
}
