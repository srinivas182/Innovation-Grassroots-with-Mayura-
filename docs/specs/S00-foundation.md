# Sprint 0 specification: Foundation

**Weeks 1–2 · All teams · 4 sub-sprints (S0.1–S0.4)**

Goal: one shared, production-grade foundation so the four teams can build in parallel from Sprint 1 without stepping on each other.

## Decisions

| Area | Decision | Why |
|---|---|---|
| Codebase | New standalone application (not the GMLM core) | Grassroots Enterprise has its own domain; no MLM logic needed |
| Backend | Laravel 12 (latest stable), PHP 8.3+ | House standard; long support; mature ecosystem |
| Frontend | React 19 + TypeScript via Inertia 2, Tailwind 4 | House standard (React, not Vue); one deployable app, no separate API needed for v1 |
| Starting point | Official Laravel React starter kit | Auth, settings, layouts and UI primitives already tested |
| Database | PostgreSQL 16 in production; SQLite in tests | JSON, full-text search and reliability in production; fast tests |
| Queues and cache | Redis | Notifications, WhatsApp, AI and reports run in the background |
| Files | S3-compatible storage, private by default | Data rooms and KYC documents must never be public |
| Architecture | Modular monolith: one module per domain | Teams own modules; simple to deploy; can split later if needed |
| Static analysis | Larastan (PHPStan) on all PHP | Catches bugs before tests run |
| Tests | PHPUnit (from the starter kit) | Already wired; fast with SQLite in memory |

## Modules and team ownership

| Module | Team | Holds |
|---|---|---|
| `Identity` | A | Users, roles, verification, consent, guardians |
| `Platform` | A | Notifications, messaging, billing, governance, audit, admin, impact |
| `Learning` | B | Courses, lessons, quizzes, certificates |
| `Mentorship` | B | Mentors, vetting, applications, teams, workspace, sessions, goals |
| `Ventures` | C | Ventures, pitches, data rooms, due diligence, Idea Bank |
| `Investing` | C | Investors, commitments, deals, portfolio, clubs |
| `Ecosystem` | D | Organisations, cohorts, challenges, pilots, suppliers, funding, services, events, content |

Each module lives in `app/Modules/<Name>` with `Models`, `Actions`, `Http/Controllers`, `Policies`, `routes.php`, `Database/Migrations` and its own `ServiceProvider`. Front-end pages live in `resources/js/pages/<module>/`. Modules talk to each other through Actions and events, never by reaching into another module's tables.

## Sub-sprints

### S0.1 · Application skeleton, quality tools and CI

- Laravel 12 + React starter kit committed (no `vendor`, `node_modules`, `.env` or local database)
- Tools: Pint (PHP style), Larastan (static analysis), ESLint, Prettier, TypeScript check
- One CI workflow following the agreed rules:
  - Draft PR: quick checks only (style, static analysis, lint, type check)
  - Ready PR: quick checks plus full PHP tests and front-end build, once
  - No repeat run on `main` after merge; superseded runs cancelled; docs-only changes skip CI
  - Each job limited to 12 minutes; typical run about 7 minutes
- `.env.example` with every setting documented; PR template; `CONTRIBUTING.md` with the sub-sprint workflow

Done when: CI passes on the PR in under 10 minutes; a fresh clone runs with `composer setup`.

### S0.2 · Architecture, schema v1, roles, feature flags, audit log

- Module loader: each module's provider registers its routes, migrations and policies automatically
- Seven module folders with providers and a health test each
- Schema v1: `organisations`, `teams`, `team_members`, `ventures` (minimal), plus roles and permissions
- Roles (spatie/laravel-permission): student, founder, mentor, investor, idea_buyer, organisation_admin, corporate_admin, service_provider, moderator, admin; supporting: guardian, campus_ambassador
- Feature flags (Laravel Pennant), one per module, so unfinished modules stay hidden
- Audit log from day one (`audit_events`): who, what, when, before/after, IP
- Architecture decision records in `docs/adr/`

Done when: migrations run up and down cleanly; every module's health test passes; a role and a flag can be checked in a test.

### S0.3 · Design system and UI kit

- Tokens from the approved mock-ups: navy `#0B1B2B`, emerald `#0E7C66`, amber `#F5A524`, greys; Inter body, Space Grotesk headings; radius and spacing scale
- Components: Button, Input, Select, Textarea, Card, Badge (status colours), Progress bar, Stat tile, Table with mobile scroll, Tabs, Empty state, Page header
- Layouts: public page layout, app shell with sidebar that becomes a bottom tab bar on phones
- `/ui-kit` page (development only) showing every component

Done when: every component passes 4.5:1 contrast and 44px touch targets; app shell works at 360px width.

### S0.4 · Integration adapters and AI groundwork

- Contracts with fake implementations, so teams build before third-party approvals arrive: KYC, WhatsApp, SMS, payments, e-signature, video meetings, AI assistant
- `config/integrations.php` chooses the driver per integration (`fake` by default)
- AI wrapper: every AI call logged (`ai_interactions`), output stored as a draft until a person approves it
- `docs/integrations.md`: provider options for South Africa and the status of each account application

Done when: each integration has a passing test against its fake; switching a driver needs only configuration.

## Market-leader check (applies to the foundation)

| Leader | What they do | Where they fall short | What we do |
|---|---|---|---|
| Wefunder | Large crowdfunding platform with escrow | Was fined over how investor funds were handled | Money never held by the platform; audit log from day one |
| AcceleratorApp | ISO 27001 certified programme platform | Priced for organisations, not founders | Security practices from Sprint 0 (private storage, audit, 2FA-ready) with free founder access |
| OurCrowd | Mobile app plus web | Investing limited to accredited investors | Phone-first layouts and low-data design in the base UI kit |

## Out of scope for Sprint 0

Real screens for users (start in Sprint 1), live third-party accounts (applications only), production hosting purchase.

## Open items for the client

- Start applications: WhatsApp Business, KYC provider, payment gateway, e-signature
- Confirm hosting region (South Africa preferred for data residency)
