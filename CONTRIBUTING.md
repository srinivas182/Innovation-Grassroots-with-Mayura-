# Working on Grassroots Enterprise

## Every sub-sprint

1. Read the sub-sprint in `docs/sprints/` and its specification in `docs/specs/`.
2. Branch from `main`: `s<sprint>-<team><n>-<short-name>` (for example `s1-a1-signup`).
3. Before pushing, run locally:
   - `composer lint:check` and `composer analyse` (PHP style and static analysis)
   - `php artisan test --filter=<affected tests>`
   - `npm run lint:check` and `npm run types` if you changed the front end
4. Open the PR as a draft while working: only the quick checks run.
5. Mark it ready when done: the full tests and build run once.
6. Merge when CI is green. No CI runs on `main` after merge.

## Modules

Code lives in `app/Modules/<Module>`; each module is owned by one team (see `docs/specs/S00-foundation.md`). Modules call each other through Actions and events, never through each other's tables.

## Definition of done

- Every specification item and agreed market-leader improvement is built and tested
- Screens work at 360px phone width and meet 4.5:1 contrast and 44px touch targets
- No new static-analysis errors; tests cover the new behaviour
