import { expect, test as setup } from '@playwright/test';

import { latestCode, PASSWORD, PEOPLE, statePath, type Role } from './people';

/** Signs every demo person in once (with the login code where two-step applies) and saves the session. */
for (const role of Object.keys(PEOPLE) as Role[]) {
    setup(`sign in as ${role}`, async ({ page }) => {
        const person = PEOPLE[role];
        await page.goto('/login');
        await page.locator('#email').fill(person.email);
        await page.locator('#password').fill(PASSWORD);
        await page.getByRole('button', { name: 'Log in' }).click();
        if (person.twoStep) {
            await expect(page).toHaveTitle(/Login code/);
            // The six code boxes submit by themselves once the last digit is in (pasting fills them all).
            await page.locator('#code').fill(await latestCode(person.mobile));
        }
        await expect(page).not.toHaveURL(/\/login|two-step/);
        await page.context().storageState({ path: statePath(role) });
    });
}
