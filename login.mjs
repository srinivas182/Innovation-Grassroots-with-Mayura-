export const B = 'http://127.0.0.1:8130';
export async function login(page, email) {
  for (let attempt = 0; attempt < 3; attempt++) {
    await page.goto(B + '/login');
    await page.fill('#email', email);
    await page.fill('#password', 'Demo-Journey-2027!');
    await page.click('button[type=submit]');
    try {
      await page.waitForURL(u => !u.toString().endsWith('/login'), { timeout: 8000 });
    } catch {
      await page.waitForTimeout(62000); // a code was sent less than a minute ago: wait and try again
      continue;
    }
    if (page.url().includes('/login/code')) {
      await page.locator('#code').fill('123456');
      await page.waitForURL(u => !u.toString().includes('/login'), { timeout: 20000 });
    }
    return;
  }
  throw new Error('Could not sign in as ' + email);
}
export const rel = (h) => (h || '').replace(/^https?:\/\/[^/]+/, '');
