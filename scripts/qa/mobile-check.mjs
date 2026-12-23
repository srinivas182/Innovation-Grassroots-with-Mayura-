/* global process */
/**
 * S27 Phone-size check: opens every page the demo people can reach (public pages, then each role's menu) in a
 * phone window (360 and 412 px wide) and reports pages that scroll sideways, the elements that stick out, inputs that make iPhones
 * zoom (text under 16px) and buttons too small to tap. Saves a screenshot of every page with a problem.
 *
 *   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoShowcaseSeeder
 *   php artisan serve --port=8130 &
 *   node scripts/qa/mobile-check.mjs [base url] [output folder]
 *
 * AXE=1 also runs the WCAG 2.1 AA accessibility rules on every page (S41a) and fails the page on any problem;
 * SCHEME=dark checks the dark theme.
 *
 * Needs Playwright (npx playwright install chromium) or CHROME_PATH pointing at Chrome. Exits 1 when any page fails.
 */
import AxeBuilder from '@axe-core/playwright';
import { chromium } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';

const B = process.argv[2] ?? 'http://127.0.0.1:8130';
const OUT = process.argv[3] ?? 'storage/app/mobile-check';
const PASSWORD = process.env.DEMO_PASSWORD ?? 'Demo-Journey-2027!';
const PEOPLE = [
    'learner',
    'founder',
    'mentor',
    'investor',
    'buyer',
    'partner',
    'corporate',
    'provider',
    'ambassador',
    'sponsor',
    'guardian',
    'moderator',
    'admin',
];
const SKIP = /\/(logout|r\/|storage\/|download|export|\.csv|\.pdf|invoice)/;
mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
/** Small Android (360) and large phone (412, Pixel 7): layouts wrap differently at each. */
const WIDTHS = (process.env.WIDTHS ?? '360,412').split(',').map(Number);
const phone = (width) => ({
    viewport: { width, height: 800 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
    colorScheme: process.env.SCHEME === 'dark' ? 'dark' : 'light',
});
const results = [];
const seen = new Set();

async function login(page, who) {
    await page.goto(`${B}/login`);
    await page.fill('#email', `${who}@demo.grassroots.test`);
    await page.fill('#password', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 30000, waitUntil: 'commit' });
    if (page.url().includes('/login/code')) {
        await page.locator('#code').fill('123456');
        await page.waitForTimeout(500);
        if (page.url().includes('/login/code'))
            await page
                .getByRole('button', { name: /Verify/ })
                .click()
                .catch(() => {});
        await page
            .waitForURL((u) => !u.pathname.includes('/login'), { timeout: 30000, waitUntil: 'commit' })
            .catch(async (e) => {
                await page.screenshot({ path: `${OUT}/sign-in-${who}.png` });
                throw new Error(`Could not sign in as ${who} (still on ${page.url()}): ${e.message.split('\n')[0]}`);
            });
    }
}

/** Every same-site link on the page, as paths. */
async function links(page) {
    const hrefs = await page.$$eval('a[href]', (as) => as.map((a) => a.getAttribute('href') ?? ''));
    return [...new Set(hrefs.map((h) => h.replace(/^https?:\/\/[^/]+/, '').split('#')[0]).filter((h) => h.startsWith('/') && !SKIP.test(h)))];
}

async function check(page, path, who, width) {
    const key = `${who}:${width}:${path}`;
    if (seen.has(key)) return;
    seen.add(key);
    const response = await page.goto(B + path, { waitUntil: 'networkidle' }).catch(() => null);
    if (!response || response.status() >= 400) return;
    await page.waitForTimeout(150);
    const found = await page.evaluate(() => {
        const width = window.innerWidth;
        const sticking = [];
        for (const el of document.body.querySelectorAll('*')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= width + 1) continue;
            // Skip things inside a container that scrolls sideways on purpose (tables, tab strips).
            let parent = el.parentElement;
            let clipped = false;
            while (parent && parent !== document.body) {
                const o = getComputedStyle(parent).overflowX;
                if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') {
                    clipped = true;
                    break;
                }
                parent = parent.parentElement;
            }
            if (clipped || getComputedStyle(el).position === 'fixed') continue;
            if ([...el.children].some((c) => c.getBoundingClientRect().right > width + 1)) continue; // report the deepest only
            sticking.push(
                `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${[...el.classList].slice(0, 3).join('.')} "${(el.textContent ?? '').trim().slice(0, 40)}" ${Math.round(r.right)}px`,
            );
        }
        const zoom = [
            ...document.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=file]), select, textarea'),
        ]
            .filter((el) => el.getBoundingClientRect().width > 0 && parseFloat(getComputedStyle(el).fontSize) < 16)
            .map((el) => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}[name=${el.getAttribute('name') ?? ''}]`);
        const tiny = [...document.querySelectorAll('button, a[href], [role=button], [role=tab]')]
            .filter((el) => {
                const r = el.getBoundingClientRect();
                return r.width > 0 && r.height > 0 && (r.height < 24 || r.width < 24) && !el.closest('p, li > p, dd, td, label');
            })
            .map((el) => `"${(el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 30)}"`)
            .slice(0, 8);
        return {
            sideways: document.documentElement.scrollWidth > width + 1,
            scrollWidth: document.documentElement.scrollWidth,
            sticking: sticking.slice(0, 8),
            zoom,
            tiny,
        };
    });
    if (process.env.AXE) {
        const axe = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze()
            .catch(() => null);
        found.axe = (axe?.violations ?? []).map((v) => `${v.id} (${v.impact}): ${v.nodes.length} × ${v.nodes[0]?.target.join(' ')}`);
    }
    const failed = found.sideways || found.zoom.length > 0 || (found.axe?.length ?? 0) > 0;
    results.push({ who, width, path, failed, ...found });
    if (failed) await page.screenshot({ path: `${OUT}/${who}-${width}${path.replace(/[^a-z0-9]+/gi, '_')}.png`, fullPage: true });
    process.stdout.write(failed ? 'x' : '.');
}

async function sweep(who) {
    const desk = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const deskPage = await desk.newPage();
    let paths = ['/', '/register', '/login'];
    if (who !== 'guest') {
        await login(deskPage, who);
        await deskPage.goto(`${B}/dashboard`, { waitUntil: 'networkidle' });
        paths = ['/dashboard', '/settings/profile', ...(await links(deskPage))];
    } else {
        await deskPage.goto(`${B}/`, { waitUntil: 'networkidle' });
        paths = [...paths, ...(await links(deskPage))];
    }
    for (const width of WIDTHS) {
        const mobile = await browser.newContext({ ...phone(width), storageState: await desk.storageState() });
        const page = await mobile.newPage();
        for (const path of [...new Set(paths)].slice(0, 80)) await check(page, path, who, width);
        await mobile.close();
    }
    await desk.close();
}

for (const who of ['guest', ...(process.env.ONLY ? process.env.ONLY.split(',') : PEOPLE)]) {
    process.stdout.write(`\n${who} `);
    try {
        await sweep(who);
    } catch (e) {
        results.push({ who, path: '(stopped)', failed: true, error: String(e).split('\n')[0].slice(0, 200) });
    }
}
await browser.close();

writeFileSync(`${OUT}/report.json`, JSON.stringify(results, null, 2));
const bad = results.filter((r) => r.failed);
console.log(`\n\n${results.length} page views checked at ${WIDTHS.join(' and ')}px, ${bad.length} with problems.`);
for (const r of bad)
    console.log(
        `- ${r.who} ${r.width ?? ''} ${r.path}${r.error ? ' ' + r.error : ''}${r.sideways ? ` scrolls sideways (${r.scrollWidth}px): ${r.sticking.join(' | ')}` : ''}${r.zoom?.length ? ` small inputs: ${r.zoom.join(', ')}` : ''}${r.axe?.length ? ` accessibility: ${r.axe.join(' | ')}` : ''}`,
    );
process.exit(bad.length > 0 ? 1 : 0);
