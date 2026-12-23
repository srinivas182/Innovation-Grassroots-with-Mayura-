import axios from 'axios';

/**
 * QA 23 Dec 2026: on the test server, PATCH requests did not reach the app (a reference marked "Called" never saved), while
 * POST did. Every PUT, PATCH and DELETE from the pages is therefore sent as a POST with `_method`, which Laravel reads
 * as the real method. Routes and controllers stay the same; only how the browser sends the request changes.
 */
export function sendWritesAsPost(): void {
    axios.interceptors.request.use((config) => {
        const method = (config.method ?? 'get').toUpperCase();
        if (method === 'PUT' || method === 'PATCH' || method === 'DELETE') {
            config.method = 'post';
            if (config.data instanceof FormData) {
                if (!config.data.has('_method')) config.data.append('_method', method);
            } else if (typeof config.data === 'string') {
                try {
                    config.data = JSON.stringify({ ...(JSON.parse(config.data || '{}') as Record<string, unknown>), _method: method });
                } catch {
                    config.data = JSON.stringify({ _method: method });
                }
            } else {
                config.data = { ...((config.data as Record<string, unknown> | undefined) ?? {}), _method: method };
            }
        }
        return config;
    });
}
