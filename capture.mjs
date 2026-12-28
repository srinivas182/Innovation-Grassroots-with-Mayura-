// node capture.mjs <email> <outdir> <url>...  -> screenshots + text inventory (inventory.json)
import { chromium } from '@playwright/test';
import fs from 'fs';
import { login, B } from './login.mjs';
const [email, out, ...urls] = process.argv.slice(2);
fs.mkdirSync(out + '/shots', { recursive: true });
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
const page = await (await browser.newContext({ viewport: { width: 1440, height: 960 }, deviceScaleFactor: 1.5, reducedMotion: 'reduce' })).newPage();
await login(page, email);
const invPath = out + '/inventory.json';
const inv = fs.existsSync(invPath) ? JSON.parse(fs.readFileSync(invPath)) : {};
for (const u of urls) {
  try {
    const r = await page.goto(B + u, { waitUntil: 'networkidle', timeout: 25000 });
    await page.waitForTimeout(350);
    const name = (u.replace(/^\//, '').replace(/[\/?=&]/g, '_') || 'home');
    await page.screenshot({ path: `${out}/shots/${name}.png` });
    inv[u] = await page.evaluate(() => {
      const t = (sel) => [...document.querySelectorAll('main ' + sel)].map(e => e.innerText.trim().replace(/\s+/g, ' ')).filter(Boolean);
      return { comp: JSON.parse(document.getElementById('app')?.dataset.page || '{}').component, h: t('h1, h2, h3').slice(0, 30),
        buttons: [...new Set(t('button'))].slice(0, 40), labels: t('label').slice(0, 40), body: (document.querySelector('main')?.innerText || '').replace(/\s+/g, ' ').slice(0, 1800) };
    });
    inv[u].status = r.status();
  } catch (e) { inv[u] = { error: String(e).slice(0, 160) }; }
}
fs.writeFileSync(invPath, JSON.stringify(inv, null, 1));
await browser.close();
