// node discover.mjs <email> <page>...  -> sidebar links, then the links on each page
import { chromium } from '@playwright/test';
import { login, B, rel } from './login.mjs';
const [email, ...pages] = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 960 } })).newPage();
await login(page, email);
const nav = await page.$$eval('[data-sidebar="sidebar"] a', as => as.map(a => [a.innerText.trim(), a.href]));
console.log('NAV:', JSON.stringify(nav.map(([t, h]) => t + ' ' + h.replace(/^https?:\/\/[^/]+/, ''))));
for (const p of pages) {
  await page.goto(B + p, { waitUntil: 'networkidle' });
  const links = await page.$$eval('main a', as => [...new Set(as.map(a => a.innerText.trim().replace(/\s+/g, ' ').slice(0, 40) + ' => ' + a.href.replace(/^https?:\/\/[^/]+/, '')))]);
  console.log('PAGE', p, JSON.stringify(links));
}
await browser.close();
