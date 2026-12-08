# Security

Sprint 10 (S10.1). What protects the platform, how it is checked, and the findings register.

## Controls in the code

| Area | Control | Where it is checked |
|---|---|---|
| Sign-in | Two-step login codes for investors, mentors, organisation and staff roles; login limited per email and address; password reset limited (6 a minute) | `TwoStep`, `routes/auth.php`, `SecurityTest` |
| Rate limits | Every write route open to guests has a limit; limits have their own counters per route where needed | `SecurityTest::test_every_write_route_open_to_guests_is_rate_limited` |
| Browser | Content Security Policy with a fresh nonce per page (own scripts only, no `eval`), no framing by other sites, `nosniff`, strict referrer, HSTS on HTTPS | `SecurityHeaders`, `SecurityTest`, the journeys fail on any blocked script |
| Uploads | Type and size rules on every upload; private disk; temporary signed links; the stored name uses the type read from the content; data-room downloads stamped with the investor's name | `DocumentStorage`, `SecurityTest` |
| Data | Personal data only where needed; POPIA access, correction and deletion with deadlines; audit log that cannot be changed | S7-A2 |
| Money | No money is held or moved by the platform (commitments, clubs, Idea Bank) until a licensed escrow partner and legal sign-off | S6-C, S8-C, S9-C1 |
| AI | Every AI output is a labelled draft a person edits and keeps; every instruction is reviewable | S9.2 |
| Dependencies | `composer audit` and `npm audit --audit-level=high` on every PR | CI |
| Production | `php artisan security:check` after each deploy: production mode, debug off, HTTPS, secure cookies, no test-only switches; warns about test drivers | `SecurityCheck` |

## External penetration test (decision 1)

To be done by a CREST-accredited South African firm before launch, against staging with production settings. Scope:

1. Authentication: login, two-step codes, password reset, assisted sign-up links (72-hour signed URLs), session handling.
2. Authorisation: each role's pages and actions (learner, founder, mentor, investor, idea buyer, organisation admin, moderator, admin); one person's data reached by another (ventures, data rooms, Idea Bank full text, cap tables, POPIA exports).
3. Uploads and downloads: data rooms, watermarking, signed links, supplier documents, payment proofs.
4. Payments: PayFast, Peach, Paystack, Ozow and EFT notification handling (sandbox).
5. WhatsApp webhook, opt-outs and message templates.
6. Public pages, the funding report and the CSV and Excel exports (no personal data).
7. Infrastructure on the chosen host: TLS, headers, exposed services, backups.

Waiting on: the firm and the budget.

## Findings register

| # | Found | Severity | Finding | Status |
|---|---|---|---|---|
| 1 | npm audit, 8 Dec 2026 | Critical (2), high (9) | Vulnerable versions of build and HTTP libraries in production dependencies (form-data, shell-quote, axios, vite, rollup, postcss and others) | Fixed: updated within their versions; 0 open |
| 2 | npm audit, 8 Dec 2026 | High (1), moderate (7) | Lint tooling (brace-expansion, minimatch, typescript-eslint) | Fixed; 0 open |
| 3 | Review | Medium | No Content Security Policy or framing protection | Fixed: `SecurityHeaders` |
| 4 | Review | Medium | Password reset routes had no route rate limit | Fixed: 6 a minute |
| 5 | Review | Low | Stored file names used the extension the uploader chose | Fixed: type from content, `.bin` otherwise |
| 6 | Review (S8-C) | Medium | One shared rate-limit counter per user across routes could block code requests | Fixed in Sprint 8 |
| 7 | composer audit, 8 Dec 2026 | — | No advisories | — |

**Open high or critical findings: none.** The external test may add findings; they go in this table with their fix.
