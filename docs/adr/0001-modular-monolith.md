# ADR 0001: Modular monolith with one module per domain

**Status:** accepted · Sprint 0

## Context
Four teams build in parallel. Splitting into microservices now would slow delivery and add hosting cost; one undivided codebase would let teams collide.

## Decision
One Laravel application with seven domain modules in `app/Modules` (Identity, Platform, Learning, Mentorship, Ventures, Investing, Ecosystem). Each module has its own provider, routes, migrations, models, actions and policies, and one owning team. `config/modules.php` lists the modules; `ModulesServiceProvider` registers them. Modules call each other through Actions and events only.

## Consequences
One deployment and one database keep operations simple. A module can later move to its own service because its boundary is already clean.
