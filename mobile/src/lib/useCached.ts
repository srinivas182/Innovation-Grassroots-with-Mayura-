import { useCallback, useEffect, useState } from 'react';

import { ApiError } from './api';
import { fetchCached, type FetchResult } from './cache';
import { offlineStore } from './device';
import { useSession } from './session';

/** A screen's data: saved on the phone, refreshed when online, with pull-to-refresh. */
export function useCached<T>(path: string | null) {
    const { api } = useSession();
    const [data, setData] = useState<T | null>(null);
    const [savedAt, setSavedAt] = useState<string | null>(null);
    const [offline, setOffline] = useState(false);
    const [error, setError] = useState<ApiError | null>(null);
    const [loading, setLoading] = useState(true);

    const apply = useCallback((result: FetchResult<T> | ApiError) => {
        if (result instanceof ApiError) {
            setError(result);
        } else {
            setData(result.data);
            setSavedAt(result.savedAt);
            setOffline(result.offline);
            setError(null);
        }
        setLoading(false);
    }, []);

    const fetchIt = useCallback(
        (p: string) =>
            fetchCached<T>(api, offlineStore, p).catch((e: unknown) =>
                e instanceof ApiError ? e : new ApiError(500, { message: 'Something went wrong.' }),
            ),
        [api],
    );

    useEffect(() => {
        if (path === null) return;
        let live = true;
        fetchIt(path).then((r) => live && apply(r));
        return () => {
            live = false;
        };
    }, [path, fetchIt, apply]);

    const reload = useCallback(async () => {
        if (path === null) return;
        setLoading(true);
        apply(await fetchIt(path));
    }, [path, fetchIt, apply]);

    return { data, savedAt, offline, error, loading, reload };
}
