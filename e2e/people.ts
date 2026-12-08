import { expect, type Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

/** Mirrors database/seeders/DemoSeeder.php. */
export const PASSWORD = 'Demo-Journey-2027!';

export const PEOPLE = {
    learner: { email: 'learner@demo.grassroots.test', mobile: '+27820000001', twoStep: false },
    founder: { email: 'founder@demo.grassroots.test', mobile: '+27820000002', twoStep: false },
    mentor: { email: 'mentor@demo.grassroots.test', mobile: '+27820000003', twoStep: true },
    investor: { email: 'investor@demo.grassroots.test', mobile: '+27820000004', twoStep: true },
    partner: { email: 'partner@demo.grassroots.test', mobile: '+27820000005', twoStep: true },
    staff: { email: 'staff@demo.grassroots.test', mobile: '+27820000006', twoStep: true },
    buyer: { email: 'buyer@demo.grassroots.test', mobile: '+27820000007', twoStep: false },
} as const;

export type Role = keyof typeof PEOPLE;

export const statePath = (role: Role) => path.resolve(`e2e/.auth/${role}.json`);

/** The newest one-time code sent to a mobile number, from the fake message log. */
export async function latestCode(mobile: string): Promise<string> {
    for (let attempt = 0; attempt < 20; attempt++) {
        const lines = fs.readFileSync(path.resolve('storage/logs/fake-messages.log'), 'utf8').trim().split('\n').filter(Boolean).reverse();
        for (const line of lines) {
            const message = JSON.parse(line) as { to: string; body: string };
            const match = message.to === mobile ? /code is (\d{6})/.exec(message.body) : null;
            if (match) {
                return match[1];
            }
        }
        await new Promise((resolve) => setTimeout(resolve, 250));
    }
    throw new Error(`No code was sent to ${mobile}`);
}

/** Nothing on the page is wider than the screen (no sideways scrolling on a phone). */
export async function expectNoSidewaysScroll(page: Page) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, 'page is wider than the screen').toBeLessThanOrEqual(1);
}
