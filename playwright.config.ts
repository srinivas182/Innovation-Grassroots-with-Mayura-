import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

/**
 * S9.1 End-to-end journeys: every role on a desktop and a phone screen, against seeded demo data
 * (database/seeders/DemoSeeder.php) on a throwaway SQLite database.
 */
const port = 8123;
export const baseURL = `http://127.0.0.1:${port}`;
export const e2eEnv = {
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: baseURL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: path.resolve('database/e2e.sqlite'),
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'log',
    FAKE_MESSAGES_LOG: 'true',
    INTEGRATION_AI_DRIVER: 'fake',
    INTEGRATION_SMS_DRIVER: 'fake',
    INTEGRATION_WHATSAPP_DRIVER: 'fake',
};

// Locally, use the installed Google Chrome if Playwright's own browser is not downloaded.
const chromePath = process.env.PLAYWRIGHT_CHROME_PATH;
const launchOptions = chromePath ? { executablePath: chromePath } : {};

export default defineConfig({
    testDir: './e2e',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    timeout: 60_000,
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    globalSetup: './e2e/global-setup.ts',
    use: { baseURL, trace: 'retain-on-failure', screenshot: 'only-on-failure', launchOptions },
    projects: [
        { name: 'sign-in', testMatch: /sign-in\.setup\.ts/, use: { ...devices['Desktop Chrome'], launchOptions } },
        {
            name: 'desktop',
            testMatch: /journeys\.spec\.ts/,
            dependencies: ['sign-in'],
            use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 }, launchOptions },
        },
        { name: 'phone', testMatch: /(journeys|performance)\.spec\.ts/, dependencies: ['sign-in'], use: { ...devices['Pixel 7'], launchOptions } },
    ],
    webServer: [
        {
            command: `php artisan serve --host=127.0.0.1 --port=${port}`,
            url: `${baseURL}/up`,
            reuseExistingServer: !process.env.CI,
            timeout: 60_000,
            env: e2eEnv,
        },
        // S10.2 Compression as production does it, for the 4G checks.
        { command: 'node e2e/gzip-proxy.mjs', url: 'http://127.0.0.1:8124/up', reuseExistingServer: !process.env.CI, timeout: 30_000 },
    ],
});
