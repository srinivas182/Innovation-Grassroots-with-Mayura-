import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

import { expectNoSidewaysScroll, statePath } from './people';

// S10.1 Any script, style or frame the security policy blocks fails the journey.
const blocked: string[] = [];
test.beforeEach(({ page }) => {
    blocked.length = 0;
    page.on('console', (message) => {
        if (message.type() === 'error' && /Content Security Policy|Refused to (load|execute|frame|connect)/.test(message.text())) {
            blocked.push(message.text());
        }
    });
});
test.afterEach(() => {
    expect(blocked, 'blocked by the security policy').toEqual([]);
});

/** Visits a page, checks it loaded without errors and fits the screen. */
async function visit(page: Page, url: string, title: RegExp) {
    const response = await page.goto(url);
    expect(response?.status(), `${url} status`).toBeLessThan(400);
    await expect(page).toHaveTitle(title);
    await expectNoSidewaysScroll(page);
    await expectAccessible(page, url);
}

/** S10.2 WCAG 2.1 AA checks (axe) on every page a journey visits. */
async function expectAccessible(page: Page, url: string) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    const problems = results.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.length} × ${v.nodes[0]?.target.join(' ')}`);
    expect(problems, `accessibility problems on ${url}`).toEqual([]);
}

test.describe('Public visitor', () => {
    test('finds out what the platform does, reads a story and the funding report', async ({ page }) => {
        await visit(page, '/', /Grassroots Enterprise/);
        await visit(page, '/impact', /Impact dashboard/);
        await visit(page, '/stories', /Stories/);
        await page.getByRole('link', { name: 'How Lima Water reached 40 farms' }).first().click();
        await expect(page.getByRole('link', { name: /Lima Water/ }).first()).toBeVisible();
        await visit(page, '/startups/demo-lima-water', /Lima Water/);
        await visit(page, '/funding-report', /Funding Report/);
        await visit(page, '/diaspora', /from abroad/);
        await visit(page, '/diaspora/exchange-control', /exchange-control/);
        await visit(page, '/status', /System status/);
    });
});

test.describe('Learner', () => {
    test.use({ storageState: statePath('learner') });
    test('opens the Learning Academy and a course', async ({ page }) => {
        await visit(page, '/dashboard', /Overview/);
        await visit(page, '/learn/courses', /Courses/);
        await page
            .getByRole('link', { name: /Foundation: Building a business in South Africa/ })
            .first()
            .click();
        await expect(page.getByText('Foundation: Building a business in South Africa').first()).toBeVisible();
        await expectNoSidewaysScroll(page);
        await visit(page, '/ideas', /My ideas/);
        await visit(page, '/idea-teams', /Ideas looking for a team/);
        await visit(page, '/check-in', /Check-in/);
    });
});

test.describe('Founder', () => {
    test.use({ storageState: statePath('founder') });
    test('checks the pitch, sends a monthly update view and the cap table', async ({ page }) => {
        await visit(page, '/ventures/demo-lima-water/pitch', /Lima Water|Pitch/);
        await visit(page, '/ventures/demo-lima-water/updates', /Monthly updates/);
        await expect(page.getByText('On-time streak')).toBeVisible();
        await visit(page, '/ventures/demo-lima-water/cap-table', /Cap table/);
        await expect(page.getByRole('cell', { name: 'Thandi Investor' })).toBeVisible();
    });
});

test.describe('Mentor', () => {
    test.use({ storageState: statePath('mentor') });
    test('sees their team and keeps an edited AI briefing', async ({ page }) => {
        await visit(page, '/mentor/dashboard', /Mentoring/);
        await page.getByRole('button', { name: /Draft (my briefing|a new one)/ }).click();
        const draft = page.getByRole('textbox', { name: 'AI draft' });
        await expect(draft).toBeVisible();
        await expect(page.getByText('AI draft: check and edit it before you use it')).toBeVisible();
        await draft.fill('Lima Water first: chase the pump parts supplier.');
        await page.getByRole('button', { name: 'Keep my version' }).click();
        await expect(page.getByText('Lima Water first: chase the pump parts supplier.')).toBeVisible();
        await expect(page.getByText(/edited and kept by a person/)).toBeVisible();
        await visit(page, '/mentor/offer', /My offer/);
        await visit(page, '/mentor/organisations', /My organisations/);
    });
});

test.describe('Investor', () => {
    test.use({ storageState: statePath('investor') });
    test('browses pitches, opens the investment and the clubs', async ({ page }) => {
        await visit(page, '/investor', /Investing/);
        await visit(page, '/investor/pitches', /Pitches|Investing/);
        await expect(page.getByText('Lima Water').first()).toBeVisible();
        await visit(page, '/investor/portfolio', /My portfolio/);
        await page.getByRole('link', { name: 'Lima Water' }).first().click();
        await expect(page.getByText('Your stake')).toBeVisible();
        await expectNoSidewaysScroll(page);
        await visit(page, '/investor/clubs', /Investment clubs/);
        await visit(page, '/investor/residency', /Country and currency/);
        await visit(page, '/investor/fica', /FICA for investing/);
        await visit(page, '/investor/check', /Before you invest/);
        await visit(page, '/investor/statements', /Statements/);
        await visit(page, '/investor/syndicates', /Syndicates/);
    });
});

test.describe('Organisation admin', () => {
    test.use({ storageState: statePath('partner') });
    test('opens the organisation dashboard and the ESD report', async ({ page }) => {
        await visit(page, '/organisations/demo-big-bank', /Big Bank/);
        await visit(page, '/organisations/demo-big-bank/esd', /ESD and B-BBEE/);
        await expect(page.getByText('Enterprise and Supplier Development')).toBeVisible();
        await visit(page, '/organisations/demo-big-bank/mentors', /Mentors/);
    });
});

test.describe('Staff', () => {
    test.use({ storageState: statePath('staff') });
    test('works through operations, analytics and AI review', async ({ page }) => {
        await visit(page, '/admin', /Operations/);
        await visit(page, '/admin/analytics', /Analytics/);
        await visit(page, '/admin/ai', /AI review/);
        await visit(page, '/admin/diaspora', /Diaspora and rates/);
        await visit(page, '/admin/funding-report', /Funding report/);
        await visit(page, '/admin/uat', /Acceptance testing/);
        await visit(page, '/admin/pilot', /Pilot cohort/);
        await visit(page, '/admin/status', /System status/);
        await visit(page, '/admin/partners', /Investment partners/);
        await visit(page, '/admin/escrow', /Escrow/);
        await visit(page, '/admin/milestones', /Milestones/);
        await visit(page, '/admin/app-testing', /App testing/);
        await visit(page, '/admin/launch', /Launch/);
        await visit(page, '/admin/demo-inbox', /Demo inbox/);
        await visit(page, '/admin/prototypes', /Prototypes/);
        await visit(page, '/admin/mentor-investments', /Mentor investment/);
        await visit(page, '/admin/idea-deals', /Idea deals/);
        await visit(page, '/admin/fica', /FICA checks/);
        await visit(page, '/admin/syndicates', /Syndicates/);
    });
});

test.describe('Idea buyer', () => {
    test.use({ storageState: statePath('buyer') });
    test('browses the Idea Bank and reads a teaser', async ({ page }) => {
        await visit(page, '/idea-bank', /Idea Bank/);
        // S55 Pure ideas are for sale again: any adult can browse teasers and unlock with an NDA.
        await page
            .getByRole('link', { name: /Borehole pump controller/ })
            .first()
            .click();
        await expect(page.getByRole('button', { name: 'Unlock with an NDA' })).toBeVisible();
        await expectNoSidewaysScroll(page);
    });
});
