# Grassroots Enterprise

South Africa's innovation and investment ecosystem: learners are mentored into founders, ideas find partners, and mentor-approved projects meet investors, with verified results for everyone.

Built by Mayura Consultancy Services.

## Stack

Laravel (latest stable) with React (Inertia, TypeScript), MySQL or PostgreSQL, Redis queues and cache, S3-compatible storage. Modular monolith with one domain module per area.

## Plan

- [Delivery plan](docs/delivery-plan.md): 12 sprints, 4 teams, 78 sub-sprints
- [Market leaders](docs/market-leaders.md): what leaders do, their weaknesses, our improvements
- [Sprints](docs/sprints/): tasks, done-when checks and leader analysis for every sub-sprint

## Getting started

Requires PHP 8.3+, Composer 2 and Node 22.

```bash
composer install
composer setup     # .env, app key, SQLite database, migrations, front-end build
composer dev       # app server, queue worker, logs and Vite together
```

Checks: `composer check` (style, static analysis, tests), `npm run lint:check`, `npm run types`.

See [CONTRIBUTING.md](CONTRIBUTING.md) for the sub-sprint workflow.

## Status

- **Sprint 0 (foundation) complete:** skeleton and CI, seven domain modules, roles, feature flags, audit log, design system, integration adapters. Spec: [docs/specs/S00-foundation.md](docs/specs/S00-foundation.md). Integrations: [docs/integrations.md](docs/integrations.md).
- **Sprint 1 (first screens) complete:** sign-up with WhatsApp/SMS codes and two-step login, profile wizard and account settings; Learning Academy with South African Foundation track, quizzes, low-data mode and verifiable certificates; venture registration with private document storage; public website with SEO/answer-engine metadata and the public impact dashboard. Spec: [docs/specs/S01-first-screens.md](docs/specs/S01-first-screens.md).

Seeded demo content: `php artisan db:seed` adds roles and the Foundation and Bookkeeping courses (draft lesson text, marked for client content).
