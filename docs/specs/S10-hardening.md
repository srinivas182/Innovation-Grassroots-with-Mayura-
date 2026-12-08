# Sprint 10 specification: Hardening

**Weeks 21–22 · 3 PRs (#45, #46, #47) · complete.** Security, performance and accessibility, compliance and content. Review approved 8 Dec 2026 with the recommendations (★) and these decisions:

1. **Penetration test:** automated scans and dependency audits in CI now; an external test by a CREST-accredited South African firm before launch (firm and budget still to be confirmed by the client).
2. **Performance target:** pages under 2 seconds on 4G, measured on a staging server in a Cape Town region once the client confirms the host; until then a simulated 4G check runs in the journeys against the CI server, and a load script is ready for staging (200 people at once, the recommended starting figure).
3. **Accessibility:** WCAG 2.1 AA.
4. **Legal review:** one consolidated pack for the lawyer (consent, safeguarding and every draft built so far); the lawyer and dates are still to be confirmed.
5. **Starter content:** drafted by us for the client's review.

---

### S10.1 · Security
- [x] ★ Dependency audits (Composer and npm, high and critical) on every PR; fix what they find
- [x] Security headers with a nonce-based Content Security Policy; no framing; HSTS on HTTPS
- [x] Rate limits on every write route open to guests; secure uploads (type from content)
- [x] Production settings check after each deploy; penetration-test scope and a findings register
- **Done when:** no high or critical findings are open

### S10.2 · Performance and accessibility
- [x] ★ Accessibility checks (WCAG 2.1 AA, axe) on every page the journeys visit, desktop and phone
- [x] Simulated 4G page-load check in the journeys; load-test script for staging
- [x] Caching and low-data checks (compressed assets, lazy images, no heavy pages)
- **Done when:** pages load in under 2 seconds on 4G

### S10.3 · Compliance and content
- [x] POPIA and safeguarding review; the legal pack for sign-off
- [x] Starter courses, grant listings and templates loaded
- **Done when:** legal sign-off on consent and safeguarding flows (waiting on the lawyer)

## Verification (8 Dec 2026)

Every item above was checked against the merged code:

- CI `php-quick` runs `composer audit`, `frontend-quick` runs `npm audit --audit-level=high` (0 findings); `SecurityHeaders` sets the nonce CSP, `frame-ancestors 'none'` and HSTS on HTTPS; guest write routes and password routes carry per-route throttles; `DocumentStorage` takes the extension from the content type; `security:check` and `docs/security/README.md` (no high or critical findings open). External pentest: still to be booked by the client.
- `e2e/journeys.spec.ts` runs axe (WCAG 2.1 AA) on every page visited, desktop and Pixel 7; `e2e/performance.spec.ts` checks load and LCP under 2 s and under 500 KB on simulated 4G through the compressing proxy; `scripts/load/journeys.k6.js` ready for staging (200 people). Images below the fold load lazily; small logos at the top of a page load at once. Real 4G figures wait for the Cape Town staging host.
- `GuardedMessaging::redact`, `data:prune` (daily 03:15), `content:status`, `StarterCoursesSeeder` (three electives) and `docs/compliance/legal-pack.md` (13 sign-off items). Lawyer and dates still to be confirmed.
