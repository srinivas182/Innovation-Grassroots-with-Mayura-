import { execSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

import { e2eEnv } from '../playwright.config';

/** Fresh database with the demo people, and an empty message log. */
export default function globalSetup() {
    const db = e2eEnv.DB_DATABASE;
    fs.writeFileSync(db, '');
    const env = { ...process.env, ...e2eEnv };
    execSync('php artisan migrate:fresh --force --no-interaction', { env, stdio: 'inherit' });
    execSync('php artisan db:seed --class=Database\\\\Seeders\\\\DemoSeeder --force --no-interaction', { env, stdio: 'inherit' });
    execSync('php artisan optimize:clear', { env, stdio: 'ignore' });
    fs.mkdirSync(path.resolve('storage/logs'), { recursive: true });
    fs.writeFileSync(path.resolve('storage/logs/fake-messages.log'), '');
    fs.mkdirSync(path.resolve('e2e/.auth'), { recursive: true });
}
