import { ApiError, createApi } from '../src/lib/api';

function fakeFetch(responses: { status: number; body?: unknown; etag?: string }[], seen: { url: string; init: RequestInit }[] = []) {
    return (async (url: string, init: RequestInit) => {
        seen.push({ url, init });
        const r = responses.shift();
        if (!r) throw new TypeError('Network request failed');
        return new Response(r.body === undefined ? null : JSON.stringify(r.body), { status: r.status, headers: r.etag ? { ETag: r.etag } : {} });
    }) as unknown as typeof fetch;
}

describe('api client', () => {
    it('sends the token, the app version and JSON', async () => {
        const seen: { url: string; init: RequestInit }[] = [];
        const api = createApi({
            baseUrl: 'https://ge.example/',
            appVersion: '1.0.0',
            getToken: async () => 'tok',
            fetchImpl: fakeFetch([{ status: 200, body: { ok: true } }], seen),
        });
        await expect(api.post('/handoff', { path: '/x' })).resolves.toEqual({ ok: true });
        expect(seen[0].url).toBe('https://ge.example/api/v1/handoff');
        expect(seen[0].init.headers).toMatchObject({ Authorization: 'Bearer tok', 'X-App-Version': '1.0.0', 'Content-Type': 'application/json' });
    });

    it('turns server refusals into errors with field messages and reasons', async () => {
        const signedOut = jest.fn();
        const update = jest.fn();
        const api = createApi({
            baseUrl: 'https://ge.example',
            appVersion: '1.0.0',
            getToken: async () => null,
            onSignedOut: signedOut,
            onUpdateRequired: update,
            fetchImpl: fakeFetch([
                { status: 422, body: { message: 'Invalid', errors: { email: ['These credentials do not match.'] } } },
                { status: 401, body: { reason: 'signed_out' } },
                { status: 426, body: {} },
            ]),
        });
        const e = await api.post('/auth/token').catch((x) => x as ApiError);
        expect(e).toBeInstanceOf(ApiError);
        expect((e as ApiError).field('email')).toBe('These credentials do not match.');
        await api.get('/me').catch(() => undefined);
        expect(signedOut).toHaveBeenCalled();
        await api.get('/me').catch(() => undefined);
        expect(update).toHaveBeenCalled();
    });

    it('reports no signal as offline', async () => {
        const api = createApi({ baseUrl: 'https://ge.example', appVersion: '1.0.0', getToken: async () => null, fetchImpl: fakeFetch([]) });
        const e = (await api.get('/me').catch((x) => x)) as ApiError;
        expect(e.offline).toBe(true);
    });
});
