# Performance and accessibility

Sprint 10 (S10.2).

## Targets

- **Pages load in under 2 seconds on 4G** (4 Mbps down, 3 Mbps up, 100 ms round trip).
- **Low data:** a first visit downloads under 500 KB (compressed, fonts included); later visits reuse cached assets.
- **Accessibility:** WCAG 2.1 AA (decision 3).

## How it is checked on every PR

- `e2e/performance.spec.ts` (phone project): public pages and the signed-in pitch feed under simulated 4G, through `e2e/gzip-proxy.mjs`, which compresses and caches as the production web server does. Fails over 2 seconds (load event or largest paint) or over the download budget.
- `e2e/journeys.spec.ts`: axe checks (WCAG 2.1 A and AA rules) on every page each journey visits, desktop and phone, plus "no sideways scrolling" on phones.
- `eslint-plugin-jsx-a11y` on every mentoring screen.

The figure that counts is measured on staging once the host is chosen (decision 2; a Cape Town region is recommended), with `scripts/load/journeys.k6.js` (200 people at once, 95% of server responses under 0.5 seconds).

## Production settings that the targets assume

- Web server: gzip or brotli for HTML, CSS, JavaScript, JSON and SVG; `Cache-Control: public, max-age=31536000, immutable` for `/build/assets/*` (file names change on every build).
- PHP: OPcache on; `php artisan optimize` after each deploy (config, routes, views, events cached).
- Redis for cache, sessions and queues; a queue worker for notifications and messages.
- HTTP/2 or HTTP/3 with TLS.

## What changed in Sprint 10

- Back-office route names are no longer sent to people who are not staff (about a fifth of the route list in every page).
- Scrollable tables can be reached and scrolled with a keyboard.
- Low-contrast text on the landing page fixed.
