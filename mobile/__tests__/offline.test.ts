import { createApi } from '../src/lib/api';
import { fetchCached } from '../src/lib/cache';
import { enqueue, flush, pending } from '../src/lib/queue';
import { memoryStore } from '../src/lib/storage';

type Reply = { status: number; body?: unknown; etag?: string } | 'offline';

function apiWith(replies: Reply[], seen: { url: string; init: RequestInit }[] = []) {
    const fetchImpl = (async (url: string, init: RequestInit) => {
        seen.push({ url, init });
        const r = replies.shift();
        if (!r || r === 'offline') throw new TypeError('Network request failed');
        return new Response(r.body === undefined ? null : JSON.stringify(r.body), { status: r.status, headers: r.etag ? { ETag: r.etag } : {} });
    }) as unknown as typeof fetch;
    return createApi({ baseUrl: 'https://ge.example', appVersion: '1.0.0', getToken: async () => 'tok', fetchImpl });
}

describe('offline reading', () => {
    it('saves a course, checks its version, and shows the saved copy without signal', async () => {
        const store = memoryStore();
        const seen: { url: string; init: RequestInit }[] = [];
        const api = apiWith([{ status: 200, body: { title: 'Start here' }, etag: '"v1"' }, { status: 304, etag: '"v1"' }, 'offline'], seen);

        expect((await fetchCached<{ title: string }>(api, store, '/learning/courses/start-here')).data?.title).toBe('Start here');
        const again = await fetchCached<{ title: string }>(api, store, '/learning/courses/start-here');
        expect(seen[1].init.headers).toMatchObject({ 'If-None-Match': '"v1"' });
        expect(again.data?.title).toBe('Start here');
        const offline = await fetchCached<{ title: string }>(api, store, '/learning/courses/start-here');
        expect(offline).toMatchObject({ offline: true, data: { title: 'Start here' } });
    });
});

describe('the offline queue', () => {
    it('keeps lessons finished offline and sends them in order when back online', async () => {
        const store = memoryStore();
        await enqueue(store, { method: 'POST', path: '/learning/lessons/1/complete', body: { offline: true }, label: 'One' });
        await enqueue(store, { method: 'POST', path: '/learning/lessons/2/complete', body: { answers: { 5: 1 }, offline: true }, label: 'Quiz' });
        // The same lesson twice is sent once.
        await enqueue(store, { method: 'POST', path: '/learning/lessons/1/complete', body: { offline: true }, label: 'One' });
        expect((await pending(store)).map((a) => a.path)).toEqual(['/learning/lessons/2/complete', '/learning/lessons/1/complete']);

        const still = await flush(apiWith(['offline']), store);
        expect(still).toMatchObject({ waiting: 2, sent: [] });

        const seen: { url: string; init: RequestInit }[] = [];
        const done = await flush(
            apiWith(
                [
                    { status: 200, body: { passed: true } },
                    { status: 200, body: { passed: true } },
                ],
                seen,
            ),
            store,
        );
        expect(done.sent).toHaveLength(2);
        expect(seen.map((s) => s.url)).toEqual([
            'https://ge.example/api/v1/learning/lessons/2/complete',
            'https://ge.example/api/v1/learning/lessons/1/complete',
        ]);
        expect(await pending(store)).toEqual([]);
    });

    it('drops an action the server refuses so it does not block the rest, but keeps everything when signed out', async () => {
        const store = memoryStore();
        await enqueue(store, { method: 'POST', path: '/learning/lessons/9/complete', body: {}, label: 'Gone' });
        await enqueue(store, { method: 'POST', path: '/learning/lessons/3/complete', body: {}, label: 'Three' });

        const signedOut = await flush(apiWith([{ status: 401, body: {} }]), store);
        expect(signedOut.waiting).toBe(2);

        const result = await flush(
            apiWith([
                { status: 403, body: { message: 'This course is no longer available.' } },
                { status: 200, body: {} },
            ]),
            store,
        );
        expect(result.rejected[0].action.label).toBe('Gone');
        expect(result.sent[0].action.label).toBe('Three');
        expect(result.waiting).toBe(0);
    });
});
