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

Sprint 0 (foundation) complete: skeleton and CI, seven domain modules, roles, feature flags, audit log, design system, integration adapters. Specification: [docs/specs/S00-foundation.md](docs/specs/S00-foundation.md). Integrations: [docs/integrations.md](docs/integrations.md).
