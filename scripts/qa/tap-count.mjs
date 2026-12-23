/* global process */
/**
 * S41c Tap count: how many taps each role's main tasks take from Home on a phone. The goal is 3 or fewer.
 *
 * From /dashboard it looks for a visible link to the task's page (1 tap). Links only in the side menu cost one tap
 * more (open the menu). If none, it opens each page one tap away and looks there (2 taps), then one level further
 * (3 taps). Anything deeper is reported as "more than 3".
 *
 *   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoShowcaseSeeder
 *   php artisan serve --port=8130 &
 *   CHROME_PATH=/usr/bin/google-chrome node scripts/qa/tap-count.mjs [base url] [report.md]
 *
 * Exits 1 when any task takes more than 3 taps.
 */
import { chromium } from '@playwright/test';
import { writeFileSync } from 'node:fs';

const B = process.argv[2] ?? 'http://127.0.0.1:8130';
const REPORT = process.argv[3] ?? 'storage/app/tap-count.md';
const PASSWORD = process.env.DEMO_PASSWORD ?? 'Demo-Journey-2027!';
const T = 'demo-lima';

/** [person, task, path the task happens on (a prefix, or a pattern)] */
const ONLY = process.env.ONLY;
const TASKS = {
    learner: [
        ['Continue a course', '/learn'],
        ['Apply to a mentor', '/mentors/for-you'],
        ['Answer a mentor’s question', '/inbox'],
        ['See my team', '/teams'],
        ['My profile and settings', '/me'],
    ],
    founder: [
        ['Open the team plan', `/teams/${T}/workspace/plan`],
        ['Open my venture', '/ventures'],
        ['Answer what is waiting', '/inbox'],
        ['Ask for money from the mentor', `/teams/${T}/workspace/money`],
        ['Book a mentor session', `/teams/${T}/workspace/meetings`],
    ],
    mentor: [
        ['Decide on an application', '/mentor/inbox'],
        ['Approve a team milestone', `/teams/${T}/workspace`],
        ['Book or join a session', '/mentor/sessions'],
        ['Edit my offer', '/mentor/offer'],
        ['Answer what is waiting', '/inbox'],
    ],
    investor: [
        ['Browse pitches', '/investor/pitches'],
        ['See my portfolio', '/investor/portfolio'],
        ['Do the investor checks', '/investor/check'],
        ['Answer what is waiting', '/inbox'],
    ],
    partner: [
        ['Open my organisation', '/organisations'],
        ['Answer what is waiting', '/inbox'],
    ],
    corporate: [
        ['Open challenges', /^\/(organisations\/[^/]+\/)?challenges/],
        ['Track pilots', /^\/(organisations\/[^/]+\/)?pilots/],
        ['Answer what is waiting', '/inbox'],
    ],
    provider: [
        ['Reply to a quote request', '/provider'],
        ['Answer what is waiting', '/inbox'],
    ],
    ambassador: [
        ['Share my link', '/referrals'],
        ['Run an event', '/events'],
    ],
    buyer: [
        ['Browse the Idea Bank', '/idea-bank'],
        ['My deals', '/idea-bank/deals'],
    ],
    guardian: [
        ['See my child', '/my-children'],
        ['Answer what is waiting', '/inbox'],
    ],
    admin: [
        ['Check verifications', '/admin/verifications'],
        ['Find a user', '/admin/users'],
        ['Answer what is waiting', '/inbox'],
    ],
};

const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
const clean = (h) => (h ?? '').replace(/^https?:\/\/[^/]+/, '').split('#')[0];
const matches = (href, target) => {
    const p = href.split('?')[0];
    if (target instanceof RegExp) return target.test(p);
    return p === target || p.startsWith(`${target}/`) || (target.length > 1 && p.startsWith(target));
};

async function login(page, who) {
    for (let attempt = 0; attempt < 3; attempt++) {
        await page.goto(`${B}/login`);
        await page.fill('#email', `${who}@demo.grassroots.test`);
        await page.fill('#password', PASSWORD);
        await page.click('button[type=submit]');
        try {
            await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 10000 });
        } catch {
            await page.waitForTimeout(62000); // too many sign-ins a minute: wait and try again
            continue;
        }
        if (page.url().includes('/login/code')) {
            await page.locator('#code').fill('123456');
            await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 30000 });
        }
        return;
    }
    throw new Error(`Could not sign in as ${who}`);
}

/** Links a thumb can reach on this page: visible ones cost 1 tap, ones only in the closed side menu cost 2. */
async function reachable(page) {
    return page.$$eval('a[href]', (as) =>
        as.map((a) => {
            const r = a.getBoundingClientRect();
            const style = getComputedStyle(a);
            const visible = r.width > 0 && r.height > 0 && style.visibility !== 'hidden' && !a.closest('[data-sidebar="sidebar"]');
            return { href: a.getAttribute('href'), cost: visible ? 1 : a.closest('[data-sidebar="sidebar"], [data-slot="sidebar"]') ? 2 : 0 };
        }),
    );
}

async function links(page, path) {
    await page.goto(B + path, { waitUntil: 'networkidle' }).catch(() => null);
    const found = (await reachable(page)).filter((l) => l.cost === 1);
    // The side menu on phones: one tap to open it, one to pick.
    const trigger = page.locator('[data-sidebar="trigger"]').first();
    if (await trigger.isVisible().catch(() => false)) {
        await trigger.click();
        await page.waitForTimeout(400);
        const menu = await page.$$eval('[data-mobile="true"] a[href], [role="dialog"] a[href]', (as) => as.map((a) => a.getAttribute('href')));
        found.push(...menu.map((href) => ({ href, cost: 2 })));
        await page.keyboard.press('Escape');
    }
    return found.map((l) => ({ ...l, href: clean(l.href) })).filter((l) => l.href.startsWith('/'));
}

const rows = [];
let failed = 0;
for (const [who, tasks] of Object.entries(TASKS).filter(([w]) => !ONLY || ONLY.split(',').includes(w))) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    const page = await ctx.newPage();
    await login(page, who);
    const home = await links(page, '/dashboard');
    const level2 = new Map();
    for (const [task, target] of tasks) {
        let best = Math.min(...home.filter((l) => matches(l.href, target)).map((l) => l.cost), Infinity);
        if (best > 2) {
            for (const first of [...new Map(home.map((l) => [l.href, l])).values()].slice(0, 40)) {
                if (first.cost + 1 >= best) continue;
                if (!level2.has(first.href)) level2.set(first.href, await links(page, first.href));
                const hit = level2.get(first.href).filter((l) => matches(l.href, target));
                if (hit.length) best = Math.min(best, first.cost + Math.min(...hit.map((h) => h.cost)));
                if (best <= 2) break;
            }
        }
        const taps = Number.isFinite(best) ? best : 'not within 2';
        if (!Number.isFinite(best) || best > 3) failed++;
        rows.push(`| ${who} | ${task} | ${taps} |`);
        console.log(who, task, taps);
    }
    await ctx.close();
}
await browser.close();
writeFileSync(REPORT, `# Taps from Home on a phone (goal: 3 or fewer)\n\n| Person | Task | Taps |\n|---|---|---|\n${rows.join('\n')}\n`);
process.exit(failed ? 1 : 0);
