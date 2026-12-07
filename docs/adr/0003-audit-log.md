# ADR 0003: Append-only audit log from day one

**Status:** accepted · Sprint 0

## Context
The platform handles identity documents, investment commitments, safeguarding and conflict-of-interest decisions. Market leaders have been penalised for weak controls over investor funds.

## Decision
`audit_events` records who did what, to which record, when, from which IP, with before and after values. Models opt in with the `Auditable` trait; other events use the `RecordAuditEvent` action. Passwords, tokens and two-factor secrets are never stored. Entries are never updated or deleted by the application.

## Consequences
Every later module gets audit history for free; the back office can show it from Sprint 7.
