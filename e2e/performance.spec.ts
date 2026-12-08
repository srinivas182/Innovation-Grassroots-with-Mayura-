import { expect, test, type Page } from '@playwright/test';

import { statePath } from './people';

/**
 * S10.2 Pages load in under 2 seconds on 4G. Simulated here (4 Mbps down, 3 Mbps up, 100 ms
 * round trip) through a proxy that compresses like the production web server. The real figure is
 * measured on staging once the host is chosen (decision 2).
 */
const COMPRESSED = 'http://127.0.0.1:8124';
const FOUR_G = { offline: false, downloadThroughput: (4 * 1024 * 1024) / 8, uploadThroughput: (3 * 1024 * 1024) / 8, latency: 100 };
const BUDGET_MS = 2000;
// Low data: what a first visit downloads (compressed, fonts included).
const BUDGET_BYTES = 500 * 1024;

async function measure(page: Page, url: string) {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
    await cdp.send('Network.emulateNetworkConditions', FOUR_G);
    await page.goto(COMPRESSED + url, { waitUntil: 'load' });
    const timing = await page.evaluate(
        () =>
            new Promise<{ load: number; lcp: number; bytes: number }>((resolve) => {
                const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming;
                let lcp = 0;
                new PerformanceObserver((list) => {
                    for (const entry of list.getEntries()) {
                        lcp = Math.max(lcp, entry.startTime);
                    }
                }).observe({ type: 'largest-contentful-paint', buffered: true });
                setTimeout(() => {
                    const resources = performance.getEntriesByType('resource') as PerformanceResourceTiming[];
                    const bytes = resources.reduce((sum, r) => sum + (r.transferSize || r.encodedBodySize), nav.transferSize || nav.encodedBodySize);
                    resolve({ load: nav.loadEventEnd, lcp, bytes });
                }, 300);
            }),
    );
    await cdp.detach();

    return timing;
}

const PUBLIC = ['/', '/impact', '/stories', '/funding-report', '/diaspora'];

test.describe('On 4G', () => {
    for (const url of PUBLIC) {
        test(`${url} loads in under 2 seconds`, async ({ page }) => {
            const t = await measure(page, url);
            test.info().annotations.push({
                type: '4G',
                description: `load ${Math.round(t.load)} ms, LCP ${Math.round(t.lcp)} ms, ${Math.round(t.bytes / 1024)} KB`,
            });
            expect(t.load, `${url} load time`).toBeLessThan(BUDGET_MS);
            expect(t.lcp, `${url} largest paint`).toBeLessThan(BUDGET_MS);
            expect(t.bytes, `${url} first-visit download`).toBeLessThan(BUDGET_BYTES);
        });
    }

    test.describe('signed in', () => {
        test.use({ storageState: statePath('investor') });
        test('the pitch feed loads in under 2 seconds', async ({ page }) => {
            const t = await measure(page, '/investor/pitches');
            test.info().annotations.push({
                type: '4G',
                description: `load ${Math.round(t.load)} ms, LCP ${Math.round(t.lcp)} ms, ${Math.round(t.bytes / 1024)} KB`,
            });
            expect(t.load).toBeLessThan(BUDGET_MS);
            expect(t.lcp).toBeLessThan(BUDGET_MS);
        });
    });
});
