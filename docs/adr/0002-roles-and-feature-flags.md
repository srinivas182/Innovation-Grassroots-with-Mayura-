# ADR 0002: Roles with spatie/laravel-permission, module flags with Laravel Pennant

**Status:** accepted · Sprint 0

## Decision
- Roles: `spatie/laravel-permission`. The role list lives in `App\Modules\Identity\Enums\Role` (nine main roles, two supporting, plus moderator and admin). One user can hold several roles.
- Feature flags: Laravel Pennant. Each module has a flag `module.<key>`, off by default and switched on with `MODULE_<KEY>_ENABLED`. Unfinished modules stay hidden in production. After switching a flag, run `php artisan pennant:purge`.

## Why
Both are widely used, maintained and tested; Pennant is an official Laravel package.
