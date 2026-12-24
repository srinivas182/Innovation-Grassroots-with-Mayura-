import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { AppErrorBoundary, ConfirmHost, Toaster } from './components/app-feedback';
import { initializeTheme } from './hooks/use-appearance';
import { setIndustryLabels } from './lib/labels';
import { sendWritesAsPost } from './lib/method-override';

sendWritesAsPost();

declare global {
    const route: typeof routeFn;
}

/*
 * QA E2E-26, E2E-59 The test site redeploys often. A page opened before a deploy asks for code files that no longer
 * exist, which left a blank screen until a manual reload. Reload once, automatically, when that happens.
 */
function reloadForNewVersion(): boolean {
    try {
        const last = Number(sessionStorage.getItem('ge-chunk-reload') ?? 0);
        if (Date.now() - last < 10000) return false;
        sessionStorage.setItem('ge-chunk-reload', String(Date.now()));
    } catch {
        // Storage can be blocked; reloading is still safe.
    }
    window.location.reload();

    return true;
}

/** Issues 24 Dec: when a reload was just tried, say so with a button instead of leaving a blank page. */
function showReloadMessage(): void {
    const el = document.getElementById('app');
    if (!el || el.childElementCount > 0) return;
    el.innerHTML =
        '<main style="min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:24px;text-align:center;font-family:system-ui,sans-serif">' +
        '<h1 style="font-size:20px;font-weight:700">This page did not load properly</h1>' +
        '<p style="max-width:22rem;font-size:14px;opacity:.75">The site may have just been updated. Reloading usually fixes it.</p>' +
        '<button type="button" onclick="location.reload()" style="min-height:44px;padding:0 20px;border-radius:8px;background:#0b7f67;color:#fff;font-weight:600">Reload</button></main>';
}
window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault();
    reloadForNewVersion();
});

// QA GE-014 The browser title always names the platform, even when the build has no VITE_APP_NAME.
const appName = import.meta.env.VITE_APP_NAME || 'Grassroots Enterprise';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')).catch((error: unknown) => {
            if (!reloadForNewVersion()) showReloadMessage();
            throw error;
        }),
    setup({ el, App, props }) {
        const root = createRoot(el);
        // S25 Part A Industry names come from HQ's list (shared on every page) so labels match what staff set.
        setIndustryLabels((props.initialPage.props as { industryLabels?: Record<string, string> }).industryLabels);
        router.on('navigate', (event) => setIndustryLabels((event.detail.page.props as { industryLabels?: Record<string, string> }).industryLabels));

        root.render(
            <>
                <AppErrorBoundary onChunkError={() => void reloadForNewVersion()}>
                    <App {...props} />
                </AppErrorBoundary>
                <ConfirmHost />
                <Toaster initial={props.initialPage.props} />
            </>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
