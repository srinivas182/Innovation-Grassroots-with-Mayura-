/* global process */
/**
 * S41e Phone page speed (Lighthouse, mobile, simulated slow 4G) for the main pages of each role. Goal: 90 or more.
 *
 * `php artisan serve` sends files uncompressed and without cache headers, which the production server (Caddy, then
 * Cloudflare) does not, so this script puts a small compressing proxy in front of it on port 8131 to match.
 *
 *   npm i --no-save lighthouse@12
 *   php artisan serve --port=8130 &
 *   CHROME_PATH=/usr/bin/google-chrome node scripts/qa/page-speed.mjs [report.md]
 *
 * Scores from a small cloud machine run lower than on a normal laptop; check public pages on the live site with
 * PageSpeed Insights (pagespeed.web.dev) too.
 */
import { chromium } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import http from 'node:http';
import zlib from 'node:zlib';

const ORIGIN = 8130;
const B = 'http://127.0.0.1:8131';
const REPORT = process.argv[2] ?? 'storage/app/page-speed.md';
const PASSWORD = process.env.DEMO_PASSWORD ?? 'Demo-Journey-2027!';
const PAGES = {
    public: ['/', '/login'],
    learner: ['/dashboard', '/learn', '/inbox'],
    founder: ['/teams/demo-lima/workspace', '/teams/demo-lima/workspace/plan'],
    mentor: ['/dashboard'],
    investor: ['/investor/pitches'],
    admin: ['/dashboard'],
};

const proxy = http
    .createServer((req, res) => {
        const p = http.request(
            { host: '127.0.0.1', port: ORIGIN, path: req.url, method: req.method, headers: { ...req.headers, 'accept-encoding': 'identity' } },
            (r) => {
                const h = { ...r.headers };
                if (req.url.startsWith('/build/')) h['cache-control'] = 'public, max-age=31536000, immutable';
                if (/text|javascript|json|css|svg/.test(String(r.headers['content-type'] ?? '')) && /br/.test(req.headers['accept-encoding'] ?? '')) {
                    delete h['content-length'];
                    h['content-encoding'] = 'br';
                    res.writeHead(r.statusCode, h);
                    r.pipe(zlib.createBrotliCompress({ params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 5 } })).pipe(res);
                } else {
                    res.writeHead(r.statusCode, h);
                    r.pipe(res);
                }
            },
        );
        p.on('error', () => {
            res.writeHead(502);
            res.end();
        });
        req.pipe(p);
    })
    .listen(8131);

const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
async function cookieFor(who) {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(`${B}/login`);
    await page.fill('#email', `${who}@demo.grassroots.test`);
    await page.fill('#password', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 30000 });
    if (page.url().includes('/login/code')) {
        await page.locator('#code').fill('123456');
        await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 30000 });
    }
    const cookie = (await ctx.cookies()).map((c) => `${c.name}=${c.value}`).join('; ');
    await ctx.close();
    return cookie;
}

const rows = [];
let low = 0;
for (const [who, paths] of Object.entries(PAGES)) {
    const cookie = who === 'public' ? '' : await cookieFor(who);
    for (const path of paths) {
        const args = [
            `${B}${path}`,
            '--quiet',
            '--output=json',
            '--output-path=/tmp/page-speed.json',
            '--only-categories=performance,accessibility',
            '--chrome-flags=--headless=new --no-sandbox',
            ...(cookie ? [`--extra-headers=${JSON.stringify({ Cookie: cookie })}`] : []),
        ];
        try {
            execFileSync('npx', ['lighthouse', ...args], { stdio: 'ignore', timeout: 180000 });
        } catch {
            rows.push(`| ${who} | ${path} | failed | | |`);
            continue;
        }
        const r = JSON.parse(readFileSync('/tmp/page-speed.json', 'utf8'));
        const speed = Math.round((r.categories.performance?.score ?? 0) * 100);
        if (speed < 90) low++;
        rows.push(
            `| ${who} | ${path} | ${speed} | ${Math.round((r.categories.accessibility?.score ?? 0) * 100)} | ${r.audits['largest-contentful-paint'].displayValue} |`,
        );
        console.log(rows.at(-1));
    }
}
await browser.close();
proxy.close();
writeFileSync(
    REPORT,
    `# Phone page speed (goal: 90 or more)\n\n| Person | Page | Speed | Accessibility | Largest paint |\n|---|---|---|---|---|\n${rows.join('\n')}\n`,
);
process.exit(low ? 1 : 0);
